<?php

namespace App\Modules\LeadAutomation\Facebook\Jobs;

use App\Modules\LeadAutomation\Facebook\Events\FacebookMessageEvent;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Facebook\Services\FacebookContextService;
use App\Services\AI\AIResponseRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateFacebookAIResponse implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $inboundMessageId,
    ) {
        $this->onQueue('facebook');
    }

    public function handle(FacebookContextService $contextService, AIResponseRunner $aiRunner): void
    {
        $inbound = FacebookMessage::query()->with('conversation')->find($this->inboundMessageId);
        if (! $inbound || ! $inbound->message_content) {
            return;
        }

        $history = $contextService->getConversationMessages(
            conversationId: $inbound->conversation_id,
            limit: 12,
            excludeMessageId: $inbound->id,
        );

        $result = $aiRunner->runForChannel(
            channel: 'facebook',
            incomingMessage: $inbound->message_content,
            channelHistory: $history,
            isTest: false,
            allowFallback: true,
        );

        if ($result->reply === '') {
            $inbound->update([
                'processing_status' => 'failed',
                'error_message' => $result->errorMessage,
            ]);

            return;
        }

        $outbound = FacebookMessage::query()->create([
            'contact_id' => $inbound->contact_id,
            'conversation_id' => $inbound->conversation_id,
            'direction' => 'outbound',
            'message_type' => 'text',
            'message_content' => $result->reply,
            'ai_generated' => true,
            'ai_model' => $result->model,
            'delivery_status' => 'pending',
            'processing_status' => 'processing',
        ]);

        $inbound->conversation->update(['last_message_at' => now()]);

        broadcast(new FacebookMessageEvent('ai_response_created', $inbound->conversation_id, $outbound->id, 'outbound', 'pending'));

        SendFacebookMessage::dispatch($outbound->id)->onQueue('facebook');
    }
}
