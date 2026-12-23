<?php

namespace App\Modules\LeadAutomation\Facebook\Services;

use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Shared\Contracts\ChannelContextContract;

class FacebookContextService implements ChannelContextContract
{
    public function channel(): string
    {
        return 'facebook';
    }

    public function getConversationMessages(int $conversationId, int $limit = 12, ?int $excludeMessageId = null): array
    {
        return FacebookMessage::query()
            ->where('conversation_id', $conversationId)
            ->when($excludeMessageId !== null, fn ($q) => $q->where('id', '!=', $excludeMessageId))
            ->whereNotNull('message_content')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (FacebookMessage $msg) => [
                'role' => $msg->direction === 'inbound' ? 'user' : 'assistant',
                'content' => (string) $msg->message_content,
            ])
            ->values()
            ->all();
    }
}
