<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class TelegramDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'telegram';
    }

    public function displayName(): string
    {
        return 'Telegram Bot API';
    }

    public function description(): string
    {
        return 'Independent Telegram bot webhook pipeline and bot reply delivery.';
    }

    public function category(): string
    {
        return 'channel';
    }

    public function webhookPath(): ?string
    {
        return null;
    }

    public function schema(): array
    {
        return [
            ['key' => 'bot_token', 'label' => 'Bot Access Token', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => '123456:ABC-DEF... (from @BotFather)'],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $botToken = $secrets['bot_token'] ?? '';
        if ($botToken === '') {
            return new ConnectionTestResult(false, 'Telegram Bot Access Token is required.');
        }

        $response = Http::timeout(12)
            ->get("https://api.telegram.org/bot{$botToken}/getMe");

        if (! $response->successful() || ! $response->json('ok')) {
            return new ConnectionTestResult(false, 'Telegram Bot API rejected the token (HTTP '.$response->status().').');
        }

        $username = $response->json('result.username', 'bot');
        $settings = $integration->settings ?? [];
        $settings['bot_username'] = '@'.$username;
        $integration->update(['settings' => $settings]);

        return new ConnectionTestResult(
            true,
            "Telegram Bot @{$username} verified.",
            ['bot_username' => '@'.$username, 'bot_id' => $response->json('result.id')]
        );
    }
}
