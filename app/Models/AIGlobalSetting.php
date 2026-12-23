<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIGlobalSetting extends Model
{
    protected $table = 'ai_global_settings';

    protected $fillable = [
        'default_provider',
        'default_model',
        'default_system_instructions',
        'default_personality',
        'default_tone',
        'default_response_behaviour',
        'default_temperature',
        'default_max_tokens',
        'default_language',
        'default_response_length',
        'default_safety_instructions',
        'default_fallback_behaviour',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'default_temperature' => 'float',
            'default_max_tokens' => 'integer',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
