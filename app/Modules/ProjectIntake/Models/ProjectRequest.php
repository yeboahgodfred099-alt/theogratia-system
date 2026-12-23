<?php

namespace App\Modules\ProjectIntake\Models;

use App\Models\User;
use App\Modules\CreativeBrief\Models\CreativeBrief;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectRequest extends Model
{
    protected $table = 'project_requests';

    public const STATUSES = [
        'enquiry_review',
        'information_required',
        'awaiting_internal_approval',
        'approved',
        'rejected',
        'ready_to_start',
    ];

    public const TAGS = [
        'pending_approval' => 'Pending Approval',
        'needs_creative_brief' => 'Needs Creative Brief',
        'brief_in_progress' => 'Brief In Progress',
        'ready_for_production' => 'Ready for Production',
        'rejected' => 'Rejected',
    ];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    protected $fillable = [
        'reference_number',
        'enquiry_channel',
        'enquiry_conversation_id',
        'enquiry_contact_id',
        'client_name',
        'company',
        'email',
        'phone',
        'project_title',
        'project_category',
        'description',
        'objectives',
        'scope_of_work',
        'proposed_scope',
        'expected_deliverables',
        'budget',
        'commercial_terms',
        'deadline',
        'priority',
        'additional_requirements',
        'reference_links',
        'custom_fields',
        'requires_creative_work',
        'status',
        'project_tag',
        'missing_info_notes',
        'assigned_to',
        'submitted_by',
        'enquiry_reviewed_by',
        'enquiry_reviewed_at',
        'client_agreed',
        'client_agreed_at',
        'client_agreement_notes',
        'internal_approved',
        'internal_approved_by',
        'internal_approved_at',
        'internal_approval_notes',
    ];

    protected function casts(): array
    {
        return [
            'enquiry_conversation_id' => 'integer',
            'enquiry_contact_id' => 'integer',
            'deadline' => 'date',
            'reference_links' => 'array',
            'custom_fields' => 'array',
            'requires_creative_work' => 'boolean',
            'enquiry_reviewed_at' => 'datetime',
            'client_agreed' => 'boolean',
            'client_agreed_at' => 'datetime',
            'internal_approved' => 'boolean',
            'internal_approved_at' => 'datetime',
        ];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectRequestAttachment::class, 'project_request_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ProjectRequestStatusHistory::class, 'project_request_id')->orderByDesc('created_at');
    }

    public function creativeBriefs(): HasMany
    {
        return $this->hasMany(CreativeBrief::class, 'project_request_id')->latest();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function enquiryReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enquiry_reviewed_by');
    }

    public function internalApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'internal_approved_by');
    }

    public function isApprovedProject(): bool
    {
        return $this->internal_approved
            && in_array($this->status, ['approved', 'ready_to_start'], true);
    }

    public function tagLabel(): string
    {
        return self::TAGS[$this->project_tag ?? 'pending_approval'] ?? 'Pending Approval';
    }

    /**
     * Identify missing recommended fields before approval/handoff.
     *
     * @return array<int, string>
     */
    public function detectMissingFields(): array
    {
        $recommended = [
            'objectives' => 'Project Objectives',
            'scope_of_work' => 'Agreed Scope of Work',
            'expected_deliverables' => 'Expected Deliverables',
            'commercial_terms' => 'Commercial Terms / Budget',
            'deadline' => 'Project Deadline',
        ];

        $missing = [];
        foreach ($recommended as $attr => $label) {
            if ($attr === 'commercial_terms') {
                if (empty($this->commercial_terms) && empty($this->budget)) {
                    $missing[] = $label;
                }

                continue;
            }

            if (empty($this->getAttribute($attr))) {
                $missing[] = $label;
            }
        }

        return $missing;
    }
}
