<?php

namespace App\Modules\LeadAutomation\WhatsApp\Services;

use App\Modules\LeadAutomation\WhatsApp\Events\WhatsAppMessageEvent;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppDeliveryLog;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class WhatsAppOutgoingService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    public function send(WhatsAppMessage $message): void
    {
        $creds = $this->integrations->getActiveCredentials('whatsapp');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('WhatsApp integration is disabled.');
        }

        $token = $secrets['access_token'] ?? '';
        $phoneNumberId = (string) ($integration->settings['phone_number_id'] ?? '');
        if ($token === '' || $phoneNumberId === '') {
            throw new \RuntimeException('WhatsApp credentials are incomplete.');
        }

        $recipientWaId = $message->contact->wa_id;

        $response = Http::withToken($token)
            ->timeout(15)
            ->post("https://graph.facebook.com/v21.0/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipientWaId,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => (string) $message->message_content,
                ],
            ]);

        if (! $response->successful()) {
            $err = $this->vault->sanitizeErrorMessage(
                (string) ($response->json('error.message') ?? 'HTTP '.$response->status()),
                $secrets
            );

            $message->update([
                'delivery_status' => 'failed',
                'processing_status' => 'failed',
                'error_message' => $err,
            ]);

            WhatsAppDeliveryLog::query()->create([
                'message_id' => $message->id,
                'status' => 'failed',
                'provider_response' => ['status' => $response->status()],
                'error_message' => $err,
                'occurred_at' => now(),
            ]);

            broadcast(new WhatsAppMessageEvent('delivery_failed', $message->conversation_id, $message->id, 'outbound', 'failed'));

            throw new \RuntimeException("WhatsApp send failed: {$err}");
        }

        $wamid = (string) ($response->json('messages.0.id') ?? '');

        $message->update([
            'external_message_id' => $wamid !== '' ? $wamid : $message->external_message_id,
            'delivery_status' => 'sent',
            'processing_status' => 'completed',
            'sent_at' => now(),
            'error_message' => null,
        ]);

        WhatsAppDeliveryLog::query()->create([
            'message_id' => $message->id,
            'external_message_id' => $wamid !== '' ? $wamid : null,
            'status' => 'sent',
            'provider_response' => $response->json(),
            'occurred_at' => now(),
        ]);

        broadcast(new WhatsAppMessageEvent('message_sent', $message->conversation_id, $message->id, 'outbound', 'sent'));
    }
}
