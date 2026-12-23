<?php

namespace App\Modules\LeadAutomation\Telegram\Jobs;

use App\Modules\LeadAutomation\Telegram\Events\TelegramMessageEvent;
use App\Modules\LeadAutomation\Telegram\Models\TelegramContact;
use App\Modules\LeadAutomation\Telegram\Models\TelegramConversation;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    /**
     * @param  array<string, mixed>  $rawMessage
     */
    public function __construct(
        public readonly array $rawMessage,
    ) {
        $this->onQueue('telegram');
    }

    public function handle(): void
    {
        $from = $this->rawMessage['from'] ?? [];
        $chat = $this->rawMessage['chat'] ?? [];
        $tgUserId = (string) ($from['id'] ?? $chat['id'] ?? '');
        $chatId = (string) ($chat['id'] ?? $tgUserId);

        if ($tgUserId === '') {
            return;
        }

        $externalId = isset($this->rawMessage['message_id']) ? (string) $this->rawMessage['message_id'] : '';
        if ($externalId !== '' && TelegramMessage::query()->where('external_message_id', $externalId)->exists()) {
            return;
        }

        $contact = TelegramContact::query()->updateOrCreate(
            ['telegram_user_id' => $tgUserId],
            [
                'chat_id' => $chatId,
                'username' => $from['username'] ?? null,
                'first_name' => $from['first_name'] ?? null,
                'last_name' => $from['last_name'] ?? null,
                'language_code' => $from['language_code'] ?? null,
                'last_interaction_at' => now(),
            ]
        );

        $conversation = TelegramConversation::query()->firstOrCreate(
            ['contact_id' => $contact->id, 'status' => 'open'],
            [
                'chat_id' => $chatId,
                'ai_auto_reply' => true,
                'last_message_at' => now(),
            ]
        );

        $conversation->update(['last_message_at' => now()]);

        $content = (string) ($this->rawMessage['text'] ?? $this->rawMessage['caption'] ?? '[attachment]');
        $type = isset($this->rawMessage['text']) ? 'text' : 'media';

        $message = TelegramMessage::query()->create([
            'contact_id' => $contact->id,
            'conversation_id' => $conversation->id,
            'external_message_id' => $externalId !== '' ? $externalId : null,
            'reply_to_message_id' => isset($this->rawMessage['reply_to_message']['message_id'])
                ? (string) $this->rawMessage['reply_to_message']['message_id']
                : null,
            'direction' => 'inbound',
            'message_type' => $type,
            'message_content' => $content,
            'ai_generated' => false,
            'delivery_status' => 'delivered',
            'processing_status' => 'completed',
            'received_at' => now(),
        ]);

        broadcast(new TelegramMessageEvent('message_received', $conversation->id, $message->id, 'inbound', 'delivered'));

        if ($conversation->ai_auto_reply && $content !== '' && $content !== '[attachment]') {
            GenerateTelegramAIResponse::dispatch($message->id)->onQueue('telegram');
        }
    }
}
