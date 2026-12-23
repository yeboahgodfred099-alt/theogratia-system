<?php

namespace App\Console\Commands;

use App\Modules\LeadAutomation\Telegram\Jobs\ProcessTelegramWebhook;
use App\Modules\LeadAutomation\Telegram\Models\TelegramWebhookEvent;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class PollTelegramUpdates extends Command
{
    protected $signature = 'telegram:poll {--once : Poll once and exit (useful for testing)} {--timeout=20 : Long-polling timeout in seconds}';

    protected $description = 'Poll Telegram Bot API getUpdates for incoming messages and dispatch them to the Telegram automation queue.';

    public function handle(IntegrationManager $integrations): int
    {
        $once = (bool) $this->option('once');
        $timeout = max(0, (int) $this->option('timeout'));
        $lastMaxUpdateId = TelegramWebhookEvent::query()->max('update_id');
        $offset = $lastMaxUpdateId ? ((int) $lastMaxUpdateId + 1) : 0;
        $webhookCleared = false;

        $this->info('Starting Telegram update poller...');

        do {
            try {
                $creds = $integrations->getActiveCredentials('telegram');
                $integration = $creds['integration'];
                $botToken = (string) ($creds['secrets']['bot_token'] ?? '');

                if (! $integration->is_enabled || $botToken === '') {
                    if ($once) {
                        $this->warn('Telegram integration is disabled or missing bot token.');

                        return self::SUCCESS;
                    }
                    sleep(5);

                    continue;
                }

                if (! $webhookCleared) {
                    Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/deleteWebhook", [
                        'drop_pending_updates' => false,
                    ]);
                    $webhookCleared = true;
                }

                $query = ['timeout' => $once ? 0 : $timeout];
                if ($offset > 0) {
                    $query['offset'] = $offset;
                }

                $response = Http::timeout(($once ? 10 : $timeout + 10))
                    ->get("https://api.telegram.org/bot{$botToken}/getUpdates", $query);

                if ($response->status() === 409) {
                    $webhookCleared = false;
                    if (! $once) {
                        sleep(2);
                    }

                    continue;
                }

                if (! $response->successful() || ! $response->json('ok')) {
                    $this->error('Telegram getUpdates error: HTTP '.$response->status());
                    if ($once) {
                        return self::FAILURE;
                    }
                    sleep(5);

                    continue;
                }

                $updates = $response->json('result', []);
                foreach ($updates as $update) {
                    if (! is_array($update)) {
                        continue;
                    }

                    $updateId = $update['update_id'] ?? null;
                    if ($updateId !== null) {
                        $offset = max($offset, ((int) $updateId) + 1);
                    }

                    $rawBody = json_encode($update, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
                    $eventHash = hash('sha256', $rawBody);

                    $exists = TelegramWebhookEvent::query()->where('event_hash', $eventHash)->exists()
                        || ($updateId !== null && TelegramWebhookEvent::query()->where('update_id', $updateId)->exists());

                    if ($exists) {
                        continue;
                    }

                    $event = TelegramWebhookEvent::query()->create([
                        'update_id' => $updateId,
                        'event_hash' => $eventHash,
                        'payload' => $update,
                        'processing_status' => 'queued',
                        'created_at' => now(),
                    ]);

                    ProcessTelegramWebhook::dispatch($event->id)->onQueue('telegram');
                    $this->line("Queued Telegram update #{$updateId}");
                }
            } catch (\Throwable $e) {
                $this->error('Polling exception: '.$e->getMessage());
                if ($once) {
                    return self::FAILURE;
                }
                sleep(5);
            }
        } while (! $once);

        return self::SUCCESS;
    }
}
