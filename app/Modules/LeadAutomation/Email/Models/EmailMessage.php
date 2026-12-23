<?php

namespace App\Modules\LeadAutomation\Email\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailMessage extends Model
{
    protected $table = 'email_messages';

    protected $fillable = [
        'contact_id',
        'conversation_id',
        'external_message_id',
        'rfc_message_id',
        'in_reply_to',
        'subject',
        'direction',
        'message_type',
        'message_content',
        'body_html_sanitized',
        'media_payload',
        'ai_generated',
        'ai_model',
        'delivery_status',
        'processing_status',
        'error_message',
        'sent_by_user_id',
        'received_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'media_payload' => 'array',
            'ai_generated' => 'boolean',
            'received_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(EmailContact::class, 'contact_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(EmailConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(EmailDeliveryLog::class, 'message_id');
    }
}
