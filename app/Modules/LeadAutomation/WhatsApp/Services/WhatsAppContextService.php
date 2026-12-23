<?php

namespace App\Modules\LeadAutomation\WhatsApp\Services;

use App\Modules\LeadAutomation\Shared\Contracts\ChannelContextContract;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;

class WhatsAppContextService implements ChannelContextContract
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function getConversationMessages(int $conversationId, int $limit = 12, ?int $excludeMessageId = null): array
    {
        return WhatsAppMessage::query()
            ->where('conversation_id', $conversationId)
            ->when($excludeMessageId !== null, fn ($q) => $q->where('id', '!=', $excludeMessageId))
            ->whereNotNull('message_content')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (WhatsAppMessage $msg) => [
                'role' => $msg->direction === 'inbound' ? 'user' : 'assistant',
                'content' => (string) $msg->message_content,
            ])
            ->values()
            ->all();
    }
}
