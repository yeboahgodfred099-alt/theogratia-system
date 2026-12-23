<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class GeminiDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'gemini';
    }

    public function displayName(): string
    {
        return 'Google Gemini API';
    }

    public function description(): string
    {
        return 'Connect Google Gemini models with configurable host, API key, and HTTP request domain rules.';
    }

    public function category(): string
    {
        return 'ai';
    }

    public function schema(): array
    {
        return [
            ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'https://generativelanguage.googleapis.com'],
            ['key' => 'api_key', 'label' => 'API Key', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'AIza...'],
            [
                'key' => 'allowed_http_domains_mode',
                'label' => 'Allowed HTTP Request Domains',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'all', 'label' => 'All'],
                    ['value' => 'specific', 'label' => 'Specific Domain'],
                    ['value' => 'none', 'label' => 'None'],
                ],
            ],
            ['key' => 'allowed_http_domains', 'label' => 'Specific Domain(s) (when Specific Domain is selected)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'https://yourdomain.com'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $settings = $integration->settings ?? [];
        $host = rtrim(trim((string) ($settings['host'] ?? '')), '/');
        $apiKey = $secrets['api_key'] ?? '';
        $domainMode = (string) ($settings['allowed_http_domains_mode'] ?? 'all');
        $specificDomains = trim((string) ($settings['allowed_http_domains'] ?? ''));

        if ($host === '' || $apiKey === '') {
            return new ConnectionTestResult(false, 'Host and API Key are required before testing.');
        }

        if (! preg_match('/^https?:\/\//i', $host)) {
            return new ConnectionTestResult(false, 'Host must start with https:// or http://.');
        }

        if ($domainMode === 'specific' && $specificDomains === '') {
            return new ConnectionTestResult(false, 'Please specify at least one domain when "Specific Domain" is selected.');
        }

        $headers = [
            'x-goog-api-key' => $apiKey,
        ];

        if ($domainMode === 'specific' && $specificDomains !== '') {
            $firstDomain = trim(explode(',', $specificDomains)[0]);
            if ($firstDomain !== '') {
                $headers['Referer'] = $firstDomain;
            }
        }

        $response = Http::withHeaders($headers)
            ->timeout(12)
            ->get("{$host}/v1beta/models");

        if (! $response->successful()) {
            return new ConnectionTestResult(
                false,
                'Gemini API rejected credentials (HTTP '.$response->status().').'
            );
        }

        $modelsCount = count($response->json('models', []));

        return new ConnectionTestResult(
            true,
            "Gemini API verified ({$modelsCount} accessible models).",
            ['models_count' => $modelsCount]
        );
    }
}
