<?php

namespace App\Modules\LeadAutomation\Telegram\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramDeliveryLog extends Model
{
    public $timestamps = false;

    protected $table = 'telegram_delivery_logs';

    protected $fillable = [
        'message_id',
        'external_message_id',
        'status',
        'provider_response',
        'error_message',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'provider_response' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(TelegramMessage::class, 'message_id');
    }
}
