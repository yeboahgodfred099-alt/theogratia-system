<?php

namespace App\Modules\LeadAutomation\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppWebhookEvent extends Model
{
    public $timestamps = false;

    protected $table = 'whatsapp_webhook_events';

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
