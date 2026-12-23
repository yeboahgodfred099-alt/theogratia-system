<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Modules\LeadAutomation\Email\Jobs\FetchIncomingEmails;
use App\Modules\LeadAutomation\Email\Models\EmailContact;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Facebook\Models\FacebookContact;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Instagram\Models\InstagramContact;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Telegram\Models\TelegramContact;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppContact;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Services\Encryption\SecretVaultService;
use Database\Seeders\AISeeder;
use Database\Seeders\IntegrationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase4LeadAutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, IntegrationSeeder::class, AISeeder::class]);
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();

        // Configure OpenAI credentials for AI pipeline tests
        $this->actingAs($this->admin)->put('/settings/integrations/openai', [
            'settings' => ['default_model' => 'gpt-4o-mini'],
            'secrets' => ['api_key' => 'sk-test-channel-key'],
        ]);
    }

    private function signMetaPayload(string $jsonBody, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $jsonBody, $secret);
    }

    public function test_whatsapp_independent_pipeline_and_signature_verification(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/whatsapp', [
            'settings' => [
                'meta_app_id' => 'app-1',
                'waba_id' => 'waba-1',
                'phone_number_id' => '10001',
            ],
            'secrets' => [
                'meta_app_secret' => 'wa_app_secret',
                'access_token' => 'wa_token',
                'webhook_verify_token' => 'wa_verify_123',
            ],
        ]);

        // Hub challenge verification
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wa_verify_123&hub.challenge=CHALLENGE_OK')
            ->assertOk()
            ->assertSee('CHALLENGE_OK');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => 'WhatsApp AI reply ready!']]],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 8, 'total_tokens' => 28],
            ], 200),
            'https://graph.facebook.com/v21.0/10001/messages' => Http::response([
                'messages' => [['id' => 'wamid.outbound.1']],
            ], 200),
        ]);

        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'metadata' => ['phone_number_id' => '10001'],
                        'contacts' => [['wa_id' => '15551234567', 'profile' => ['name' => 'Alice WA']]],
                        'messages' => [[
                            'from' => '15551234567',
                            'id' => 'wamid.inbound.1',
                            'type' => 'text',
                            'text' => ['body' => 'Hello via WhatsApp'],
                        ]],
                    ],
                ]],
            ]],
        ];

        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        // Invalid signature rejected
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['HTTP_X-Hub-Signature-256' => 'sha256=bad'], $json)
            ->assertForbidden();

        // Valid signature accepted
        $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Hub-Signature-256' => $this->signMetaPayload($json, 'wa_app_secret'),
        ], $json)->assertOk();

        // Duplicate webhook ignored
        $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Hub-Signature-256' => $this->signMetaPayload($json, 'wa_app_secret'),
        ], $json)->assertOk()->assertJsonPath('status', 'duplicate_ignored');

        $this->assertSame(1, WhatsAppContact::query()->count());
        $this->assertSame(2, WhatsAppMessage::query()->count());
        $this->assertDatabaseHas('whatsapp_messages', [
            'external_message_id' => 'wamid.outbound.1',
            'ai_generated' => 1,
            'delivery_status' => 'sent',
        ]);

        // Strict isolation: other channels remain empty
        $this->assertSame(0, TelegramMessage::query()->count());
        $this->assertSame(0, FacebookMessage::query()->count());
        $this->assertSame(0, InstagramMessage::query()->count());
        $this->assertSame(0, EmailMessage::query()->count());

        $this->actingAs($this->admin)->get('/lead-automation/whatsapp')->assertOk();
    }

    public function test_telegram_independent_pipeline(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/telegram', [
            'settings' => [],
            'secrets' => [
                'bot_token' => '123:TG_BOT_TOKEN',
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => 'Telegram AI reply!']]],
                'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 6, 'total_tokens' => 21],
            ], 200),
            'https://api.telegram.org/bot123:TG_BOT_TOKEN/sendMessage' => Http::response([
                'ok' => true,
                'result' => ['message_id' => 777],
            ], 200),
        ]);

        $payload = [
            'update_id' => 90001,
            'message' => [
                'message_id' => 501,
                'from' => ['id' => 88801, 'first_name' => 'Bob', 'username' => 'bob_tg'],
                'chat' => ['id' => 88801, 'type' => 'private'],
                'text' => 'Need pricing via Telegram',
            ],
        ];

        $this->postJson('/webhooks/telegram', $payload)->assertOk();

        $this->assertSame(1, TelegramContact::query()->count());
        $this->assertSame(2, TelegramMessage::query()->count());
        $this->assertDatabaseHas('telegram_messages', [
            'external_message_id' => '777',
            'delivery_status' => 'sent',
            'ai_generated' => 1,
        ]);
        $this->assertSame(0, WhatsAppMessage::query()->count());
    }

    public function test_facebook_and_instagram_independent_pipelines(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/facebook', [
            'settings' => ['app_id' => 'fb-app', 'page_id' => 'PAGE_1'],
            'secrets' => [
                'app_secret' => 'fb_secret',
                'page_access_token' => 'fb_page_token',
                'webhook_verify_token' => 'fb_verify',
            ],
        ]);

        $this->actingAs($this->admin)->put('/settings/integrations/instagram', [
            'settings' => ['app_id' => 'ig-app', 'instagram_account_id' => 'IG_1'],
            'secrets' => [
                'app_secret' => 'ig_secret',
                'access_token' => 'ig_token',
                'webhook_verify_token' => 'ig_verify',
            ],
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => 'Social AI reply!']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 5, 'total_tokens' => 17],
            ], 200),
            'https://graph.facebook.com/v21.0/PAGE_1/messages' => Http::response(['message_id' => 'fb.mid.out'], 200),
            'https://graph.facebook.com/v21.0/IG_1/messages' => Http::response(['message_id' => 'ig.mid.out'], 200),
        ]);

        $fbBody = json_encode([
            'object' => 'page',
            'entry' => [[
                'id' => 'PAGE_1',
                'messaging' => [[
                    'sender' => ['id' => 'PSID_55'],
                    'message' => ['mid' => 'fb.mid.in', 'text' => 'FB enquiry'],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/webhooks/facebook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Hub-Signature-256' => $this->signMetaPayload($fbBody, 'fb_secret'),
        ], $fbBody)->assertOk();

        $igBody = json_encode([
            'object' => 'instagram',
            'entry' => [[
                'id' => 'IG_1',
                'messaging' => [[
                    'sender' => ['id' => 'IGSID_88'],
                    'message' => ['mid' => 'ig.mid.in', 'text' => 'IG DM enquiry'],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/webhooks/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Hub-Signature-256' => $this->signMetaPayload($igBody, 'ig_secret'),
        ], $igBody)->assertOk();

        $this->assertSame(1, FacebookContact::query()->count());
        $this->assertSame(2, FacebookMessage::query()->count());
        $this->assertSame(1, InstagramContact::query()->count());
        $this->assertSame(2, InstagramMessage::query()->count());
    }

    public function test_email_independent_pipeline_and_polling(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/email', [
            'settings' => [
                'provider_type' => 'gmail_oauth',
                'mailbox_email' => 'support@theogratia.local',
                'oauth_client_id' => 'cid',
            ],
            'secrets' => [
                'oauth_client_secret' => 'email_hook_secret',
            ],
        ]);

        // Store OAuth access token via SecretVaultService (just as OAuthManager does) and mark connected
        $emailIntegration = Integration::query()->where('provider', 'email')->firstOrFail();
        app(SecretVaultService::class)->storeSecrets(
            $emailIntegration,
            ['access_token' => 'ya29.mock_gmail_token'],
            ['access_token', 'refresh_token'],
            $this->admin->id,
        );
        $emailIntegration->update(['status' => 'connected']);

        Http::fake([
            'https://gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response([
                'messages' => [['id' => 'gmail-msg-1']],
            ], 200),
            'https://gmail.googleapis.com/gmail/v1/users/me/messages/gmail-msg-1?*' => Http::response([
                'id' => 'gmail-msg-1',
                'threadId' => 'thread-abc',
                'snippet' => 'We need a website launch next month.',
                'payload' => [
                    'headers' => [
                        ['name' => 'From', 'value' => 'Claire <claire@client.com>'],
                        ['name' => 'Subject', 'value' => 'Website Launch Inquiry'],
                        ['name' => 'Message-ID', 'value' => '<msg1@client.com>'],
                    ],
                ],
            ], 200),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => 'Thank you Claire, happy to assist!']]],
                'usage' => ['prompt_tokens' => 25, 'completion_tokens' => 10, 'total_tokens' => 35],
            ], 200),
            'https://gmail.googleapis.com/gmail/v1/users/me/messages/send' => Http::response([
                'id' => 'gmail-sent-1',
            ], 200),
        ]);

        FetchIncomingEmails::dispatchSync();

        $this->assertSame(1, EmailContact::query()->count());
        $this->assertSame(2, EmailMessage::query()->count());
        $this->assertDatabaseHas('email_messages', [
            'external_message_id' => 'gmail-sent-1',
            'delivery_status' => 'sent',
            'ai_generated' => 1,
        ]);

        $this->actingAs($this->admin)->get('/lead-automation')->assertOk();
        $this->actingAs($this->admin)->get('/lead-automation/contacts?channel=email')->assertOk();
        $this->actingAs($this->admin)->get('/lead-automation/logs?channel=email')->assertOk();
    }
}
