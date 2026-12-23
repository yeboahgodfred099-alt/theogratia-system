<?php

namespace App\Modules\LeadAutomation\Instagram\Services;

use App\Modules\LeadAutomation\Instagram\Events\InstagramMessageEvent;
use App\Modules\LeadAutomation\Instagram\Models\InstagramDeliveryLog;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class InstagramOutgoingService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    public function send(InstagramMessage $message): void
    {
        $creds = $this->integrations->getActiveCredentials('instagram');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('Instagram integration is disabled.');
        }

        $token = $secrets['access_token'] ?? '';
        $igAccountId = (string) ($integration->settings['instagram_account_id'] ?? 'me');
        if ($token === '') {
            throw new \RuntimeException('Instagram Access Token is not configured.');
        }

        $recipientId = $message->contact->ig_scoped_id;

        $response = Http::withToken($token)
            ->timeout(15)
            ->post("https://graph.facebook.com/v21.0/{$igAccountId}/messages", [
                'recipient' => ['id' => $recipientId],
                'message' => ['text' => (string) $message->message_content],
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

            InstagramDeliveryLog::query()->create([
                'message_id' => $message->id,
                'status' => 'failed',
                'provider_response' => ['status' => $response->status()],
                'error_message' => $err,
                'occurred_at' => now(),
            ]);

            broadcast(new InstagramMessageEvent('delivery_failed', $message->conversation_id, $message->id, 'outbound', 'failed'));

            throw new \RuntimeException("Instagram send failed: {$err}");
        }

        $mid = (string) ($response->json('message_id') ?? '');

        $message->update([
            'external_message_id' => $mid !== '' ? $mid : $message->external_message_id,
            'delivery_status' => 'sent',
            'processing_status' => 'completed',
            'sent_at' => now(),
            'error_message' => null,
        ]);

        InstagramDeliveryLog::query()->create([
            'message_id' => $message->id,
            'external_message_id' => $mid !== '' ? $mid : null,
            'status' => 'sent',
            'provider_response' => $response->json(),
            'occurred_at' => now(),
        ]);

        broadcast(new InstagramMessageEvent('message_sent', $message->conversation_id, $message->id, 'outbound', 'sent'));
    }
}
