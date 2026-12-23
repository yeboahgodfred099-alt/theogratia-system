<?php

namespace App\Modules\LeadAutomation\Instagram\Models;

use Illuminate\Database\Eloquent\Model;

class InstagramWebhookEvent extends Model
{
    public $timestamps = false;

    protected $table = 'instagram_webhook_events';

    protected $fillable = [
        'event_hash',
        'event_type',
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
