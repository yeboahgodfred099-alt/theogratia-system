<?php

namespace App\Modules\CreativeBrief\Services;

use App\Modules\CreativeBrief\Events\CreativeBriefUpdated;
use App\Modules\CreativeBrief\Models\CreativeBrief;
use App\Modules\CreativeBrief\Models\CreativeBriefAsset;
use App\Modules\CreativeBrief\Models\CreativeBriefRevision;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplate;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplateAsset;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use App\Services\Security\AuditLogger;
use App\Services\Storage\PrivateAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreativeBriefService
{
    public function __construct(
        private readonly PrivateAssetService $assets,
        private readonly AuditLogger $auditLogger,
        private readonly BriefCompletenessValidator $validator,
    ) {}

    public function generateReferenceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "BRF-{$year}-";
        $latest = CreativeBrief::query()
            ->where('reference_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('reference_number');

        $seq = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return sprintf('%s%04d', $prefix, $seq);
    }

    /**
     * Create a project-specific Creative Brief from an approved Module 2 Project
     * and a selected Creative Brief Template.
     *
     * @param  array<string, mixed>  $data
     */
    public function createForProject(
        ProjectRequest $project,
        CreativeBriefTemplate $template,
        array $data,
        ?int $userId = null,
    ): CreativeBrief {
        if (! $project->isApprovedProject()) {
            throw ValidationException::withMessages([
                'project_request_id' => 'Creative briefs can only be created for internally approved projects.',
            ]);
        }

        return DB::transaction(function () use ($project, $template, $data, $userId): CreativeBrief {
            $brief = CreativeBrief::query()->create([
                'reference_number' => $this->generateReferenceNumber(),
                'project_request_id' => $project->id,
                'template_id' => $template->id,
                'project_name' => ! empty($data['project_name']) ? $data['project_name'] : $project->project_title,
                'client_name' => $project->client_name,
                'client_email' => $project->email,
                'client_company' => $project->company,
                'project_category' => $project->project_category,
                'creative_type' => $template->service_type,
                'description' => ! empty($data['description']) ? $data['description'] : $project->description,
                'objectives' => $data['objectives'] ?? $project->objectives,
                'final_delivery_deadline' => $data['final_delivery_deadline'] ?? $project->deadline?->toDateString(),
                'field_values' => $data['field_values'] ?? [],
                'creative_lead_id' => $data['creative_lead_id'] ?? null,
                'status' => 'draft',
                'created_by' => $userId,
            ]);

            $this->validator->syncBriefCompleteness($brief);
            $brief->refresh();

            if ($project->project_tag !== 'ready_for_production') {
                $project->update(['project_tag' => 'brief_in_progress']);
            }

            $this->recordRevision(
                $brief,
                "Created creative brief using template \"{$template->name}\" for {$project->reference_number}.",
                $userId,
            );

            $this->auditLogger->log(
                action: 'creative_brief.created',
                module: 'creative_brief',
                summary: "Created creative brief {$brief->reference_number} for {$project->reference_number}.",
                auditable: $brief,
                metadata: [
                    'project_request_id' => $project->id,
                    'template_id' => $template->id,
                    'completion_percentage' => $brief->completion_percentage,
                ],
                userId: $userId,
            );

            broadcast(new CreativeBriefUpdated('created', $brief->id, $brief->reference_number, $brief->status));

            return $brief;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CreativeBrief $brief, array $data, ?int $userId = null): CreativeBrief
    {
        $brief->update([
            'project_name' => $data['project_name'] ?? $brief->project_name,
            'description' => $data['description'] ?? $brief->description,
            'objectives' => $data['objectives'] ?? $brief->objectives,
            'final_delivery_deadline' => $data['final_delivery_deadline'] ?? $brief->final_delivery_deadline,
            'important_notes' => $data['important_notes'] ?? $brief->important_notes,
            'restrictions' => $data['restrictions'] ?? $brief->restrictions,
            'creative_lead_id' => array_key_exists('creative_lead_id', $data) ? $data['creative_lead_id'] : $brief->creative_lead_id,
            'field_values' => $data['field_values'] ?? $brief->field_values,
        ]);

        $this->validator->syncBriefCompleteness($brief);
        $fresh = $brief->fresh();

        $this->recordRevision($fresh, "Brief updated ({$fresh->completion_percentage}% complete).", $userId);

        $this->auditLogger->log(
            action: 'creative_brief.updated',
            module: 'creative_brief',
            summary: "Updated creative brief {$fresh->reference_number}.",
            auditable: $fresh,
            metadata: ['is_complete' => $fresh->is_complete, 'completion_percentage' => $fresh->completion_percentage],
            userId: $userId,
        );

        broadcast(new CreativeBriefUpdated('updated', $fresh->id, $fresh->reference_number, $fresh->status));

        return $fresh;
    }

    public function transitionStatus(
        CreativeBrief $brief,
        string $status,
        ?string $clarificationNotes = null,
        ?int $creativeLeadId = null,
        ?int $userId = null,
    ): CreativeBrief {
        $report = $this->validator->syncBriefCompleteness($brief);

        if (in_array($status, ['submitted_for_review', 'under_review', 'ready_for_production'], true) && ! $report->isComplete) {
            $missingLabels = collect($report->missingMandatoryFields)
                ->pluck('label')
                ->merge(collect($report->missingMandatoryAssets)->pluck('label')->map(fn ($l) => "{$l} (file upload)"))
                ->implode(', ');

            throw ValidationException::withMessages([
                'status' => "Brief cannot be marked {$status} while mandatory requirements are incomplete: {$missingLabels}.",
            ]);
        }

        $updates = [
            'status' => $status,
            'clarification_notes' => $clarificationNotes ?? $brief->clarification_notes,
            'creative_lead_id' => $creativeLeadId !== null ? $creativeLeadId : $brief->creative_lead_id,
        ];

        if ($status === 'ready_for_production') {
            $updates['approved_by'] = $userId;
            $updates['approved_at'] = now();
        }

        $brief->update($updates);
        $fresh = $brief->fresh();

        if ($status === 'ready_for_production') {
            $fresh->projectRequest?->update(['project_tag' => 'ready_for_production']);
        } elseif ($status === 'changes_requested') {
            $fresh->projectRequest?->update(['project_tag' => 'brief_in_progress']);
        }

        $this->recordRevision(
            $fresh,
            "Status transitioned to {$status}.",
            $userId,
            $clarificationNotes,
        );

        $this->auditLogger->log(
            action: 'creative_brief.status_changed',
            module: 'creative_brief',
            summary: "Updated {$fresh->reference_number} status to {$status}.",
            auditable: $fresh,
            metadata: ['status' => $status, 'is_complete' => $fresh->is_complete],
            userId: $userId,
        );

        broadcast(new CreativeBriefUpdated('status_changed', $fresh->id, $fresh->reference_number, $fresh->status));

        return $fresh;
    }

    public function attachFile(
        CreativeBrief $brief,
        UploadedFile $file,
        string $category,
        ?string $title = null,
        ?int $templateAssetId = null,
        ?string $assetKey = null,
        ?int $userId = null,
    ): CreativeBriefAsset {
        if ($templateAssetId) {
            $tplAsset = CreativeBriefTemplateAsset::query()->find($templateAssetId);
            if ($tplAsset) {
                $assetKey = $tplAsset->asset_key;
                $category = $tplAsset->asset_category;
                $title = $title ?: $tplAsset->label;
            }
        }

        $stored = $this->assets->storeUploadedFile($file, "creative-briefs/{$brief->id}");

        $asset = CreativeBriefAsset::query()->create([
            'creative_brief_id' => $brief->id,
            'template_asset_id' => $templateAssetId,
            'asset_key' => $assetKey,
            'asset_category' => $category,
            'title' => $title ?: $stored['original_filename'],
            ...$stored,
            'uploaded_by' => $userId,
            'created_at' => now(),
        ]);

        $this->validator->syncBriefCompleteness($brief->fresh());

        return $asset;
    }

    public function attachLink(
        CreativeBrief $brief,
        string $url,
        string $category = 'inspiration_link',
        ?string $title = null,
        ?int $userId = null,
    ): CreativeBriefAsset {
        return CreativeBriefAsset::query()->create([
            'creative_brief_id' => $brief->id,
            'asset_category' => $category,
            'title' => $title ?: $url,
            'url' => $url,
            'uploaded_by' => $userId,
            'created_at' => now(),
        ]);
    }

    private function recordRevision(
        CreativeBrief $brief,
        string $summary,
        ?int $userId = null,
        ?string $clarificationNotes = null,
    ): void {
        $nextVersion = ((int) $brief->revisions()->max('version')) + 1;

        CreativeBriefRevision::query()->create([
            'creative_brief_id' => $brief->id,
            'version' => $nextVersion,
            'changed_by' => $userId,
            'change_summary' => $summary,
            'snapshot' => $brief->only([
                'project_name',
                'template_id',
                'field_values',
                'is_complete',
                'completion_percentage',
                'final_delivery_deadline',
                'status',
            ]),
            'clarification_notes' => $clarificationNotes,
            'created_at' => now(),
        ]);
    }
}
