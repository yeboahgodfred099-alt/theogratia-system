<?php

namespace App\Modules\CreativeBrief\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreativeBriefTemplate extends Model
{
    protected $table = 'creative_brief_templates';

    protected $fillable = [
        'name',
        'slug',
        'service_type',
        'description',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function fields(): HasMany
    {
        return $this->hasMany(CreativeBriefTemplateField::class, 'template_id')->orderBy('sort_order')->orderBy('id');
    }

    public function requiredAssets(): HasMany
    {
        return $this->hasMany(CreativeBriefTemplateAsset::class, 'template_id')->orderBy('sort_order')->orderBy('id');
    }

    public function briefs(): HasMany
    {
        return $this->hasMany(CreativeBrief::class, 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
