<?php

namespace App\Modules\LeadAutomation\Email\Models;

use Illuminate\Database\Eloquent\Model;

class EmailSyncLog extends Model
{
    public $timestamps = false;

    protected $table = 'email_sync_logs';

    protected $fillable = [
        'sync_source',
        'event_hash',
        'payload',
        'processing_status',
        'error_message',
        'processed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
