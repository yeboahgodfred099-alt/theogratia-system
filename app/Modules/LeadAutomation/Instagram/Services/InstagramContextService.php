<?php

namespace App\Modules\LeadAutomation\Instagram\Services;

use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Shared\Contracts\ChannelContextContract;

class InstagramContextService implements ChannelContextContract
{
    public function channel(): string
    {
        return 'instagram';
    }

    public function getConversationMessages(int $conversationId, int $limit = 12, ?int $excludeMessageId = null): array
    {
        return InstagramMessage::query()
            ->where('conversation_id', $conversationId)
            ->when($excludeMessageId !== null, fn ($q) => $q->where('id', '!=', $excludeMessageId))
            ->whereNotNull('message_content')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (InstagramMessage $msg) => [
                'role' => $msg->direction === 'inbound' ? 'user' : 'assistant',
                'content' => (string) $msg->message_content,
            ])
            ->values()
            ->all();
    }
}
