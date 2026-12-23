<?php

namespace App\Modules\LeadAutomation\Instagram\Jobs;

use App\Modules\LeadAutomation\Instagram\Models\InstagramWebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessInstagramWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $webhookEventId,
    ) {
        $this->onQueue('instagram');
    }

    public function handle(): void
    {
        $event = InstagramWebhookEvent::query()->find($this->webhookEventId);
        if (! $event) {
            return;
        }

        try {
            foreach ($event->payload['entry'] ?? [] as $entry) {
                $igAccountId = (string) ($entry['id'] ?? '');

                foreach ($entry['messaging'] ?? [] as $messagingEvent) {
                    if (isset($messagingEvent['message']) && empty($messagingEvent['message']['is_echo'])) {
                        ProcessInstagramMessage::dispatch(
                            messagingEvent: $messagingEvent,
                            instagramAccountId: $igAccountId !== '' ? $igAccountId : null,
                        )->onQueue('instagram');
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
}
