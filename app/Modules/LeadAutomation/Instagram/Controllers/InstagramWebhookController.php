<?php

namespace App\Modules\LeadAutomation\Instagram\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Instagram\Jobs\ProcessInstagramWebhook;
use App\Modules\LeadAutomation\Instagram\Models\InstagramWebhookEvent;
use App\Modules\LeadAutomation\Shared\Support\MetaSignatureValidator;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InstagramWebhookController extends Controller
{
    public function verify(Request $request, IntegrationManager $integrations): Response
    {
        $creds = $integrations->getActiveCredentials('instagram');
        $verifyToken = $creds['secrets']['webhook_verify_token'] ?? '';

        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode === 'subscribe' && $verifyToken !== '' && hash_equals($verifyToken, (string) $token)) {
            return response((string) $challenge, 200);
        }

        return response('Forbidden', 403);
    }

    public function handle(Request $request, IntegrationManager $integrations): JsonResponse
    {
        $creds = $integrations->getActiveCredentials('instagram');
        $appSecret = $creds['secrets']['app_secret'] ?? '';
        $rawBody = $request->getContent();

        if (! MetaSignatureValidator::verify($rawBody, $request->header('X-Hub-Signature-256'), $appSecret)) {
            return response()->json(['error' => 'Invalid Instagram webhook signature.'], 403);
        }

        $eventHash = hash('sha256', $rawBody);
        if (InstagramWebhookEvent::query()->where('event_hash', $eventHash)->exists()) {
            return response()->json(['status' => 'duplicate_ignored'], 200);
        }

        $event = InstagramWebhookEvent::query()->create([
            'event_hash' => $eventHash,
            'event_type' => (string) ($request->input('object', 'instagram')),
            'payload' => $request->all(),
            'processing_status' => 'queued',
            'created_at' => now(),
        ]);

        ProcessInstagramWebhook::dispatch($event->id)->onQueue('instagram');

        return response()->json(['status' => 'accepted'], 200);
    }
}
