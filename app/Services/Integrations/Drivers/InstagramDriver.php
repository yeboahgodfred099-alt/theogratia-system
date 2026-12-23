<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class InstagramDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'instagram';
    }

    public function displayName(): string
    {
        return 'Instagram Messaging API';
    }

    public function description(): string
    {
        return 'Independent Instagram Direct Message pipeline and automated IG replies.';
    }

    public function category(): string
    {
        return 'channel';
    }

    public function webhookPath(): ?string
    {
        return '/webhooks/instagram';
    }

    public function schema(): array
    {
        return [
            ['key' => 'app_id', 'label' => 'Meta App ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'Meta App ID'],
            ['key' => 'app_secret', 'label' => 'Meta App Secret', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'App secret for signature validation'],
            ['key' => 'instagram_account_id', 'label' => 'Instagram Account ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'IG Professional Account ID'],
            ['key' => 'access_token', 'label' => 'Access Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'IGAA... or EAA...'],
            ['key' => 'webhook_verify_token', 'label' => 'Webhook Verify Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'Verify token'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $token = $secrets['access_token'] ?? '';
        $igId = (string) ($integration->settings['instagram_account_id'] ?? '');

        if ($token === '' || $igId === '') {
            return new ConnectionTestResult(false, 'Instagram Account ID and Access Token are required.');
        }

        $response = Http::withToken($token)
            ->timeout(12)
            ->get("https://graph.facebook.com/v21.0/{$igId}", [
                'fields' => 'id,username',
            ]);

        if (! $response->successful()) {
            return new ConnectionTestResult(false, 'Instagram Graph API check failed (HTTP '.$response->status().').');
        }

        $username = $response->json('username', $igId);

        return new ConnectionTestResult(
            true,
            "Connected to Instagram @{$username}.",
            ['username' => $username, 'instagram_account_id' => $response->json('id', $igId)]
        );
    }
}
