<?php

namespace App\Modules\CreativeBrief\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\CreativeBrief\Models\CreativeBrief;
use App\Modules\CreativeBrief\Models\CreativeBriefAsset;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplate;
use App\Modules\CreativeBrief\Services\BriefCompletenessValidator;
use App\Modules\CreativeBrief\Services\CreativeBriefService;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use App\Services\Storage\PrivateAssetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreativeBriefController extends Controller
{
    public function overview(): Response
    {
        $recent = CreativeBrief::query()
            ->with(['creativeLead:id,name', 'projectRequest:id,reference_number', 'template:id,name,service_type'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (CreativeBrief $b) => [
                'id' => $b->id,
                'reference_number' => $b->reference_number,
                'project_name' => $b->project_name,
                'client_name' => $b->client_name,
                'template_name' => $b->template?->name,
                'status' => $b->status,
                'is_complete' => $b->is_complete,
                'completion_percentage' => $b->completion_percentage,
                'final_delivery_deadline' => $b->final_delivery_deadline?->toDateString(),
                'creative_lead' => $b->creativeLead?->name,
                'project_reference' => $b->projectRequest?->reference_number,
            ]);

        $projectsAwaitingBrief = ProjectRequest::query()
            ->where('internal_approved', true)
            ->whereIn('status', ['approved', 'ready_to_start'])
            ->doesntHave('creativeBriefs')
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (ProjectRequest $p) => [
                'id' => $p->id,
                'reference_number' => $p->reference_number,
                'project_title' => $p->project_title,
                'client_name' => $p->client_name,
                'project_category' => $p->project_category,
                'deadline' => $p->deadline?->toDateString(),
                'project_tag' => $p->project_tag ?? 'needs_creative_brief',
                'tag_label' => $p->tagLabel(),
            ]);

        return Inertia::render('CreativeBrief/Overview', [
            'stats' => [
                'total' => CreativeBrief::query()->count(),
                'awaiting_requirements' => $projectsAwaitingBrief->count(),
                'draft' => CreativeBrief::query()->where('status', 'draft')->count(),
                'submitted_for_review' => CreativeBrief::query()->whereIn('status', ['submitted_for_review', 'under_review'])->count(),
                'changes_requested' => CreativeBrief::query()->where('status', 'changes_requested')->count(),
                'ready_for_production' => CreativeBrief::query()->where('status', 'ready_for_production')->count(),
                'templates_count' => CreativeBriefTemplate::query()->where('is_active', true)->count(),
            ],
            'recentBriefs' => $recent,
            'projectsAwaitingBrief' => $projectsAwaitingBrief,
        ]);
    }

    public function index(Request $request): Response
    {
        $statusFilter = $request->string('status')->toString();
        $search = $request->string('q')->toString();
        $preselectedProjectId = $request->integer('project_id') ?: null;

        $briefs = CreativeBrief::query()
            ->with(['creativeLead:id,name', 'projectRequest:id,reference_number', 'template:id,name'])
            ->withCount(['assets', 'revisions'])
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('reference_number', 'like', "%{$search}%")
                        ->orWhere('project_name', 'like', "%{$search}%")
                        ->orWhere('client_name', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (CreativeBrief $b) => [
                'id' => $b->id,
                'reference_number' => $b->reference_number,
                'project_name' => $b->project_name,
                'client_name' => $b->client_name,
                'template_name' => $b->template?->name,
                'status' => $b->status,
                'is_complete' => $b->is_complete,
                'completion_percentage' => $b->completion_percentage,
                'final_delivery_deadline' => $b->final_delivery_deadline?->toDateString(),
                'creative_lead' => $b->creativeLead?->name,
                'project_reference' => $b->projectRequest?->reference_number,
                'assets_count' => $b->assets_count,
                'revisions_count' => $b->revisions_count,
            ]);

        $approvedProjects = ProjectRequest::query()
            ->where('internal_approved', true)
            ->whereIn('status', ['approved', 'ready_to_start'])
            ->orderByDesc('id')
            ->get(['id', 'reference_number', 'project_title', 'client_name', 'project_category', 'description', 'deadline', 'project_tag'])
            ->map(fn (ProjectRequest $p) => [
                'id' => $p->id,
                'reference_number' => $p->reference_number,
                'project_title' => $p->project_title,
                'client_name' => $p->client_name,
                'project_category' => $p->project_category,
                'description' => $p->description,
                'deadline' => $p->deadline?->toDateString(),
                'project_tag' => $p->project_tag ?? 'needs_creative_brief',
                'tag_label' => $p->tagLabel(),
            ]);

        $projectsAwaitingBrief = ProjectRequest::query()
            ->where('internal_approved', true)
            ->whereIn('status', ['approved', 'ready_to_start'])
            ->doesntHave('creativeBriefs')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ProjectRequest $p) => [
                'id' => $p->id,
                'reference_number' => $p->reference_number,
                'project_title' => $p->project_title,
                'client_name' => $p->client_name,
                'project_category' => $p->project_category,
                'deadline' => $p->deadline?->toDateString(),
                'project_tag' => $p->project_tag ?? 'needs_creative_brief',
                'tag_label' => $p->tagLabel(),
            ]);

        $templates = CreativeBriefTemplate::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'service_type', 'description']);

        return Inertia::render('CreativeBrief/Briefs', [
            'briefs' => $briefs,
            'approvedProjects' => $approvedProjects,
            'projectsAwaitingBrief' => $projectsAwaitingBrief,
            'templates' => $templates,
            'preselectedProjectId' => $preselectedProjectId,
            'activeStatus' => $statusFilter,
            'search' => $search,
            'statuses' => CreativeBrief::STATUSES,
            'teamMembers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CreativeBriefService $service): RedirectResponse
    {
        $validated = $request->validate([
            'project_request_id' => ['required', 'integer', 'exists:project_requests,id'],
            'template_id' => ['required', 'integer', 'exists:creative_brief_templates,id'],
            'project_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'objectives' => ['nullable', 'string'],
            'final_delivery_deadline' => ['nullable', 'date'],
            'creative_lead_id' => ['nullable', 'integer', 'exists:users,id'],
            'field_values' => ['nullable', 'array'],
        ]);

        $project = ProjectRequest::query()->findOrFail($validated['project_request_id']);
        $template = CreativeBriefTemplate::query()->findOrFail($validated['template_id']);

        $brief = $service->createForProject(
            project: $project,
            template: $template,
            data: $validated,
            userId: $request->user()->id,
        );

        return redirect()
            ->route('creative-brief.show', $brief)
            ->with('success', "Creative brief {$brief->reference_number} initialized from {$template->name}. Complete all mandatory fields and asset uploads.");
    }

    public function show(CreativeBrief $creativeBrief, BriefCompletenessValidator $validator): Response
    {
        $creativeBrief->load([
            'projectRequest:id,reference_number,project_title,client_name',
            'template.fields',
            'template.requiredAssets',
            'creativeLead:id,name',
            'approver:id,name',
            'assets',
            'revisions.actor:id,name',
        ]);

        $completeness = $validator->evaluate($creativeBrief);

        return Inertia::render('CreativeBrief/Show', [
            'brief' => [
                'id' => $creativeBrief->id,
                'reference_number' => $creativeBrief->reference_number,
                'project_request' => $creativeBrief->projectRequest ? [
                    'id' => $creativeBrief->projectRequest->id,
                    'reference_number' => $creativeBrief->projectRequest->reference_number,
                    'project_title' => $creativeBrief->projectRequest->project_title,
                ] : null,
                'template' => $creativeBrief->template ? [
                    'id' => $creativeBrief->template->id,
                    'name' => $creativeBrief->template->name,
                    'service_type' => $creativeBrief->template->service_type,
                    'fields' => $creativeBrief->template->fields->map(fn ($f) => [
                        'id' => $f->id,
                        'section' => $f->section,
                        'field_key' => $f->field_key,
                        'label' => $f->label,
                        'field_type' => $f->field_type,
                        'options' => $f->options,
                        'is_required' => $f->is_required,
                        'placeholder' => $f->placeholder,
                    ]),
                    'required_assets' => $creativeBrief->template->requiredAssets->map(fn ($a) => [
                        'id' => $a->id,
                        'asset_key' => $a->asset_key,
                        'label' => $a->label,
                        'asset_category' => $a->asset_category,
                        'is_required' => $a->is_required,
                        'description' => $a->description,
                    ]),
                ] : null,
                'project_name' => $creativeBrief->project_name,
                'client_name' => $creativeBrief->client_name,
                'client_email' => $creativeBrief->client_email,
                'client_company' => $creativeBrief->client_company,
                'project_category' => $creativeBrief->project_category,
                'description' => $creativeBrief->description,
                'objectives' => $creativeBrief->objectives,
                'final_delivery_deadline' => $creativeBrief->final_delivery_deadline?->toDateString(),
                'important_notes' => $creativeBrief->important_notes,
                'restrictions' => $creativeBrief->restrictions,
                'field_values' => $creativeBrief->field_values ?? [],
                'status' => $creativeBrief->status,
                'clarification_notes' => $creativeBrief->clarification_notes,
                'creative_lead_id' => $creativeBrief->creative_lead_id,
                'creative_lead_name' => $creativeBrief->creativeLead?->name,
                'approver_name' => $creativeBrief->approver?->name,
                'approved_at' => $creativeBrief->approved_at?->toIso8601String(),
                'assets' => $creativeBrief->assets->map(fn (CreativeBriefAsset $a) => [
                    'id' => $a->id,
                    'template_asset_id' => $a->template_asset_id,
                    'asset_key' => $a->asset_key,
                    'asset_category' => $a->asset_category,
                    'title' => $a->title,
                    'url' => $a->url,
                    'original_filename' => $a->original_filename,
                    'file_size' => $a->file_size,
                    'has_file' => $a->hasUploadedFile(),
                    'created_at' => $a->created_at?->toIso8601String(),
                ]),
                'revisions' => $creativeBrief->revisions->map(fn ($r) => [
                    'id' => $r->id,
                    'version' => $r->version,
                    'change_summary' => $r->change_summary,
                    'clarification_notes' => $r->clarification_notes,
                    'actor' => $r->actor?->name ?? 'System',
                    'created_at' => $r->created_at?->toIso8601String(),
                ]),
            ],
            'completeness' => $completeness->toArray(),
            'statuses' => CreativeBrief::STATUSES,
            'assetCategories' => CreativeBriefAsset::CATEGORIES,
            'teamMembers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, CreativeBrief $creativeBrief, CreativeBriefService $service): RedirectResponse
    {
        $validated = $request->validate([
            'project_name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'objectives' => ['nullable', 'string'],
            'final_delivery_deadline' => ['nullable', 'date'],
            'important_notes' => ['nullable', 'string'],
            'restrictions' => ['nullable', 'string'],
            'creative_lead_id' => ['nullable', 'integer', 'exists:users,id'],
            'field_values' => ['nullable', 'array'],
        ]);

        $updated = $service->update($creativeBrief, $validated, $request->user()->id);

        return back()->with('success', "Creative brief {$updated->reference_number} saved ({$updated->completion_percentage}% complete).");
    }

    public function updateStatus(Request $request, CreativeBrief $creativeBrief, CreativeBriefService $service): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(CreativeBrief::STATUSES)],
            'clarification_notes' => ['nullable', 'string', 'max:2000'],
            'creative_lead_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if ($validated['status'] === 'ready_for_production' && ! $request->user()->hasPermission('creative_brief.approve')) {
            abort(403, 'Only the Creative Lead (or authorized approver) can mark a brief Ready for Production.');
        }

        $service->transitionStatus(
            brief: $creativeBrief,
            status: $validated['status'],
            clarificationNotes: $validated['clarification_notes'] ?? null,
            creativeLeadId: $validated['creative_lead_id'] ?? null,
            userId: $request->user()->id,
        );

        return back()->with('success', "Brief {$creativeBrief->reference_number} updated to {$validated['status']}.");
    }

    public function addAsset(Request $request, CreativeBrief $creativeBrief, CreativeBriefService $service): RedirectResponse
    {
        $validated = $request->validate([
            'template_asset_id' => ['nullable', 'integer', 'exists:creative_brief_template_assets,id'],
            'asset_key' => ['nullable', 'string', 'max:80'],
            'asset_category' => ['required', Rule::in(CreativeBriefAsset::CATEGORIES)],
            'title' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:500'],
            'file' => ['nullable', 'file', 'max:20480'],
        ]);

        if ($request->hasFile('file')) {
            $service->attachFile(
                brief: $creativeBrief,
                file: $request->file('file'),
                category: $validated['asset_category'],
                title: $validated['title'] ?? null,
                templateAssetId: $validated['template_asset_id'] ?? null,
                assetKey: $validated['asset_key'] ?? null,
                userId: $request->user()->id,
            );
        } elseif (! empty($validated['url'])) {
            $service->attachLink(
                brief: $creativeBrief,
                url: $validated['url'],
                category: $validated['asset_category'],
                title: $validated['title'] ?? null,
                userId: $request->user()->id,
            );
        } else {
            return back()->with('error', 'Upload an actual file or provide an inspiration URL.');
        }

        return back()->with('success', 'Creative asset attached and completeness re-evaluated.');
    }

    public function assetsIndex(): Response
    {
        $assets = CreativeBriefAsset::query()
            ->with('brief:id,reference_number,project_name')
            ->latest('created_at')
            ->limit(100)
            ->get()
            ->map(fn (CreativeBriefAsset $a) => [
                'id' => $a->id,
                'asset_category' => $a->asset_category,
                'title' => $a->title,
                'url' => $a->url,
                'original_filename' => $a->original_filename,
                'file_size' => $a->file_size,
                'brief' => $a->brief ? [
                    'id' => $a->brief->id,
                    'reference_number' => $a->brief->reference_number,
                    'project_name' => $a->brief->project_name,
                ] : null,
                'created_at' => $a->created_at?->toIso8601String(),
            ]);

        return Inertia::render('CreativeBrief/Assets', [
            'assets' => $assets,
        ]);
    }

    public function downloadAsset(CreativeBriefAsset $asset, PrivateAssetService $assets): StreamedResponse
    {
        abort_unless($asset->disk && $asset->storage_path, 404, 'No downloadable file attached to this asset.');

        return $assets->download($asset->disk, $asset->storage_path, $asset->original_filename ?? 'asset');
    }
}
