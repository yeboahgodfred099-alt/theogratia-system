<?php

namespace App\Modules\ProjectIntake\Services;

use App\Modules\ProjectIntake\Events\ProjectIntakeUpdated;
use App\Modules\ProjectIntake\Events\ProjectRequestApproved;
use App\Modules\ProjectIntake\Models\ProjectIntakeField;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use App\Modules\ProjectIntake\Models\ProjectRequestAttachment;
use App\Modules\ProjectIntake\Models\ProjectRequestStatusHistory;
use App\Services\Security\AuditLogger;
use App\Services\Storage\PrivateAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectIntakeService
{
    public function __construct(
        private readonly PrivateAssetService $assets,
        private readonly AuditLogger $auditLogger,
        private readonly EnquiryLookupService $enquiryLookup,
    ) {}

    public function generateReferenceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "PRJ-{$year}-";
        $latest = ProjectRequest::query()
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
     * Create a project intake record linked to a Module 1 enquiry (when provided).
     * Always begins in enquiry_review unless both Client Agreement & Internal Approval are explicitly recorded.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function createRequest(array $data, array $files = [], ?int $userId = null): ProjectRequest
    {
        $this->validateConfigurableFields($data['custom_fields'] ?? []);

        if (! empty($data['enquiry_channel']) && ! empty($data['enquiry_conversation_id'])) {
            $resolved = $this->enquiryLookup->resolveEnquiry(
                (string) $data['enquiry_channel'],
                (int) $data['enquiry_conversation_id'],
            );

            if ($resolved) {
                $data['enquiry_contact_id'] = $resolved['enquiry_contact_id'];
                $data['client_name'] = $data['client_name'] ?: $resolved['client_name'];
                $data['company'] = $data['company'] ?? $resolved['company'];
                $data['phone'] = $data['phone'] ?? $resolved['phone'];
                $data['email'] = $data['email'] ?: ($resolved['email'] ?? '');
            }
        }

        return DB::transaction(function () use ($data, $files, $userId): ProjectRequest {
            $project = ProjectRequest::query()->create([
                'reference_number' => $this->generateReferenceNumber(),
                'enquiry_channel' => $data['enquiry_channel'] ?? null,
                'enquiry_conversation_id' => $data['enquiry_conversation_id'] ?? null,
                'enquiry_contact_id' => $data['enquiry_contact_id'] ?? null,
                'client_name' => $data['client_name'],
                'company' => $data['company'] ?? null,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'project_title' => $data['project_title'],
                'project_category' => $data['project_category'],
                'description' => $data['description'],
                'objectives' => $data['objectives'] ?? null,
                'scope_of_work' => $data['scope_of_work'] ?? ($data['proposed_scope'] ?? null),
                'proposed_scope' => $data['proposed_scope'] ?? null,
                'expected_deliverables' => $data['expected_deliverables'] ?? null,
                'budget' => $data['budget'] ?? null,
                'commercial_terms' => $data['commercial_terms'] ?? null,
                'deadline' => $data['deadline'] ?? null,
                'priority' => $data['priority'] ?? 'medium',
                'additional_requirements' => $data['additional_requirements'] ?? null,
                'reference_links' => $data['reference_links'] ?? [],
                'custom_fields' => $data['custom_fields'] ?? [],
                'requires_creative_work' => (bool) ($data['requires_creative_work'] ?? false),
                'status' => 'enquiry_review',
                'project_tag' => 'pending_approval',
                'assigned_to' => $data['assigned_to'] ?? null,
                'submitted_by' => $userId,
                'enquiry_reviewed_by' => $userId,
                'enquiry_reviewed_at' => now(),
                'client_agreed' => false,
                'internal_approved' => false,
            ]);

            ProjectRequestStatusHistory::query()->create([
                'project_request_id' => $project->id,
                'from_status' => null,
                'to_status' => 'enquiry_review',
                'notes' => $project->enquiry_channel
                    ? "Enquiry intake opened from {$project->enquiry_channel} conversation #{$project->enquiry_conversation_id}."
                    : 'Project intake opened for enquiry review.',
                'changed_by' => $userId,
                'created_at' => now(),
            ]);

            foreach ($files as $file) {
                $stored = $this->assets->storeUploadedFile($file, "project-intake/{$project->id}");
                ProjectRequestAttachment::query()->create([
                    'project_request_id' => $project->id,
                    ...$stored,
                    'uploaded_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            $this->auditLogger->log(
                action: 'project_intake.created',
                module: 'project_intake',
                summary: "Opened project intake {$project->reference_number} ({$project->project_title}).",
                auditable: $project,
                metadata: [
                    'reference_number' => $project->reference_number,
                    'enquiry_channel' => $project->enquiry_channel,
                    'enquiry_conversation_id' => $project->enquiry_conversation_id,
                ],
                userId: $userId,
            );

            broadcast(new ProjectIntakeUpdated('submitted', $project->id, $project->reference_number, $project->status));

            return $project;
        });
    }

    public function recordClientAgreement(
        ProjectRequest $project,
        bool $agreed,
        ?string $proposedScope = null,
        ?string $commercialTerms = null,
        ?string $notes = null,
        ?int $userId = null,
    ): ProjectRequest {
        $fromStatus = $project->status;
        $nextStatus = $agreed
            ? ($project->internal_approved ? 'approved' : 'awaiting_internal_approval')
            : 'awaiting_client_agreement';

        $project->update([
            'proposed_scope' => $proposedScope ?? $project->proposed_scope,
            'scope_of_work' => $proposedScope ?? $project->scope_of_work,
            'commercial_terms' => $commercialTerms ?? $project->commercial_terms,
            'client_agreed' => $agreed,
            'client_agreed_at' => $agreed ? now() : null,
            'client_agreement_notes' => $notes,
            'status' => $nextStatus,
        ]);

        ProjectRequestStatusHistory::query()->create([
            'project_request_id' => $project->id,
            'from_status' => $fromStatus,
            'to_status' => $nextStatus,
            'notes' => ($agreed ? 'Client agreed to proposed scope & commercial terms.' : 'Client agreement pending/revoked.')
                .($notes ? " {$notes}" : ''),
            'changed_by' => $userId,
            'created_at' => now(),
        ]);

        $this->auditLogger->log(
            action: 'project_intake.client_agreement',
            module: 'project_intake',
            summary: ($agreed ? 'Recorded client agreement' : 'Updated client agreement status')." for {$project->reference_number}.",
            auditable: $project,
            userId: $userId,
        );

        broadcast(new ProjectIntakeUpdated('client_agreement', $project->id, $project->reference_number, $nextStatus));

        if ($nextStatus === 'approved' && $fromStatus !== 'approved') {
            ProjectRequestApproved::dispatch($project->fresh(), $userId);
        }

        return $project->fresh();
    }

    public function recordInternalApproval(
        ProjectRequest $project,
        bool $approved,
        ?string $notes = null,
        ?int $userId = null,
    ): ProjectRequest {
        $fromStatus = $project->status;

        $nextStatus = $approved ? 'approved' : 'rejected';
        $nextTag = $approved
            ? ($project->creativeBriefs()->exists() ? 'brief_in_progress' : 'needs_creative_brief')
            : 'rejected';

        $project->update([
            'internal_approved' => $approved,
            'internal_approved_by' => $userId,
            'internal_approved_at' => now(),
            'internal_approval_notes' => $notes,
            'status' => $nextStatus,
            'project_tag' => $nextTag,
        ]);

        ProjectRequestStatusHistory::query()->create([
            'project_request_id' => $project->id,
            'from_status' => $fromStatus,
            'to_status' => $nextStatus,
            'notes' => ($approved ? 'Internal decision-maker approved project.' : 'Project rejected internally.')
                .($notes ? " {$notes}" : ''),
            'changed_by' => $userId,
            'created_at' => now(),
        ]);

        $this->auditLogger->log(
            action: $approved ? 'project_intake.internally_approved' : 'project_intake.rejected',
            module: 'project_intake',
            summary: ($approved ? 'Internally approved' : 'Rejected')." project {$project->reference_number}.",
            auditable: $project,
            userId: $userId,
        );

        broadcast(new ProjectIntakeUpdated('internal_approval', $project->id, $project->reference_number, $nextStatus));

        if ($approved && $fromStatus !== 'approved') {
            ProjectRequestApproved::dispatch($project->fresh(), $userId);
        }

        return $project->fresh();
    }

    public function updateStatus(
        ProjectRequest $project,
        string $toStatus,
        ?string $notes = null,
        ?string $missingInfoNotes = null,
        ?int $assignedTo = null,
        ?int $userId = null,
    ): ProjectRequest {
        if (in_array($toStatus, ['approved', 'ready_to_start'], true) && ! $project->internal_approved) {
            throw ValidationException::withMessages([
                'status' => 'A project cannot become approved or ready to start until Internal Approval has been recorded.',
            ]);
        }

        $fromStatus = $project->status;
        $nextTag = $project->project_tag;
        if ($toStatus === 'rejected') {
            $nextTag = 'rejected';
        } elseif (in_array($toStatus, ['approved', 'ready_to_start'], true) && $project->project_tag === 'pending_approval') {
            $nextTag = $project->creativeBriefs()->exists() ? 'brief_in_progress' : 'needs_creative_brief';
        }

        $project->update([
            'status' => $toStatus,
            'project_tag' => $nextTag,
            'missing_info_notes' => $missingInfoNotes ?? $project->missing_info_notes,
            'assigned_to' => $assignedTo !== null ? $assignedTo : $project->assigned_to,
        ]);

        if ($fromStatus !== $toStatus || $notes) {
            ProjectRequestStatusHistory::query()->create([
                'project_request_id' => $project->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'notes' => $notes,
                'changed_by' => $userId,
                'created_at' => now(),
            ]);
        }

        $this->auditLogger->log(
            action: 'project_intake.status_changed',
            module: 'project_intake',
            summary: "Updated {$project->reference_number} status from {$fromStatus} to {$toStatus}.",
            auditable: $project,
            metadata: ['from' => $fromStatus, 'to' => $toStatus],
            userId: $userId,
        );

        broadcast(new ProjectIntakeUpdated('status_changed', $project->id, $project->reference_number, $toStatus));

        return $project->fresh();
    }

    /**
     * @param  array<string, mixed>  $customFields
     */
    private function validateConfigurableFields(array $customFields): void
    {
        $requiredFields = ProjectIntakeField::query()
            ->where('is_active', true)
            ->where('is_required', true)
            ->get();

        $errors = [];
        foreach ($requiredFields as $field) {
            $value = $customFields[$field->field_key] ?? null;
            if ($value === null || $value === '') {
                $errors["custom_fields.{$field->field_key}"] = "{$field->label} is required.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
