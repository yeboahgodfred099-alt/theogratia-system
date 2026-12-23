<?php

namespace App\Modules\LeadAutomation\Email\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailContact extends Model
{
    protected $table = 'email_contacts';

    protected $fillable = [
        'email_address',
        'display_name',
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
        return $this->hasMany(EmailConversation::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'contact_id');
    }
}
