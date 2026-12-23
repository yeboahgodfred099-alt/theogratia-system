<?php

namespace App\Modules\LeadAutomation\Email\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailConversation extends Model
{
    protected $table = 'email_conversations';

    protected $fillable = [
        'contact_id',
        'provider_thread_id',
        'subject',
        'status',
        'ai_auto_reply',
        'assigned_to',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'ai_auto_reply' => 'boolean',
            'last_message_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(EmailContact::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'conversation_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
