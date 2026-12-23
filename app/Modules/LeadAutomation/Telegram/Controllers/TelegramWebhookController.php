<?php

namespace App\Modules\LeadAutomation\Telegram\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Telegram\Jobs\ProcessTelegramWebhook;
use App\Modules\LeadAutomation\Telegram\Models\TelegramWebhookEvent;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function handle(Request $request, IntegrationManager $integrations): JsonResponse
    {
        $creds = $integrations->getActiveCredentials('telegram');
        if (! $creds['integration']->is_enabled || empty($creds['secrets']['bot_token'])) {
            return response()->json(['error' => 'Telegram integration is not active.'], 403);
        }

        $rawBody = $request->getContent();
        $eventHash = hash('sha256', $rawBody);
        $updateId = $request->input('update_id');

        if (
            TelegramWebhookEvent::query()->where('event_hash', $eventHash)->exists()
            || ($updateId !== null && TelegramWebhookEvent::query()->where('update_id', $updateId)->exists())
        ) {
            return response()->json(['status' => 'duplicate_ignored'], 200);
        }

        $event = TelegramWebhookEvent::query()->create([
            'update_id' => $updateId,
            'event_hash' => $eventHash,
            'payload' => $request->all(),
            'processing_status' => 'queued',
            'created_at' => now(),
        ]);

        ProcessTelegramWebhook::dispatch($event->id)->onQueue('telegram');

        return response()->json(['ok' => true], 200);
    }
}
