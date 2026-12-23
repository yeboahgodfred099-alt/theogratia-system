<?php

namespace App\Modules\LeadAutomation\Facebook\Jobs;

use App\Modules\LeadAutomation\Facebook\Events\FacebookMessageEvent;
use App\Modules\LeadAutomation\Facebook\Models\FacebookContact;
use App\Modules\LeadAutomation\Facebook\Models\FacebookConversation;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessFacebookMessage implements ShouldQueue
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
        public readonly ?string $pageId = null,
    ) {
        $this->onQueue('facebook');
    }

    public function handle(): void
    {
        $psid = (string) ($this->messagingEvent['sender']['id'] ?? '');
        $rawMsg = $this->messagingEvent['message'] ?? [];
        $mid = (string) ($rawMsg['mid'] ?? '');

        if ($psid === '') {
            return;
        }

        if ($mid !== '' && FacebookMessage::query()->where('external_message_id', $mid)->exists()) {
            return;
        }

        $contact = FacebookContact::query()->updateOrCreate(
            ['psid' => $psid],
            [
                'page_id' => $this->pageId,
                'last_interaction_at' => now(),
            ]
        );

        $conversation = FacebookConversation::query()->firstOrCreate(
            ['contact_id' => $contact->id, 'status' => 'open'],
            [
                'page_id' => $this->pageId,
                'ai_auto_reply' => true,
                'last_message_at' => now(),
            ]
        );

        $conversation->update(['last_message_at' => now()]);

        $content = (string) ($rawMsg['text'] ?? (! empty($rawMsg['attachments']) ? '[attachment]' : ''));
        $type = isset($rawMsg['text']) ? 'text' : 'attachment';

        $message = FacebookMessage::query()->create([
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

        broadcast(new FacebookMessageEvent('message_received', $conversation->id, $message->id, 'inbound', 'delivered'));

        if ($conversation->ai_auto_reply && $content !== '' && $content !== '[attachment]') {
            GenerateFacebookAIResponse::dispatch($message->id)->onQueue('facebook');
        }
    }
}
