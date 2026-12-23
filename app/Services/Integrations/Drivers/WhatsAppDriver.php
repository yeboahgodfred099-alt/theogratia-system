<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class WhatsAppDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'whatsapp';
    }

    public function displayName(): string
    {
        return 'WhatsApp Business API';
    }

    public function description(): string
    {
        return 'Dedicated Meta WhatsApp Cloud API integration for inbound webhooks and AI customer replies.';
    }

    public function category(): string
    {
        return 'channel';
    }

    public function webhookPath(): ?string
    {
        return '/webhooks/whatsapp';
    }

    public function schema(): array
    {
        return [
            ['key' => 'meta_app_id', 'label' => 'Meta App ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => '123456789012345'],
            ['key' => 'meta_app_secret', 'label' => 'Meta App Secret', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'App secret for X-Hub-Signature-256'],
            ['key' => 'waba_id', 'label' => 'WhatsApp Business Account ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'WABA ID'],
            ['key' => 'phone_number_id', 'label' => 'Phone Number ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'Cloud API Phone Number ID'],
            ['key' => 'access_token', 'label' => 'System User Access Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'EAA...'],
            ['key' => 'webhook_verify_token', 'label' => 'Webhook Verify Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'Verify token registered in Meta App'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $token = $secrets['access_token'] ?? '';
        $phoneNumberId = (string) ($integration->settings['phone_number_id'] ?? '');

        if ($token === '' || $phoneNumberId === '') {
            return new ConnectionTestResult(false, 'Phone Number ID and Access Token are required.');
        }

        $response = Http::withToken($token)
            ->timeout(12)
            ->get("https://graph.facebook.com/v21.0/{$phoneNumberId}", [
                'fields' => 'id,display_phone_number,verified_name',
            ]);

        if (! $response->successful()) {
            return new ConnectionTestResult(false, 'WhatsApp Graph API check failed (HTTP '.$response->status().').');
        }

        $displayPhone = $response->json('display_phone_number', $phoneNumberId);
        $verifiedName = $response->json('verified_name', 'WhatsApp Business');

        return new ConnectionTestResult(
            true,
            "Connected to {$verifiedName} ({$displayPhone}).",
            ['display_phone_number' => $displayPhone, 'verified_name' => $verifiedName]
        );
    }
}
