<?php

namespace App\Modules\LeadAutomation\WhatsApp\Jobs;

use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Modules\LeadAutomation\WhatsApp\Services\WhatsAppOutgoingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 45, 120];

    public function __construct(
        public readonly int $outboundMessageId,
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(WhatsAppOutgoingService $outgoing): void
    {
        $message = WhatsAppMessage::query()->with('contact')->find($this->outboundMessageId);
        if (! $message || $message->direction !== 'outbound') {
            return;
        }

        if ($message->delivery_status === 'sent' || $message->delivery_status === 'delivered' || $message->delivery_status === 'read') {
            return;
        }

        $outgoing->send($message);
    }
}
