<?php

namespace App\Modules\CreativeBrief\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreativeBriefAsset extends Model
{
    public $timestamps = false;

    protected $table = 'creative_brief_assets';

    public const CATEGORIES = [
        'reference_image',
        'brand_logo',
        'existing_design',
        'inspiration_link',
        'document',
        'video',
        'other',
    ];

    protected $fillable = [
        'creative_brief_id',
        'template_asset_id',
        'asset_key',
        'asset_category',
        'title',
        'url',
        'disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'file_size',
        'uploaded_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(CreativeBrief::class, 'creative_brief_id');
    }

    public function templateAsset(): BelongsTo
    {
        return $this->belongsTo(CreativeBriefTemplateAsset::class, 'template_asset_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function hasUploadedFile(): bool
    {
        return ! empty($this->storage_path) && $this->file_size > 0;
    }
}
