<?php

namespace App\Modules\LeadAutomation\Email\Jobs;

use App\Modules\LeadAutomation\Email\Events\EmailMessageEvent;
use App\Modules\LeadAutomation\Email\Models\EmailContact;
use App\Modules\LeadAutomation\Email\Models\EmailConversation;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Email\Models\EmailSyncLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessIncomingEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    /**
     * @param  array<string, mixed>  $emailPayload
     */
    public function __construct(
        public readonly array $emailPayload,
        public readonly ?int $syncLogId = null,
    ) {
        $this->onQueue('email');
    }

    public function handle(): void
    {
        $rawFrom = (string) ($this->emailPayload['from'] ?? '');
        [$senderEmail, $senderName] = $this->parseAddress($rawFrom);

        if ($senderEmail === '') {
            return;
        }

        $externalId = (string) ($this->emailPayload['external_message_id'] ?? '');
        if ($externalId !== '' && EmailMessage::query()->where('external_message_id', $externalId)->exists()) {
            return;
        }

        $contact = EmailContact::query()->updateOrCreate(
            ['email_address' => strtolower($senderEmail)],
            [
                'display_name' => $senderName !== '' ? $senderName : null,
                'last_interaction_at' => now(),
            ]
        );

        $threadId = $this->emailPayload['thread_id'] ?? null;
        $subject = trim((string) ($this->emailPayload['subject'] ?? '(No Subject)')) ?: '(No Subject)';

        $conversation = null;
        if ($threadId) {
            $conversation = EmailConversation::query()
                ->where('contact_id', $contact->id)
                ->where('provider_thread_id', $threadId)
                ->first();
        }

        if (! $conversation) {
            $conversation = EmailConversation::query()->create([
                'contact_id' => $contact->id,
                'provider_thread_id' => $threadId ? (string) $threadId : null,
                'subject' => $subject,
                'status' => 'open',
                'ai_auto_reply' => true,
                'last_message_at' => now(),
            ]);
        } else {
            $conversation->update(['last_message_at' => now()]);
        }

        $bodyText = trim((string) ($this->emailPayload['body_text'] ?? ''));
        $rawHtml = isset($this->emailPayload['body_html']) ? (string) $this->emailPayload['body_html'] : null;
        $sanitizedHtml = $rawHtml ? strip_tags($rawHtml, '<p><br><b><strong><i><em><ul><ol><li><a>') : null;

        if ($bodyText === '' && $sanitizedHtml !== null) {
            $bodyText = trim(strip_tags($sanitizedHtml));
        }

        $message = EmailMessage::query()->create([
            'contact_id' => $contact->id,
            'conversation_id' => $conversation->id,
            'external_message_id' => $externalId !== '' ? $externalId : null,
            'rfc_message_id' => $this->emailPayload['rfc_message_id'] ?? null,
            'in_reply_to' => $this->emailPayload['in_reply_to'] ?? null,
            'subject' => $subject,
            'direction' => 'inbound',
            'message_type' => 'email',
            'message_content' => $bodyText,
            'body_html_sanitized' => $sanitizedHtml,
            'ai_generated' => false,
            'delivery_status' => 'delivered',
            'processing_status' => 'completed',
            'received_at' => now(),
        ]);

        if ($this->syncLogId) {
            EmailSyncLog::query()->where('id', $this->syncLogId)->update([
                'processing_status' => 'completed',
                'processed_at' => now(),
            ]);
        }

        broadcast(new EmailMessageEvent('message_received', $conversation->id, $message->id, 'inbound', 'delivered'));

        if ($conversation->ai_auto_reply && $bodyText !== '') {
            GenerateEmailAIResponse::dispatch($message->id)->onQueue('email');
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseAddress(string $raw): array
    {
        if (preg_match('/^(.*?)<([^>]+)>$/', trim($raw), $matches)) {
            return [trim($matches[2]), trim($matches[1], " \t\n\r\0\x0B\"'")];
        }

        if (filter_var(trim($raw), FILTER_VALIDATE_EMAIL)) {
            return [trim($raw), ''];
        }

        return ['', ''];
    }
}
