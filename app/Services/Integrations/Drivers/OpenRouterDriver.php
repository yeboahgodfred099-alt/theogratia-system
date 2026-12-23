<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class OpenRouterDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'openrouter';
    }

    public function displayName(): string
    {
        return 'OpenRouter API';
    }

    public function description(): string
    {
        return 'Access OpenAI, Anthropic, Google, Meta, and other models through a single OpenRouter API key.';
    }

    public function category(): string
    {
        return 'ai';
    }

    public function schema(): array
    {
        return [
            ['key' => 'api_key', 'label' => 'OpenRouter API Key', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'sk-or-v1-...'],
            ['key' => 'site_url', 'label' => 'Site URL / HTTP-Referer (Optional)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'https://your-domain.com'],
            ['key' => 'app_name', 'label' => 'App Name / X-Title (Optional)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'Theogratia Automation'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $apiKey = $secrets['api_key'] ?? '';
        if ($apiKey === '') {
            return new ConnectionTestResult(false, 'OpenRouter API Key is required before testing.');
        }

        $headers = [];
        if (! empty($integration->settings['site_url'])) {
            $headers['HTTP-Referer'] = (string) $integration->settings['site_url'];
        }
        if (! empty($integration->settings['app_name'])) {
            $headers['X-Title'] = (string) $integration->settings['app_name'];
        }

        $response = Http::withToken($apiKey)
            ->withHeaders($headers)
            ->timeout(12)
            ->get('https://openrouter.ai/api/v1/auth/key');

        if (! $response->successful()) {
            return new ConnectionTestResult(
                false,
                'OpenRouter rejected credentials (HTTP '.$response->status().').'
            );
        }

        $label = $response->json('data.label');

        return new ConnectionTestResult(
            true,
            $label ? "OpenRouter API verified ({$label})." : 'OpenRouter API key verified.',
            ['label' => $label]
        );
    }
}
