<?php

namespace App\Modules\LeadAutomation\Facebook\Jobs;

use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Facebook\Services\FacebookOutgoingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendFacebookMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 45, 120];

    public function __construct(
        public readonly int $outboundMessageId,
    ) {
        $this->onQueue('facebook');
    }

    public function handle(FacebookOutgoingService $outgoing): void
    {
        $message = FacebookMessage::query()->with('contact')->find($this->outboundMessageId);
        if (! $message || $message->direction !== 'outbound') {
            return;
        }

        if (in_array($message->delivery_status, ['sent', 'delivered', 'read'], true)) {
            return;
        }

        $outgoing->send($message);
    }
}
