<?php

namespace App\Modules\LeadAutomation\Email\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Email\Jobs\ProcessIncomingEmail;
use App\Modules\LeadAutomation\Email\Models\EmailSyncLog;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailWebhookController extends Controller
{
    public function handle(Request $request, IntegrationManager $integrations): JsonResponse
    {
        $creds = $integrations->getActiveCredentials('email');
        $integration = $creds['integration'];

        if (! $integration->is_enabled) {
            return response()->json(['error' => 'Email integration is disabled.'], 403);
        }

        // Support provider secret verification when configured
        $expectedSecret = $creds['secrets']['oauth_client_secret'] ?? $creds['secrets']['smtp_password'] ?? '';
        $providedSecret = (string) $request->header('X-Email-Webhook-Secret', '');
        if ($expectedSecret !== '' && $providedSecret !== '' && ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json(['error' => 'Invalid email webhook secret.'], 403);
        }

        $validated = $request->validate([
            'external_message_id' => ['nullable', 'string', 'max:255'],
            'thread_id' => ['nullable', 'string', 'max:255'],
            'from' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:500'],
            'rfc_message_id' => ['nullable', 'string', 'max:255'],
            'in_reply_to' => ['nullable', 'string', 'max:255'],
            'body_text' => ['nullable', 'string'],
            'body_html' => ['nullable', 'string'],
        ]);

        $hash = hash('sha256', $request->getContent());
        if (EmailSyncLog::query()->where('event_hash', $hash)->exists()) {
            return response()->json(['status' => 'duplicate_ignored'], 200);
        }

        $syncLog = EmailSyncLog::query()->create([
            'sync_source' => 'webhook',
            'event_hash' => $hash,
            'payload' => $validated,
            'processing_status' => 'queued',
            'created_at' => now(),
        ]);

        ProcessIncomingEmail::dispatch($validated, $syncLog->id)->onQueue('email');

        return response()->json(['status' => 'accepted'], 200);
    }
}
