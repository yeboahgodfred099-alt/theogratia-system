<?php

namespace App\Modules\LeadAutomation\Instagram\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstagramContact extends Model
{
    protected $table = 'instagram_contacts';

    protected $fillable = [
        'ig_scoped_id',
        'ig_username',
        'full_name',
        'instagram_account_id',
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
        return $this->hasMany(InstagramConversation::class, 'contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(InstagramMessage::class, 'contact_id');
    }
}
