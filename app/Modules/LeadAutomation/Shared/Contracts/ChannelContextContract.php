<?php

namespace App\Modules\LeadAutomation\Shared\Contracts;

interface ChannelContextContract
{
    public function channel(): string;

    /**
     * Return recent conversation turns strictly from this channel's storage.
     *
     * @return array<int, array{role: 'user'|'assistant', content: string}>
     */
    public function getConversationMessages(int $conversationId, int $limit = 12): array;
}
