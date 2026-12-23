<?php

namespace App\Modules\LeadAutomation\Telegram\Jobs;

use App\Modules\LeadAutomation\Telegram\Models\TelegramWebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessTelegramWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $webhookEventId,
    ) {
        $this->onQueue('telegram');
    }

    public function handle(): void
    {
        $event = TelegramWebhookEvent::query()->find($this->webhookEventId);
        if (! $event) {
            return;
        }

        try {
            $message = $event->payload['message'] ?? $event->payload['edited_message'] ?? null;

            if (is_array($message)) {
                ProcessTelegramMessage::dispatch($message)->onQueue('telegram');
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
