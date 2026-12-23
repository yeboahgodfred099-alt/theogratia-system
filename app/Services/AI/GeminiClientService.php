<?php

namespace App\Services\AI;

use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class GeminiClientService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    /**
     * Execute a chat completion against Google Gemini using backend-encrypted credentials.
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
        $creds = $this->integrations->getActiveCredentials('gemini');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('Google Gemini integration is disabled.');
        }

        $settings = $integration->settings ?? [];
        $host = rtrim(trim((string) ($settings['host'] ?? 'https://generativelanguage.googleapis.com')), '/');
        $apiKey = $secrets['api_key'] ?? '';

        if ($apiKey === '') {
            throw new \RuntimeException('Google Gemini API Key is not configured in Settings → Integrations.');
        }

        $headers = [
            'x-goog-api-key' => $apiKey,
        ];

        $domainMode = (string) ($settings['allowed_http_domains_mode'] ?? 'all');
        $specificDomains = trim((string) ($settings['allowed_http_domains'] ?? ''));
        if ($domainMode === 'specific' && $specificDomains !== '') {
            $firstDomain = trim(explode(',', $specificDomains)[0]);
            if ($firstDomain !== '') {
                $headers['Referer'] = $firstDomain;
            }
        }

        $systemParts = [];
        $contents = [];

        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') {
                $systemParts[] = ['text' => $msg['content']];
                continue;
            }

            $contents[] = [
                'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg['content']]],
            ];
        }

        $generationConfig = [
            'maxOutputTokens' => $maxTokens,
        ];
        if ($temperature !== null) {
            $generationConfig['temperature'] = $temperature;
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => $generationConfig,
        ];

        if ($systemParts !== []) {
            $payload['systemInstruction'] = ['parts' => $systemParts];
        }

        $cleanModel = str_starts_with($model, 'models/') ? substr($model, 7) : $model;

        $response = Http::withHeaders($headers)
            ->timeout(30)
            ->post("{$host}/v1beta/models/{$cleanModel}:generateContent", $payload);

        if (! $response->successful()) {
            $rawError = $response->json('error.message') ?? ('HTTP '.$response->status());
            throw new \RuntimeException(
                'Gemini completion failed: '.$this->vault->sanitizeErrorMessage((string) $rawError, $secrets)
            );
        }

        $content = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
        if ($content === '') {
            throw new \RuntimeException('Google Gemini returned an empty candidate response.');
        }

        $promptTokens = (int) ($response->json('usageMetadata.promptTokenCount') ?? 0);
        $completionTokens = (int) ($response->json('usageMetadata.candidatesTokenCount') ?? 0);
        $totalTokens = (int) ($response->json('usageMetadata.totalTokenCount') ?? ($promptTokens + $completionTokens));

        return [
            'content' => trim($content),
            'model' => $cleanModel,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ];
    }
}
