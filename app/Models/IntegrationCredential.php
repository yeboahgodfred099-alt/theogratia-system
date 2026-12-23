<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationCredential extends Model
{
    protected $fillable = [
        'integration_id',
        'encrypted_payload',
        'secret_fingerprints',
        'token_expires_at',
        'rotated_at',
        'updated_by',
    ];

    protected $hidden = [
        'encrypted_payload',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_payload' => 'encrypted:array',
            'secret_fingerprints' => 'array',
            'token_expires_at' => 'datetime',
            'rotated_at' => 'datetime',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }
}
