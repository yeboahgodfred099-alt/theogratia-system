<?php

namespace App\Modules\CreativeBrief\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreativeBriefTemplateAsset extends Model
{
    protected $table = 'creative_brief_template_assets';

    protected $fillable = [
        'template_id',
        'asset_key',
        'label',
        'asset_category',
        'is_required',
        'description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CreativeBriefTemplate::class, 'template_id');
    }
}
