<?php

namespace App\Modules\LeadAutomation\Facebook\Services;

use App\Modules\LeadAutomation\Facebook\Events\FacebookMessageEvent;
use App\Modules\LeadAutomation\Facebook\Models\FacebookDeliveryLog;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class FacebookOutgoingService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    public function send(FacebookMessage $message): void
    {
        $creds = $this->integrations->getActiveCredentials('facebook');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('Facebook Messenger integration is disabled.');
        }

        $token = $secrets['page_access_token'] ?? '';
        $pageId = (string) ($integration->settings['page_id'] ?? 'me');
        if ($token === '') {
            throw new \RuntimeException('Facebook Page Access Token is not configured.');
        }

        $psid = $message->contact->psid;

        $response = Http::withToken($token)
            ->timeout(15)
            ->post("https://graph.facebook.com/v21.0/{$pageId}/messages", [
                'messaging_type' => 'RESPONSE',
                'recipient' => ['id' => $psid],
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

            FacebookDeliveryLog::query()->create([
                'message_id' => $message->id,
                'status' => 'failed',
                'provider_response' => ['status' => $response->status()],
                'error_message' => $err,
                'occurred_at' => now(),
            ]);

            broadcast(new FacebookMessageEvent('delivery_failed', $message->conversation_id, $message->id, 'outbound', 'failed'));

            throw new \RuntimeException("Facebook Messenger send failed: {$err}");
        }

        $mid = (string) ($response->json('message_id') ?? '');

        $message->update([
            'external_message_id' => $mid !== '' ? $mid : $message->external_message_id,
            'delivery_status' => 'sent',
            'processing_status' => 'completed',
            'sent_at' => now(),
            'error_message' => null,
        ]);

        FacebookDeliveryLog::query()->create([
            'message_id' => $message->id,
            'external_message_id' => $mid !== '' ? $mid : null,
            'status' => 'sent',
            'provider_response' => $response->json(),
            'occurred_at' => now(),
        ]);

        broadcast(new FacebookMessageEvent('message_sent', $message->conversation_id, $message->id, 'outbound', 'sent'));
    }
}
