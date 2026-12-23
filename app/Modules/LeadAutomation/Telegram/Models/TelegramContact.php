<?php

namespace App\Modules\LeadAutomation\Telegram\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TelegramContact extends Model
{
    protected $table = 'telegram_contacts';

    protected $fillable = [
        'telegram_user_id',
        'chat_id',
        'username',
        'first_name',
        'last_name',
        'language_code',
        'metadata',
        'last_interaction_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'last_interaction_at' => 'datetime',
        ];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(TelegramConversation::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TelegramMessage::class, 'contact_id');
    }
}
