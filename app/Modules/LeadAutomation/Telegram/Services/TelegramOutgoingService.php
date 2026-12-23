<?php

namespace App\Modules\LeadAutomation\Telegram\Services;

use App\Modules\LeadAutomation\Telegram\Events\TelegramMessageEvent;
use App\Modules\LeadAutomation\Telegram\Models\TelegramDeliveryLog;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class TelegramOutgoingService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    public function send(TelegramMessage $message): void
    {
        $creds = $this->integrations->getActiveCredentials('telegram');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('Telegram integration is disabled.');
        }

        $botToken = $secrets['bot_token'] ?? '';
        if ($botToken === '') {
            throw new \RuntimeException('Telegram Bot Token is not configured.');
        }

        $chatId = $message->contact->chat_id;

        $response = Http::timeout(15)
            ->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'text' => (string) $message->message_content,
            ]);

        if (! $response->successful() || ! $response->json('ok')) {
            $err = $this->vault->sanitizeErrorMessage(
                (string) ($response->json('description') ?? 'HTTP '.$response->status()),
                $secrets
            );

            $message->update([
                'delivery_status' => 'failed',
                'processing_status' => 'failed',
                'error_message' => $err,
            ]);

            TelegramDeliveryLog::query()->create([
                'message_id' => $message->id,
                'status' => 'failed',
                'provider_response' => ['status' => $response->status()],
                'error_message' => $err,
                'occurred_at' => now(),
            ]);

            broadcast(new TelegramMessageEvent('delivery_failed', $message->conversation_id, $message->id, 'outbound', 'failed'));

            throw new \RuntimeException("Telegram send failed: {$err}");
        }

        $tgMsgId = (string) ($response->json('result.message_id') ?? '');

        $message->update([
            'external_message_id' => $tgMsgId !== '' ? $tgMsgId : $message->external_message_id,
            'delivery_status' => 'sent',
            'processing_status' => 'completed',
            'sent_at' => now(),
            'error_message' => null,
        ]);

        TelegramDeliveryLog::query()->create([
            'message_id' => $message->id,
            'external_message_id' => $tgMsgId !== '' ? $tgMsgId : null,
            'status' => 'sent',
            'provider_response' => $response->json(),
            'occurred_at' => now(),
        ]);

        broadcast(new TelegramMessageEvent('message_sent', $message->conversation_id, $message->id, 'outbound', 'sent'));
    }
}
