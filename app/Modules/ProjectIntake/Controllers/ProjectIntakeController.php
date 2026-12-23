<?php

namespace App\Modules\ProjectIntake\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ProjectIntake\Models\ProjectIntakeField;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use App\Modules\ProjectIntake\Models\ProjectRequestAttachment;
use App\Modules\ProjectIntake\Services\EnquiryLookupService;
use App\Modules\ProjectIntake\Services\ProjectIntakeService;
use App\Services\Storage\PrivateAssetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectIntakeController extends Controller
{
    public function overview(): Response
    {
        $recent = ProjectRequest::query()
            ->with('assignee:id,name')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (ProjectRequest $p) => [
                'id' => $p->id,
                'reference_number' => $p->reference_number,
                'enquiry_channel' => $p->enquiry_channel,
                'project_title' => $p->project_title,
                'client_name' => $p->client_name,
                'company' => $p->company,
                'priority' => $p->priority,
                'status' => $p->status,
                'project_tag' => $p->project_tag ?? 'pending_approval',
                'tag_label' => $p->tagLabel(),
                'internal_approved' => $p->internal_approved,
                'requires_creative_work' => $p->requires_creative_work,
                'deadline' => $p->deadline?->toDateString(),
                'assignee' => $p->assignee?->name,
                'missing_fields' => $p->detectMissingFields(),
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        return Inertia::render('ProjectIntake/Overview', [
            'stats' => [
                'total' => ProjectRequest::query()->count(),
                'enquiry_review' => ProjectRequest::query()->where('status', 'enquiry_review')->count(),
                'awaiting_internal_approval' => ProjectRequest::query()->where('internal_approved', false)->where('status', '!=', 'rejected')->count(),
                'needs_creative_brief' => ProjectRequest::query()->where('project_tag', 'needs_creative_brief')->count(),
                'approved' => ProjectRequest::query()->whereIn('status', ['approved', 'ready_to_start'])->count(),
                'information_required' => ProjectRequest::query()->where('status', 'information_required')->count(),
            ],
            'recentRequests' => $recent,
            'configurableFields' => ProjectIntakeField::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function index(Request $request, EnquiryLookupService $enquiryLookup): Response
    {
        $statusFilter = $request->string('status')->toString();
        $tagFilter = $request->string('tag')->toString();
        $search = $request->string('q')->toString();

        $requests = ProjectRequest::query()
            ->with('assignee:id,name')
            ->withCount(['attachments', 'creativeBriefs'])
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($tagFilter !== '', fn ($q) => $q->where('project_tag', $tagFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('reference_number', 'like', "%{$search}%")
                        ->orWhere('project_title', 'like', "%{$search}%")
                        ->orWhere('client_name', 'like', "%{$search}%")
                        ->orWhere('company', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (ProjectRequest $p) => [
                'id' => $p->id,
                'reference_number' => $p->reference_number,
                'enquiry_channel' => $p->enquiry_channel,
                'enquiry_conversation_id' => $p->enquiry_conversation_id,
                'client_name' => $p->client_name,
                'company' => $p->company,
                'email' => $p->email,
                'project_title' => $p->project_title,
                'project_category' => $p->project_category,
                'priority' => $p->priority,
                'status' => $p->status,
                'project_tag' => $p->project_tag ?? 'pending_approval',
                'tag_label' => $p->tagLabel(),
                'internal_approved' => $p->internal_approved,
                'deadline' => $p->deadline?->toDateString(),
                'requires_creative_work' => $p->requires_creative_work,
                'attachments_count' => $p->attachments_count,
                'creative_briefs_count' => $p->creative_briefs_count,
                'missing_fields_count' => count($p->detectMissingFields()),
                'assignee' => $p->assignee?->name,
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        return Inertia::render('ProjectIntake/Requests', [
            'requests' => $requests,
            'recentEnquiries' => $enquiryLookup->listRecentEnquiries(8),
            'activeStatus' => $statusFilter,
            'activeTag' => $tagFilter,
            'search' => $search,
            'statuses' => ProjectRequest::STATUSES,
            'tags' => ProjectRequest::TAGS,
            'priorities' => ProjectRequest::PRIORITIES,
            'customFields' => ProjectIntakeField::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'teamMembers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, ProjectIntakeService $service): RedirectResponse
    {
        $validated = $request->validate([
            'enquiry_channel' => ['nullable', 'string', Rule::in(['whatsapp', 'telegram', 'facebook', 'instagram', 'email'])],
            'enquiry_conversation_id' => ['nullable', 'integer', 'min:1'],
            'client_name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'project_title' => ['required', 'string', 'max:255'],
            'project_category' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string'],
            'objectives' => ['nullable', 'string'],
            'proposed_scope' => ['nullable', 'string'],
            'scope_of_work' => ['nullable', 'string'],
            'expected_deliverables' => ['nullable', 'string'],
            'budget' => ['nullable', 'string', 'max:100'],
            'commercial_terms' => ['nullable', 'string'],
            'deadline' => ['nullable', 'date'],
            'priority' => ['required', Rule::in(ProjectRequest::PRIORITIES)],
            'additional_requirements' => ['nullable', 'string'],
            'reference_links' => ['nullable', 'array'],
            'reference_links.*' => ['nullable', 'string', 'max:500'],
            'custom_fields' => ['nullable', 'array'],
            'requires_creative_work' => ['boolean'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:10240'],
        ]);

        $project = $service->createRequest(
            data: $validated,
            files: $request->file('attachments', []),
            userId: $request->user()->id,
        );

        return redirect()
            ->route('project-intake.show', $project)
            ->with('success', "Enquiry intake {$project->reference_number} opened for review & approval.");
    }

    public function show(ProjectRequest $projectRequest): Response
    {
        $projectRequest->load([
            'attachments',
            'statusHistories.actor:id,name',
            'assignee:id,name',
            'internalApprover:id,name',
            'creativeBriefs.template:id,name,service_type',
        ]);

        return Inertia::render('ProjectIntake/Show', [
            'project' => [
                'id' => $projectRequest->id,
                'reference_number' => $projectRequest->reference_number,
                'enquiry_channel' => $projectRequest->enquiry_channel,
                'enquiry_conversation_id' => $projectRequest->enquiry_conversation_id,
                'client_name' => $projectRequest->client_name,
                'company' => $projectRequest->company,
                'email' => $projectRequest->email,
                'phone' => $projectRequest->phone,
                'project_title' => $projectRequest->project_title,
                'project_category' => $projectRequest->project_category,
                'description' => $projectRequest->description,
                'objectives' => $projectRequest->objectives,
                'proposed_scope' => $projectRequest->proposed_scope,
                'scope_of_work' => $projectRequest->scope_of_work,
                'expected_deliverables' => $projectRequest->expected_deliverables,
                'budget' => $projectRequest->budget,
                'commercial_terms' => $projectRequest->commercial_terms,
                'deadline' => $projectRequest->deadline?->toDateString(),
                'priority' => $projectRequest->priority,
                'additional_requirements' => $projectRequest->additional_requirements,
                'reference_links' => $projectRequest->reference_links ?? [],
                'custom_fields' => $projectRequest->custom_fields ?? [],
                'requires_creative_work' => $projectRequest->requires_creative_work,
                'status' => $projectRequest->status,
                'project_tag' => $projectRequest->project_tag ?? 'pending_approval',
                'tag_label' => $projectRequest->tagLabel(),
                'is_approved_project' => $projectRequest->isApprovedProject(),
                'internal_approved' => $projectRequest->internal_approved,
                'internal_approved_at' => $projectRequest->internal_approved_at?->toIso8601String(),
                'internal_approval_notes' => $projectRequest->internal_approval_notes,
                'internal_approver_name' => $projectRequest->internalApprover?->name,
                'missing_info_notes' => $projectRequest->missing_info_notes,
                'missing_fields' => $projectRequest->detectMissingFields(),
                'assigned_to' => $projectRequest->assigned_to,
                'assignee_name' => $projectRequest->assignee?->name,
                'created_at' => $projectRequest->created_at?->toIso8601String(),
                'attachments' => $projectRequest->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_filename' => $a->original_filename,
                    'mime_type' => $a->mime_type,
                    'file_size' => $a->file_size,
                    'created_at' => $a->created_at?->toIso8601String(),
                ]),
                'histories' => $projectRequest->statusHistories->map(fn ($h) => [
                    'id' => $h->id,
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'notes' => $h->notes,
                    'actor' => $h->actor?->name ?? 'System',
                    'created_at' => $h->created_at?->toIso8601String(),
                ]),
                'creative_briefs' => $projectRequest->creativeBriefs->map(fn ($b) => [
                    'id' => $b->id,
                    'reference_number' => $b->reference_number,
                    'project_name' => $b->project_name,
                    'template_name' => $b->template?->name,
                    'status' => $b->status,
                    'is_complete' => $b->is_complete,
                    'completion_percentage' => $b->completion_percentage,
                ]),
            ],
            'statuses' => ProjectRequest::STATUSES,
            'teamMembers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function recordClientAgreement(Request $request, ProjectRequest $projectRequest, ProjectIntakeService $service): RedirectResponse
    {
        $validated = $request->validate([
            'client_agreed' => ['required', 'boolean'],
            'proposed_scope' => ['nullable', 'string'],
            'commercial_terms' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->recordClientAgreement(
            project: $projectRequest,
            agreed: (bool) $validated['client_agreed'],
            proposedScope: $validated['proposed_scope'] ?? null,
            commercialTerms: $validated['commercial_terms'] ?? null,
            notes: $validated['notes'] ?? null,
            userId: $request->user()->id,
        );

        return back()->with('success', 'Client agreement decision recorded.');
    }

    public function recordInternalApproval(Request $request, ProjectRequest $projectRequest, ProjectIntakeService $service): RedirectResponse
    {
        $validated = $request->validate([
            'internal_approved' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->recordInternalApproval(
            project: $projectRequest,
            approved: (bool) $validated['internal_approved'],
            notes: $validated['notes'] ?? null,
            userId: $request->user()->id,
        );

        return back()->with('success', $validated['internal_approved']
            ? "Project {$projectRequest->reference_number} internally approved."
            : "Project {$projectRequest->reference_number} rejected.");
    }

    public function updateStatus(Request $request, ProjectRequest $projectRequest, ProjectIntakeService $service): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(ProjectRequest::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'missing_info_notes' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $service->updateStatus(
            project: $projectRequest,
            toStatus: $validated['status'],
            notes: $validated['notes'] ?? null,
            missingInfoNotes: $validated['missing_info_notes'] ?? null,
            assignedTo: $validated['assigned_to'] ?? null,
            userId: $request->user()->id,
        );

        return back()->with('success', "Project {$projectRequest->reference_number} updated to {$validated['status']}.");
    }

    public function downloadAttachment(ProjectRequestAttachment $attachment, PrivateAssetService $assets): StreamedResponse
    {
        return $assets->download($attachment->disk, $attachment->storage_path, $attachment->original_filename);
    }

    public function storeField(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', Rule::in(['text', 'textarea', 'select', 'number', 'date'])],
            'is_required' => ['boolean'],
            'options_csv' => ['nullable', 'string'],
        ]);

        $fieldKey = Str::snake($validated['label']);
        $options = ! empty($validated['options_csv'])
            ? array_values(array_filter(array_map('trim', explode(',', $validated['options_csv']))))
            : null;

        ProjectIntakeField::query()->updateOrCreate(
            ['field_key' => $fieldKey],
            [
                'label' => $validated['label'],
                'field_type' => $validated['field_type'],
                'is_required' => (bool) ($validated['is_required'] ?? false),
                'is_active' => true,
                'options' => $options,
                'sort_order' => ProjectIntakeField::query()->count() + 1,
            ]
        );

        return back()->with('success', "Intake field \"{$validated['label']}\" saved.");
    }

    public function destroyField(ProjectIntakeField $field): RedirectResponse
    {
        $field->delete();

        return back()->with('info', 'Intake field removed.');
    }
}
