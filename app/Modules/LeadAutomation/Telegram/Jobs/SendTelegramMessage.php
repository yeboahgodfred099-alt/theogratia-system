<?php

namespace App\Modules\LeadAutomation\Telegram\Jobs;

use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use App\Modules\LeadAutomation\Telegram\Services\TelegramOutgoingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 45, 120];

    public function __construct(
        public readonly int $outboundMessageId,
    ) {
        $this->onQueue('telegram');
    }

    public function handle(TelegramOutgoingService $outgoing): void
    {
        $message = TelegramMessage::query()->with('contact')->find($this->outboundMessageId);
        if (! $message || $message->direction !== 'outbound') {
            return;
        }

        if (in_array($message->delivery_status, ['sent', 'delivered', 'read'], true)) {
            return;
        }

        $outgoing->send($message);
    }
}
