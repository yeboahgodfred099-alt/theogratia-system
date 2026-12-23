<?php

namespace App\Modules\ProjectIntake\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectRequestAttachment extends Model
{
    public $timestamps = false;

    protected $table = 'project_request_attachments';

    protected $fillable = [
        'project_request_id',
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

    public function projectRequest(): BelongsTo
    {
        return $this->belongsTo(ProjectRequest::class, 'project_request_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
