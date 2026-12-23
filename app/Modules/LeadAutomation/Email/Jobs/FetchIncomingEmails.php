<?php

namespace App\Modules\LeadAutomation\Email\Jobs;

use App\Modules\LeadAutomation\Email\Models\EmailSyncLog;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class FetchIncomingEmails implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct()
    {
        $this->onQueue('email');
    }

    public function handle(IntegrationManager $integrations): void
    {
        $creds = $integrations->getActiveCredentials('email');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled || $integration->status !== 'connected') {
            return;
        }

        $mode = (string) ($integration->settings['provider_type'] ?? 'gmail_oauth');
        $accessToken = $secrets['access_token'] ?? '';
        if ($accessToken === '') {
            return;
        }

        if ($mode === 'gmail_oauth') {
            $list = Http::withToken($accessToken)
                ->timeout(15)
                ->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', [
                    'q' => 'in:inbox is:unread',
                    'maxResults' => 10,
                ]);

            if (! $list->successful()) {
                return;
            }

            foreach ($list->json('messages', []) as $item) {
                $msgId = (string) ($item['id'] ?? '');
                if ($msgId === '') {
                    continue;
                }

                $detail = Http::withToken($accessToken)
                    ->timeout(15)
                    ->get("https://gmail.googleapis.com/gmail/v1/users/me/messages/{$msgId}", ['format' => 'full']);

                if (! $detail->successful()) {
                    continue;
                }

                $headers = collect($detail->json('payload.headers', []))->mapWithKeys(
                    fn ($h) => [strtolower((string) $h['name']) => (string) $h['value']]
                );

                $payload = [
                    'external_message_id' => $msgId,
                    'thread_id' => $detail->json('threadId'),
                    'from' => $headers->get('from', ''),
                    'subject' => $headers->get('subject', '(No Subject)'),
                    'rfc_message_id' => $headers->get('message-id'),
                    'in_reply_to' => $headers->get('in-reply-to'),
                    'body_text' => (string) $detail->json('snippet', ''),
                ];

                $hash = hash('sha256', 'gmail:'.$msgId);
                if (EmailSyncLog::query()->where('event_hash', $hash)->exists()) {
                    continue;
                }

                $syncLog = EmailSyncLog::query()->create([
                    'sync_source' => 'poll',
                    'event_hash' => $hash,
                    'payload' => $payload,
                    'processing_status' => 'queued',
                    'created_at' => now(),
                ]);

                ProcessIncomingEmail::dispatch($payload, $syncLog->id)->onQueue('email');
            }
        }
    }
}
