<?php

namespace App\Modules\LeadAutomation\Instagram\Jobs;

use App\Modules\LeadAutomation\Instagram\Events\InstagramMessageEvent;
use App\Modules\LeadAutomation\Instagram\Models\InstagramContact;
use App\Modules\LeadAutomation\Instagram\Models\InstagramConversation;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessInstagramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    /**
     * @param  array<string, mixed>  $messagingEvent
     */
    public function __construct(
        public readonly array $messagingEvent,
        public readonly ?string $instagramAccountId = null,
    ) {
        $this->onQueue('instagram');
    }

    public function handle(): void
    {
        $igScopedId = (string) ($this->messagingEvent['sender']['id'] ?? '');
        $rawMsg = $this->messagingEvent['message'] ?? [];
        $mid = (string) ($rawMsg['mid'] ?? '');

        if ($igScopedId === '') {
            return;
        }

        if ($mid !== '' && InstagramMessage::query()->where('external_message_id', $mid)->exists()) {
            return;
        }

        $contact = InstagramContact::query()->updateOrCreate(
            ['ig_scoped_id' => $igScopedId],
            [
                'instagram_account_id' => $this->instagramAccountId,
                'last_interaction_at' => now(),
            ]
        );

        $conversation = InstagramConversation::query()->firstOrCreate(
            ['contact_id' => $contact->id, 'status' => 'open'],
            [
                'instagram_account_id' => $this->instagramAccountId,
                'ai_auto_reply' => true,
                'last_message_at' => now(),
            ]
        );

        $conversation->update(['last_message_at' => now()]);

        $content = (string) ($rawMsg['text'] ?? (! empty($rawMsg['attachments']) ? '[media]' : ''));
        $type = isset($rawMsg['text']) ? 'text' : 'media';

        $message = InstagramMessage::query()->create([
            'contact_id' => $contact->id,
            'conversation_id' => $conversation->id,
            'external_message_id' => $mid !== '' ? $mid : null,
            'direction' => 'inbound',
            'message_type' => $type,
            'message_content' => $content,
            'media_payload' => $rawMsg['attachments'] ?? null,
            'ai_generated' => false,
            'delivery_status' => 'delivered',
            'processing_status' => 'completed',
            'received_at' => now(),
        ]);

        broadcast(new InstagramMessageEvent('message_received', $conversation->id, $message->id, 'inbound', 'delivered'));

        if ($conversation->ai_auto_reply && $content !== '' && $content !== '[media]') {
            GenerateInstagramAIResponse::dispatch($message->id)->onQueue('instagram');
        }
    }
}
