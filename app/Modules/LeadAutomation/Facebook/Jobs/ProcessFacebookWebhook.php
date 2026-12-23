<?php

namespace App\Modules\LeadAutomation\Facebook\Jobs;

use App\Modules\LeadAutomation\Facebook\Events\FacebookMessageEvent;
use App\Modules\LeadAutomation\Facebook\Models\FacebookDeliveryLog;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Facebook\Models\FacebookWebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessFacebookWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $webhookEventId,
    ) {
        $this->onQueue('facebook');
    }

    public function handle(): void
    {
        $event = FacebookWebhookEvent::query()->find($this->webhookEventId);
        if (! $event) {
            return;
        }

        try {
            foreach ($event->payload['entry'] ?? [] as $entry) {
                $pageId = (string) ($entry['id'] ?? '');

                foreach ($entry['messaging'] ?? [] as $messagingEvent) {
                    if (isset($messagingEvent['message']) && empty($messagingEvent['message']['is_echo'])) {
                        ProcessFacebookMessage::dispatch(
                            messagingEvent: $messagingEvent,
                            pageId: $pageId !== '' ? $pageId : null,
                        )->onQueue('facebook');
                    }

                    if (isset($messagingEvent['delivery']['mids'])) {
                        foreach ($messagingEvent['delivery']['mids'] as $mid) {
                            $this->markDelivery((string) $mid, 'delivered', $messagingEvent['delivery']);
                        }
                    }

                    if (isset($messagingEvent['read'])) {
                        // Read watermark acknowledged
                        FacebookDeliveryLog::query()->create([
                            'status' => 'read_watermark',
                            'provider_response' => $messagingEvent['read'],
                            'occurred_at' => now(),
                        ]);
                    }
                }
            }

            $event->update([
                'processing_status' => 'completed',
                'processed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $event->update([
                'processing_status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $rawDelivery
     */
    private function markDelivery(string $mid, string $status, array $rawDelivery): void
    {
        $message = FacebookMessage::query()->where('external_message_id', $mid)->first();

        FacebookDeliveryLog::query()->create([
            'message_id' => $message?->id,
            'external_message_id' => $mid,
            'status' => $status,
            'provider_response' => $rawDelivery,
            'occurred_at' => now(),
        ]);

        if ($message) {
            $message->update(['delivery_status' => $status]);
            broadcast(new FacebookMessageEvent('delivery_updated', $message->conversation_id, $message->id, $message->direction, $status));
        }
    }
}
