<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Integration extends Model
{
    public const STATUS_NOT_CONNECTED = 'not_connected';

    public const STATUS_CONFIGURATION_REQUIRED = 'configuration_required';

    public const STATUS_PENDING_AUTHORIZATION = 'pending_authorization';

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_CONNECTION_FAILED = 'connection_failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'provider',
        'display_name',
        'description',
        'category',
        'status',
        'settings',
        'webhook_path',
        'last_connected_at',
        'last_tested_at',
        'last_error',
        'is_enabled',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'last_connected_at' => 'datetime',
            'last_tested_at' => 'datetime',
            'is_enabled' => 'boolean',
        ];
    }

    public function credential(): HasOne
    {
        return $this->hasOne(IntegrationCredential::class);
    }

    public function oauthStates(): HasMany
    {
        return $this->hasMany(IntegrationOAuthState::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
