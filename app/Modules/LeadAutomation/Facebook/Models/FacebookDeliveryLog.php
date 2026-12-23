<?php

namespace App\Modules\LeadAutomation\Facebook\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacebookDeliveryLog extends Model
{
    public $timestamps = false;

    protected $table = 'facebook_delivery_logs';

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
        return $this->belongsTo(FacebookMessage::class, 'message_id');
    }
}
