<?php

namespace App\Services\AI;

use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class OpenAIClientService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    /**
     * Execute a chat completion request against OpenAI using backend-encrypted credentials.
     *
     * @param  array<int, array{role: 'system'|'user'|'assistant', content: string}>  $messages
     * @return array{content: string, model: string, prompt_tokens: int, completion_tokens: int, total_tokens: int}
     */
    public function chatCompletion(
        array $messages,
        string $model,
        ?float $temperature = null,
        int $maxTokens = 600,
    ): array {
        $creds = $this->integrations->getActiveCredentials('openai');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('OpenAI integration is disabled.');
        }

        $apiKey = $secrets['api_key'] ?? '';
        if ($apiKey === '') {
            throw new \RuntimeException('OpenAI API Key is not configured in Settings → Integrations.');
        }

        $headers = [];
        if (! empty($integration->settings['organization_id'])) {
            $headers['OpenAI-Organization'] = (string) $integration->settings['organization_id'];
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => $maxTokens,
        ];

        if ($temperature !== null) {
            $payload['temperature'] = $temperature;
        }

        $response = Http::withToken($apiKey)
            ->withHeaders($headers)
            ->timeout(30)
            ->post('https://api.openai.com/v1/chat/completions', $payload);

        if (! $response->successful()) {
            $rawError = $response->json('error.message') ?? ('HTTP '.$response->status());
            throw new \RuntimeException(
                'OpenAI completion failed: '.$this->vault->sanitizeErrorMessage((string) $rawError, $secrets)
            );
        }

        $content = (string) ($response->json('choices.0.message.content') ?? '');
        if ($content === '') {
            throw new \RuntimeException('OpenAI returned an empty completion choice.');
        }

        return [
            'content' => trim($content),
            'model' => (string) ($response->json('model') ?? $model),
            'prompt_tokens' => (int) ($response->json('usage.prompt_tokens') ?? 0),
            'completion_tokens' => (int) ($response->json('usage.completion_tokens') ?? 0),
            'total_tokens' => (int) ($response->json('usage.total_tokens') ?? 0),
        ];
    }
}
