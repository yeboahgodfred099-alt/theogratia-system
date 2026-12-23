<?php

namespace App\Modules\LeadAutomation\Instagram\Jobs;

use App\Modules\LeadAutomation\Instagram\Events\InstagramMessageEvent;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Instagram\Services\InstagramContextService;
use App\Services\AI\AIResponseRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateInstagramAIResponse implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $inboundMessageId,
    ) {
        $this->onQueue('instagram');
    }

    public function handle(InstagramContextService $contextService, AIResponseRunner $aiRunner): void
    {
        $inbound = InstagramMessage::query()->with('conversation')->find($this->inboundMessageId);
        if (! $inbound || ! $inbound->message_content) {
            return;
        }

        $history = $contextService->getConversationMessages(
            conversationId: $inbound->conversation_id,
            limit: 12,
            excludeMessageId: $inbound->id,
        );

        $result = $aiRunner->runForChannel(
            channel: 'instagram',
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

        $outbound = InstagramMessage::query()->create([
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

        broadcast(new InstagramMessageEvent('ai_response_created', $inbound->conversation_id, $outbound->id, 'outbound', 'pending'));

        SendInstagramMessage::dispatch($outbound->id)->onQueue('instagram');
    }
}
