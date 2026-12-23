<?php

namespace App\Modules\LeadAutomation\Email\Services;

use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Shared\Contracts\ChannelContextContract;

class EmailContextService implements ChannelContextContract
{
    public function channel(): string
    {
        return 'email';
    }

    public function getConversationMessages(int $conversationId, int $limit = 12, ?int $excludeMessageId = null): array
    {
        return EmailMessage::query()
            ->where('conversation_id', $conversationId)
            ->when($excludeMessageId !== null, fn ($q) => $q->where('id', '!=', $excludeMessageId))
            ->whereNotNull('message_content')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (EmailMessage $msg) => [
                'role' => $msg->direction === 'inbound' ? 'user' : 'assistant',
                'content' => trim(($msg->subject ? "Subject: {$msg->subject}\n\n" : '').(string) $msg->message_content),
            ])
            ->values()
            ->all();
    }
}
