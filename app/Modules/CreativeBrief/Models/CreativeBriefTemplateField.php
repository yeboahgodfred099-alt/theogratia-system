<?php

namespace App\Modules\CreativeBrief\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreativeBriefTemplateField extends Model
{
    protected $table = 'creative_brief_template_fields';

    public const SECTIONS = [
        'creative_info' => 'Creative Information',
        'deliverables_specs' => 'Deliverables & Specifications',
        'creative_direction' => 'Creative Direction',
        'deadline' => 'Deadline',
        'additional' => 'Additional Instructions',
    ];

    protected $fillable = [
        'template_id',
        'section',
        'field_key',
        'label',
        'field_type',
        'options',
        'is_required',
        'placeholder',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CreativeBriefTemplate::class, 'template_id');
    }
}
