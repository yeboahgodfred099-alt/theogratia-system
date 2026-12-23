<?php

namespace App\Modules\LeadAutomation\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppContact extends Model
{
    protected $table = 'whatsapp_contacts';

    protected $fillable = [
        'wa_id',
        'phone_number',
        'profile_name',
        'company',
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
        return $this->hasMany(WhatsAppConversation::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'contact_id');
    }
}
