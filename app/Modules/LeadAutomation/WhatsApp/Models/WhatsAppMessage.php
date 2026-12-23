<?php

namespace App\Modules\LeadAutomation\WhatsApp\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'contact_id',
        'conversation_id',
        'external_message_id',
        'direction',
        'message_type',
        'message_content',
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
        return $this->belongsTo(WhatsAppContact::class, 'contact_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(WhatsAppDeliveryLog::class, 'message_id');
    }
}
