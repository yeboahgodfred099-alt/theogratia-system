<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationOAuthState extends Model
{
    public $timestamps = false;

    protected $table = 'integration_oauth_states';

    protected $fillable = [
        'integration_id',
        'user_id',
        'state',
        'code_verifier',
        'redirect_uri',
        'expires_at',
        'used_at',
        'created_at',
    ];

    protected $hidden = [
        'code_verifier',
    ];

    protected function casts(): array
    {
        return [
            'code_verifier' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
