<?php

namespace App\Modules\ProjectIntake\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectIntakeField extends Model
{
    protected $table = 'project_intake_fields';

    protected $fillable = [
        'field_key',
        'label',
        'field_type',
        'is_required',
        'is_active',
        'options',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_active' => 'boolean',
            'options' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
