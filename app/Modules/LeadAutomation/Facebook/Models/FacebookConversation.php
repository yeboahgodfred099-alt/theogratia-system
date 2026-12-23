<?php

namespace App\Modules\LeadAutomation\Facebook\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FacebookConversation extends Model
{
    protected $table = 'facebook_conversations';

    protected $fillable = [
        'contact_id',
        'page_id',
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
        return $this->belongsTo(FacebookContact::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FacebookMessage::class, 'conversation_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
