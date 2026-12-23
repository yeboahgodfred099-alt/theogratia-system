<?php

namespace App\Modules\LeadAutomation\Shared\AI;

use App\Models\AIAgent;
use App\Models\AIGlobalSetting;
use Database\Seeders\AISeeder;

class AgentResolver
{
    public function getGlobalSettings(): AIGlobalSetting
    {
        $global = AIGlobalSetting::query()->first();

        if (! $global) {
            (new AISeeder)->run();
            $global = AIGlobalSetting::query()->firstOrFail();
        }

        return $global;
    }

    public function getAgentForChannel(string $channel): AIAgent
    {
        $agent = AIAgent::query()->where('channel', $channel)->first();

        if (! $agent) {
            (new AISeeder)->run();
            $agent = AIAgent::query()->where('channel', $channel)->firstOrFail();
        }

        return $agent;
    }

    /**
     * Resolve Option C inheritance:
     * channel override takes priority; null values inherit from global defaults.
     */
    public function resolve(AIAgent $agent, ?AIGlobalSetting $global = null): ResolvedAgentConfig
    {
        $global ??= $this->getGlobalSettings();

        $effective = [];
        $sources = [];

        foreach (AIAgent::INHERITABLE_FIELDS as $agentField => $globalField) {
            $override = $agent->getAttribute($agentField);
            $hasOverride = $override !== null && $override !== '';

            $effective[$agentField] = $hasOverride
                ? $override
                : $global->getAttribute($globalField);

            $sources[$agentField] = $hasOverride ? 'overridden' : 'inherited';
        }

        $effective['instructions'] = $agent->instructions;
        $effective['additional_instructions'] = $agent->additional_instructions;
        $sources['instructions'] = ($agent->instructions !== null && $agent->instructions !== '') ? 'overridden' : 'inherited';
        $sources['additional_instructions'] = ($agent->additional_instructions !== null && $agent->additional_instructions !== '') ? 'overridden' : 'inherited';

        return new ResolvedAgentConfig(
            agentId: $agent->id,
            channel: $agent->channel,
            name: $agent->name,
            isEnabled: (bool) $agent->is_enabled,
            effective: $effective,
            sources: $sources,
        );
    }

    /**
     * Restore selected (or all) inheritable fields back to global defaults (null).
     *
     * @param  array<int, string>|null  $fields
     */
    public function restoreGlobalDefaults(AIAgent $agent, ?array $fields = null, ?int $userId = null): AIAgent
    {
        $targetFields = $fields ?? array_keys(AIAgent::INHERITABLE_FIELDS);

        $updates = ['updated_by' => $userId];
        foreach ($targetFields as $field) {
            if (array_key_exists($field, AIAgent::INHERITABLE_FIELDS)) {
                $updates[$field] = null;
            }
        }

        $agent->update($updates);

        return $agent->fresh();
    }
}
