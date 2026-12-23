<?php

namespace App\Modules\CreativeBrief\Models;

use App\Models\User;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreativeBrief extends Model
{
    protected $table = 'creative_briefs';

    public const STATUSES = [
        'draft',
        'submitted_for_review',
        'under_review',
        'changes_requested',
        'ready_for_production',
    ];

    protected $fillable = [
        'reference_number',
        'project_request_id',
        'template_id',
        'project_name',
        'client_name',
        'client_email',
        'client_company',
        'project_category',
        'description',
        'objectives',
        'creative_type',
        'design_requirements',
        'brand_guidelines',
        'visual_direction',
        'preferred_style',
        'colour_preferences',
        'typography_preferences',
        'required_dimensions',
        'required_formats',
        'deliverables_count',
        'start_date',
        'first_draft_deadline',
        'revision_deadline',
        'final_delivery_deadline',
        'important_notes',
        'restrictions',
        'special_requirements',
        'client_preferences',
        'field_values',
        'is_complete',
        'completion_percentage',
        'status',
        'clarification_notes',
        'creative_lead_id',
        'approved_by',
        'approved_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'deliverables_count' => 'integer',
            'start_date' => 'date',
            'first_draft_deadline' => 'date',
            'revision_deadline' => 'date',
            'final_delivery_deadline' => 'date',
            'field_values' => 'array',
            'is_complete' => 'boolean',
            'completion_percentage' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function projectRequest(): BelongsTo
    {
        return $this->belongsTo(ProjectRequest::class, 'project_request_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CreativeBriefTemplate::class, 'template_id');
    }

    public function creativeLead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creative_lead_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(CreativeBriefAsset::class, 'creative_brief_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CreativeBriefRevision::class, 'creative_brief_id')->orderByDesc('version');
    }
}
