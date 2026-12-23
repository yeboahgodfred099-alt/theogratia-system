<?php

namespace App\Modules\LeadAutomation\Shared\AI;

readonly class ResolvedAgentConfig
{
    /**
     * @param  array<string, mixed>  $effective
     * @param  array<string, 'inherited'|'overridden'>  $sources
     */
    public function __construct(
        public int $agentId,
        public string $channel,
        public string $name,
        public bool $isEnabled,
        public array $effective,
        public array $sources,
    ) {}
}
