<?php

namespace App\Modules\LeadAutomation\Telegram\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramWebhookEvent extends Model
{
    public $timestamps = false;

    protected $table = 'telegram_webhook_events';

    protected $fillable = [
        'update_id',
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
