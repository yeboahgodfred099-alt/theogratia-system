<?php

namespace App\Modules\LeadAutomation\Email\Jobs;

use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Email\Services\EmailOutgoingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendEmailResponse implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 45, 120];

    public function __construct(
        public readonly int $outboundMessageId,
    ) {
        $this->onQueue('email');
    }

    public function handle(EmailOutgoingService $outgoing): void
    {
        $message = EmailMessage::query()->with(['contact', 'conversation'])->find($this->outboundMessageId);
        if (! $message || $message->direction !== 'outbound') {
            return;
        }

        if (in_array($message->delivery_status, ['sent', 'delivered', 'read'], true)) {
            return;
        }

        $outgoing->send($message);
    }
}
