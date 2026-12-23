<?php

namespace App\Modules\LeadAutomation\Facebook\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FacebookContact extends Model
{
    protected $table = 'facebook_contacts';

    protected $fillable = [
        'psid',
        'page_id',
        'full_name',
        'profile_pic_url',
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
        return $this->hasMany(FacebookConversation::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FacebookMessage::class, 'contact_id');
    }
}
