<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeDocument extends Model
{
    protected $table = 'knowledge_documents';

    protected $fillable = [
        'title',
        'collection_name',
        'graph_name',
        'original_filename',
        'extension',
        'mime_type',
        'file_size',
        'storage_path',
        'status',
        'vector_status',
        'graph_status',
        'chunks_count',
        'nodes_count',
        'edges_count',
        'error_message',
        'uploaded_by',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'chunks_count' => 'integer',
            'nodes_count' => 'integer',
            'edges_count' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
