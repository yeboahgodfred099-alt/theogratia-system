<?php

namespace App\Modules\LeadAutomation\WhatsApp\Jobs;

use App\Modules\LeadAutomation\WhatsApp\Events\WhatsAppMessageEvent;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppContact;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppConversation;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    /**
     * @param  array<string, mixed>  $rawMessage
     * @param  array<string, mixed>  $contactProfile
     */
    public function __construct(
        public readonly array $rawMessage,
        public readonly array $contactProfile = [],
        public readonly ?string $phoneNumberId = null,
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(): void
    {
        $externalId = (string) ($this->rawMessage['id'] ?? '');
        $waId = (string) ($this->rawMessage['from'] ?? '');

        if ($waId === '') {
            return;
        }

        // Prevent duplicate processing on webhook retries
        if ($externalId !== '' && WhatsAppMessage::query()->where('external_message_id', $externalId)->exists()) {
            return;
        }

        $profileName = $this->contactProfile['profile']['name'] ?? null;

        $contact = WhatsAppContact::query()->updateOrCreate(
            ['wa_id' => $waId],
            [
                'phone_number' => '+'.ltrim($waId, '+'),
                'profile_name' => $profileName ?? WhatsAppContact::query()->where('wa_id', $waId)->value('profile_name'),
                'last_interaction_at' => now(),
            ]
        );

        $conversation = WhatsAppConversation::query()->firstOrCreate(
            ['contact_id' => $contact->id, 'status' => 'open'],
            [
                'phone_number_id' => $this->phoneNumberId,
                'ai_auto_reply' => true,
                'last_message_at' => now(),
            ]
        );

        $conversation->update([
            'phone_number_id' => $this->phoneNumberId ?? $conversation->phone_number_id,
            'last_message_at' => now(),
        ]);

        $type = (string) ($this->rawMessage['type'] ?? 'text');
        $content = $this->extractContent($type);
        $media = $this->extractMedia($type);

        $message = WhatsAppMessage::query()->create([
            'contact_id' => $contact->id,
            'conversation_id' => $conversation->id,
            'external_message_id' => $externalId !== '' ? $externalId : null,
            'direction' => 'inbound',
            'message_type' => $type,
            'message_content' => $content,
            'media_payload' => $media,
            'ai_generated' => false,
            'delivery_status' => 'delivered',
            'processing_status' => 'completed',
            'received_at' => now(),
        ]);

        broadcast(new WhatsAppMessageEvent('message_received', $conversation->id, $message->id, 'inbound', 'delivered'));

        if ($conversation->ai_auto_reply && $content !== '') {
            GenerateWhatsAppAIResponse::dispatch($message->id)->onQueue('whatsapp');
        }
    }

    private function extractContent(string $type): string
    {
        return match ($type) {
            'text' => (string) ($this->rawMessage['text']['body'] ?? ''),
            'button' => (string) ($this->rawMessage['button']['text'] ?? ''),
            'interactive' => (string) ($this->rawMessage['interactive']['button_reply']['title']
                ?? $this->rawMessage['interactive']['list_reply']['title']
                ?? ''),
            default => (string) ($this->rawMessage[$type]['caption'] ?? "[{$type} attachment]"),
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractMedia(string $type): ?array
    {
        if (in_array($type, ['image', 'document', 'audio', 'video', 'sticker'], true)) {
            return $this->rawMessage[$type] ?? null;
        }

        return null;
    }
}
