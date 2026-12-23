<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AIAgent extends Model
{
    protected $table = 'ai_agents';

    public const CHANNELS = [
        'whatsapp',
        'telegram',
        'facebook',
        'instagram',
        'email',
    ];

    /**
     * Mapping of agent override attribute => global default attribute.
     *
     * @var array<string, string>
     */
    public const INHERITABLE_FIELDS = [
        'provider' => 'default_provider',
        'model' => 'default_model',
        'system_prompt' => 'default_system_instructions',
        'personality' => 'default_personality',
        'tone' => 'default_tone',
        'response_behaviour' => 'default_response_behaviour',
        'language' => 'default_language',
        'response_length' => 'default_response_length',
        'temperature' => 'default_temperature',
        'max_tokens' => 'default_max_tokens',
        'safety_instructions' => 'default_safety_instructions',
        'fallback_behaviour' => 'default_fallback_behaviour',
    ];

    protected $fillable = [
        'channel',
        'name',
        'description',
        'is_enabled',
        'provider',
        'system_prompt',
        'personality',
        'tone',
        'instructions',
        'additional_instructions',
        'model',
        'knowledge_collection',
        'response_behaviour',
        'language',
        'response_length',
        'temperature',
        'max_tokens',
        'safety_instructions',
        'fallback_behaviour',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'temperature' => 'float',
            'max_tokens' => 'integer',
        ];
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(AIRequestLog::class, 'ai_agent_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
