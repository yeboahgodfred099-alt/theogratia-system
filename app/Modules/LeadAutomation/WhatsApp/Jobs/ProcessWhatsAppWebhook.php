<?php

namespace App\Modules\LeadAutomation\WhatsApp\Jobs;

use App\Modules\LeadAutomation\WhatsApp\Events\WhatsAppMessageEvent;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppDeliveryLog;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $webhookEventId,
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(): void
    {
        $event = WhatsAppWebhookEvent::query()->find($this->webhookEventId);
        if (! $event) {
            return;
        }

        try {
            $entries = $event->payload['entry'] ?? [];
            foreach ($entries as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $value = $change['value'] ?? [];
                    $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
                    $contactsByWaId = collect($value['contacts'] ?? [])->keyBy('wa_id');

                    foreach ($value['messages'] ?? [] as $rawMessage) {
                        $waId = (string) ($rawMessage['from'] ?? '');
                        $contactInfo = $contactsByWaId->get($waId, []);

                        ProcessWhatsAppMessage::dispatch(
                            rawMessage: $rawMessage,
                            contactProfile: $contactInfo,
                            phoneNumberId: $phoneNumberId ? (string) $phoneNumberId : null,
                        )->onQueue('whatsapp');
                    }

                    foreach ($value['statuses'] ?? [] as $statusUpdate) {
                        $this->applyStatusUpdate($statusUpdate);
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
     * @param  array<string, mixed>  $statusUpdate
     */
    private function applyStatusUpdate(array $statusUpdate): void
    {
        $wamid = (string) ($statusUpdate['id'] ?? '');
        $status = (string) ($statusUpdate['status'] ?? '');

        if ($wamid === '' || $status === '') {
            return;
        }

        $message = WhatsAppMessage::query()->where('external_message_id', $wamid)->first();

        WhatsAppDeliveryLog::query()->create([
            'message_id' => $message?->id,
            'external_message_id' => $wamid,
            'status' => $status,
            'provider_response' => $statusUpdate,
            'error_message' => $statusUpdate['errors'][0]['message'] ?? null,
            'occurred_at' => now(),
        ]);

        if ($message) {
            $message->update(['delivery_status' => $status]);
            broadcast(new WhatsAppMessageEvent('delivery_updated', $message->conversation_id, $message->id, $message->direction, $status));
        }
    }
}
