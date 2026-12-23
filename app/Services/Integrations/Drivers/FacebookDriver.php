<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class FacebookDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'facebook';
    }

    public function displayName(): string
    {
        return 'Facebook Messenger Platform';
    }

    public function description(): string
    {
        return 'Independent Facebook Page Messenger webhook pipeline and automated Messenger replies.';
    }

    public function category(): string
    {
        return 'channel';
    }

    public function webhookPath(): ?string
    {
        return '/webhooks/facebook';
    }

    public function schema(): array
    {
        return [
            ['key' => 'app_id', 'label' => 'Meta App ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'Meta App ID'],
            ['key' => 'app_secret', 'label' => 'Meta App Secret', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'App secret for signature validation'],
            ['key' => 'page_id', 'label' => 'Facebook Page ID', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'Page ID'],
            ['key' => 'page_access_token', 'label' => 'Page Access Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'EAA...'],
            ['key' => 'webhook_verify_token', 'label' => 'Webhook Verify Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'Verify token'],
            ['key' => 'required_permissions', 'label' => 'Scopes / Permissions', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'pages_messaging,pages_manage_metadata'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $token = $secrets['page_access_token'] ?? '';
        $pageId = (string) ($integration->settings['page_id'] ?? '');

        if ($token === '' || $pageId === '') {
            return new ConnectionTestResult(false, 'Facebook Page ID and Page Access Token are required.');
        }

        $response = Http::withToken($token)
            ->timeout(12)
            ->get("https://graph.facebook.com/v21.0/{$pageId}", [
                'fields' => 'id,name',
            ]);

        if (! $response->successful()) {
            return new ConnectionTestResult(false, 'Facebook Graph API check failed (HTTP '.$response->status().').');
        }

        $pageName = $response->json('name', $pageId);

        return new ConnectionTestResult(
            true,
            "Connected to Facebook Page {$pageName}.",
            ['page_name' => $pageName, 'page_id' => $response->json('id', $pageId)]
        );
    }
}
