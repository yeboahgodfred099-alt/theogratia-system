<?php

namespace App\Modules\LeadAutomation\Telegram\Services;

use App\Modules\LeadAutomation\Shared\Contracts\ChannelContextContract;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;

class TelegramContextService implements ChannelContextContract
{
    public function channel(): string
    {
        return 'telegram';
    }

    public function getConversationMessages(int $conversationId, int $limit = 12, ?int $excludeMessageId = null): array
    {
        return TelegramMessage::query()
            ->where('conversation_id', $conversationId)
            ->when($excludeMessageId !== null, fn ($q) => $q->where('id', '!=', $excludeMessageId))
            ->whereNotNull('message_content')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (TelegramMessage $msg) => [
                'role' => $msg->direction === 'inbound' ? 'user' : 'assistant',
                'content' => (string) $msg->message_content,
            ])
            ->values()
            ->all();
    }
}
