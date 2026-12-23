<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class OpenAIDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'openai';
    }

    public function displayName(): string
    {
        return 'OpenAI API';
    }

    public function description(): string
    {
        return 'Powers global AI defaults and channel-specific AI agents for response generation and testing.';
    }

    public function category(): string
    {
        return 'ai';
    }

    public function schema(): array
    {
        return [
            ['key' => 'api_key', 'label' => 'OpenAI API Key', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'sk-...'],
            ['key' => 'organization_id', 'label' => 'Organization ID (Optional)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'org-...'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $apiKey = $secrets['api_key'] ?? '';
        if ($apiKey === '') {
            return new ConnectionTestResult(false, 'OpenAI API Key is required before testing.');
        }

        $headers = [];
        if (! empty($integration->settings['organization_id'])) {
            $headers['OpenAI-Organization'] = (string) $integration->settings['organization_id'];
        }

        $response = Http::withToken($apiKey)
            ->withHeaders($headers)
            ->timeout(12)
            ->get('https://api.openai.com/v1/models');

        if (! $response->successful()) {
            return new ConnectionTestResult(
                false,
                'OpenAI rejected credentials (HTTP '.$response->status().').'
            );
        }

        $modelsCount = count($response->json('data', []));

        return new ConnectionTestResult(
            true,
            "OpenAI API verified ({$modelsCount} accessible models).",
            ['models_count' => $modelsCount]
        );
    }
}
