<?php

namespace App\Modules\LeadAutomation\Email\Jobs;

use App\Modules\LeadAutomation\Email\Events\EmailMessageEvent;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Email\Services\EmailContextService;
use App\Services\AI\AIResponseRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateEmailAIResponse implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $inboundMessageId,
    ) {
        $this->onQueue('email');
    }

    public function handle(EmailContextService $contextService, AIResponseRunner $aiRunner): void
    {
        $inbound = EmailMessage::query()->with('conversation')->find($this->inboundMessageId);
        if (! $inbound || ! $inbound->message_content) {
            return;
        }

        $history = $contextService->getConversationMessages(
            conversationId: $inbound->conversation_id,
            limit: 12,
            excludeMessageId: $inbound->id,
        );

        $promptInput = ($inbound->subject ? "Subject: {$inbound->subject}\n\n" : '').$inbound->message_content;

        $result = $aiRunner->runForChannel(
            channel: 'email',
            incomingMessage: $promptInput,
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

        $replySubject = str_starts_with(strtolower((string) $inbound->subject), 're:')
            ? $inbound->subject
            : 'Re: '.($inbound->subject ?? $inbound->conversation->subject ?? 'Your Enquiry');

        $outbound = EmailMessage::query()->create([
            'contact_id' => $inbound->contact_id,
            'conversation_id' => $inbound->conversation_id,
            'in_reply_to' => $inbound->rfc_message_id,
            'subject' => $replySubject,
            'direction' => 'outbound',
            'message_type' => 'email',
            'message_content' => $result->reply,
            'ai_generated' => true,
            'ai_model' => $result->model,
            'delivery_status' => 'pending',
            'processing_status' => 'processing',
        ]);

        $inbound->conversation->update(['last_message_at' => now()]);

        broadcast(new EmailMessageEvent('ai_response_created', $inbound->conversation_id, $outbound->id, 'outbound', 'pending'));

        SendEmailResponse::dispatch($outbound->id)->onQueue('email');
    }
}
