<?php

namespace App\Services\AI;

use App\Modules\LeadAutomation\Shared\AI\ResolvedAgentConfig;

readonly class AIExecutionResult
{
    /**
     * @param  array<int, array{role: 'system'|'user'|'assistant', content: string}>  $promptMessages
     */
    public function __construct(
        public bool $success,
        public string $reply,
        public string $model,
        public bool $usedFallback,
        public int $promptTokens,
        public int $completionTokens,
        public int $totalTokens,
        public int $latencyMs,
        public ResolvedAgentConfig $resolvedConfig,
        public array $promptMessages,
        public ?string $errorMessage = null,
    ) {}
}
