<?php

namespace Tests\Feature;

use App\Modules\LeadAutomation\Telegram\Jobs\ProcessTelegramWebhook;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelegramPollingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_telegram_poll_once_ingests_updates_and_dispatches_webhook_job(): void
    {
        Queue::fake();

        app(IntegrationManager::class)->saveConfiguration(
            'telegram',
            ['bot_username' => '@TestBot'],
            ['bot_token' => '123456:TEST_TOKEN']
        );

        Http::fake([
            'https://api.telegram.org/bot123456:TEST_TOKEN/deleteWebhook' => Http::response(['ok' => true, 'result' => true], 200),
            'https://api.telegram.org/bot123456:TEST_TOKEN/getUpdates*' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'update_id' => 987654321,
                        'message' => [
                            'message_id' => 42,
                            'from' => [
                                'id' => 11223344,
                                'first_name' => 'Test',
                                'username' => 'testuser',
                            ],
                            'chat' => [
                                'id' => 11223344,
                                'type' => 'private',
                            ],
                            'date' => 1764780000,
                            'text' => 'Hello bot',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('telegram:poll --once')
            ->assertExitCode(0);

        $this->assertDatabaseHas('telegram_webhook_events', [
            'update_id' => 987654321,
            'processing_status' => 'queued',
        ]);

        Queue::assertPushedOn('telegram', ProcessTelegramWebhook::class);
    }
}
