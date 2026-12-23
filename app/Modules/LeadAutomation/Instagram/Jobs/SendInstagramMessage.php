<?php

namespace App\Modules\LeadAutomation\Instagram\Jobs;

use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Instagram\Services\InstagramOutgoingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendInstagramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 45, 120];

    public function __construct(
        public readonly int $outboundMessageId,
    ) {
        $this->onQueue('instagram');
    }

    public function handle(InstagramOutgoingService $outgoing): void
    {
        $message = InstagramMessage::query()->with('contact')->find($this->outboundMessageId);
        if (! $message || $message->direction !== 'outbound') {
            return;
        }

        if (in_array($message->delivery_status, ['sent', 'delivered', 'read'], true)) {
            return;
        }

        $outgoing->send($message);
    }
}
