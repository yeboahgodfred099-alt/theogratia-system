<?php

namespace App\Services\AI;

use App\Models\AIRequestLog;
use App\Modules\LeadAutomation\Shared\AI\AgentPromptBuilder;
use App\Modules\LeadAutomation\Shared\AI\AgentResolver;
use App\Services\Encryption\SecretVaultService;
use App\Services\Knowledge\KnowledgeRetrievalService;

class AIResponseRunner
{
    public function __construct(
        private readonly AgentResolver $resolver,
        private readonly AgentPromptBuilder $promptBuilder,
        private readonly OpenAIClientService $openAI,
        private readonly GeminiClientService $gemini,
        private readonly OpenRouterClientService $openRouter,
        private readonly KnowledgeRetrievalService $knowledgeRetrieval,
        private readonly SecretVaultService $vault,
    ) {}

    /**
     * Execute an AI turn strictly for a single channel using channel-only conversation history.
     *
     * @param  array<int, array{role: 'user'|'assistant', content: string}>  $channelHistory
     */
    public function runForChannel(
        string $channel,
        string $incomingMessage,
        array $channelHistory = [],
        bool $isTest = false,
        bool $allowFallback = true,
    ): AIExecutionResult {
        $agent = $this->resolver->getAgentForChannel($channel);
        $resolved = $this->resolver->resolve($agent);
        $knowledgeContext = $this->knowledgeRetrieval->retrieveContext($agent->knowledge_collection, $incomingMessage);
        $messages = $this->promptBuilder->buildMessages($resolved, $channelHistory, $incomingMessage, $knowledgeContext);
        $provider = (string) ($resolved->effective['provider'] ?? 'openai');
        $defaultModel = match ($provider) {
            'gemini' => 'gemini-2.5-flash',
            'openrouter' => 'openai/gpt-4o-mini',
            default => 'gpt-4o-mini',
        };
        $model = (string) ($resolved->effective['model'] ?? $defaultModel);

        if (! $resolved->isEnabled) {
            $fallback = (string) ($resolved->effective['fallback_behaviour'] ?? '');

            return new AIExecutionResult(
                success: false,
                reply: $allowFallback ? $fallback : '',
                model: $model,
                usedFallback: $allowFallback && $fallback !== '',
                promptTokens: 0,
                completionTokens: 0,
                totalTokens: 0,
                latencyMs: 0,
                resolvedConfig: $resolved,
                promptMessages: $messages,
                errorMessage: "{$agent->name} is currently disabled.",
            );
        }

        $start = microtime(true);

        try {
            $client = match ($provider) {
                'gemini' => $this->gemini,
                'openrouter' => $this->openRouter,
                default => $this->openAI,
            };
            $result = $client->chatCompletion(
                messages: $messages,
                model: $model,
                temperature: $resolved->effective['temperature'] !== null ? (float) $resolved->effective['temperature'] : null,
                maxTokens: (int) ($resolved->effective['max_tokens'] ?? 600),
            );

            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            AIRequestLog::query()->create([
                'ai_agent_id' => $agent->id,
                'channel' => $channel,
                'model' => $result['model'],
                'prompt_tokens' => $result['prompt_tokens'],
                'completion_tokens' => $result['completion_tokens'],
                'total_tokens' => $result['total_tokens'],
                'latency_ms' => $latencyMs,
                'status' => 'success',
                'is_test' => $isTest,
                'created_at' => now(),
            ]);

            return new AIExecutionResult(
                success: true,
                reply: $result['content'],
                model: $result['model'],
                usedFallback: false,
                promptTokens: $result['prompt_tokens'],
                completionTokens: $result['completion_tokens'],
                totalTokens: $result['total_tokens'],
                latencyMs: $latencyMs,
                resolvedConfig: $resolved,
                promptMessages: $messages,
            );
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            $safeError = $this->vault->sanitizeErrorMessage($e->getMessage());
            $fallback = (string) ($resolved->effective['fallback_behaviour'] ?? '');
            $useFallback = $allowFallback && $fallback !== '';

            AIRequestLog::query()->create([
                'ai_agent_id' => $agent->id,
                'channel' => $channel,
                'model' => $model,
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'latency_ms' => $latencyMs,
                'status' => $useFallback ? 'fallback' : 'failed',
                'is_test' => $isTest,
                'error_message' => $safeError,
                'created_at' => now(),
            ]);

            return new AIExecutionResult(
                success: false,
                reply: $useFallback ? $fallback : '',
                model: $model,
                usedFallback: $useFallback,
                promptTokens: 0,
                completionTokens: 0,
                totalTokens: 0,
                latencyMs: $latencyMs,
                resolvedConfig: $resolved,
                promptMessages: $messages,
                errorMessage: $safeError,
            );
        }
    }
}
