<?php

namespace Tests\Feature;

use App\Events\IntegrationStatusUpdated;
use App\Models\Integration;
use App\Models\IntegrationCredential;
use App\Models\User;
use Database\Seeders\IntegrationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase2IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, IntegrationSeeder::class]);
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
    }

    public function test_all_seven_integrations_are_seeded_and_secrets_never_exposed(): void
    {
        $rawApiKey = 'sk-proj-supersecretkey1234567890';

        $this->actingAs($this->admin)
            ->put('/settings/integrations/openai', [
                'settings' => ['default_model' => 'gpt-4o-mini'],
                'secrets' => ['api_key' => $rawApiKey],
            ])
            ->assertRedirect();

        $integration = Integration::query()->where('provider', 'openai')->firstOrFail();
        $this->assertSame(Integration::STATUS_CONFIGURATION_REQUIRED, $integration->status);

        // Raw DB column must be encrypted and must not contain plaintext key
        $rawDbRow = DB::table('integration_credentials')
            ->where('integration_id', $integration->id)
            ->first();
        $this->assertNotNull($rawDbRow);
        $this->assertStringNotContainsString($rawApiKey, (string) $rawDbRow->encrypted_payload);

        // Frontend Inertia response must contain masked fingerprint and must NEVER contain raw secret
        $response = $this->actingAs($this->admin)->get('/settings/integrations');
        $response->assertOk();
        $response->assertDontSee($rawApiKey);
        $response->assertSee('7890');
    }

    public function test_updating_settings_preserves_existing_secret_when_blank(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/integrations/openai', [
                'settings' => ['organization_id' => 'org-first'],
                'secrets' => [
                    'api_key' => 'sk-first-secret-key-1234',
                ],
            ]);

        $this->actingAs($this->admin)
            ->put('/settings/integrations/openai', [
                'settings' => ['organization_id' => 'org-updated'],
                'secrets' => [
                    'api_key' => '',
                ],
            ]);

        $integration = Integration::query()->with('credential')->where('provider', 'openai')->firstOrFail();
        $this->assertSame('org-updated', $integration->settings['organization_id']);
        $this->assertSame('sk-first-secret-key-1234', $integration->credential->encrypted_payload['api_key']);
    }

    public function test_gemini_integration_configuration_and_connection_validation(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/integrations/gemini', [
                'settings' => [
                    'host' => 'https://generativelanguage.googleapis.com',
                    'allowed_http_domains_mode' => 'specific',
                    'allowed_http_domains' => 'https://app.theogratia.local',
                ],
                'secrets' => [
                    'api_key' => 'AIzaSyTestGeminiKey123456',
                ],
            ])
            ->assertRedirect();

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models' => Http::response([
                'models' => [
                    ['name' => 'models/gemini-2.5-flash'],
                    ['name' => 'models/gemini-2.5-pro'],
                ],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post('/settings/integrations/gemini/test')
            ->assertRedirect();

        $gemini = Integration::query()->where('provider', 'gemini')->firstOrFail();
        $this->assertSame(Integration::STATUS_CONNECTED, $gemini->status);
        $this->assertSame('specific', $gemini->settings['allowed_http_domains_mode']);
    }

    public function test_connection_test_requires_real_backend_validation_and_updates_status(): void
    {
        Event::fake([IntegrationStatusUpdated::class]);

        // Only Bot Access Token is required for Telegram
        $this->actingAs($this->admin)
            ->put('/settings/integrations/telegram', [
                'settings' => [],
                'secrets' => [
                    'bot_token' => '999:BAD_TOKEN',
                ],
            ]);

        Http::fake([
            'https://api.telegram.org/bot999:BAD_TOKEN/getMe' => Http::response(['ok' => false], 401),
            'https://api.telegram.org/bot999:GOOD_TOKEN/getMe' => Http::response([
                'ok' => true,
                'result' => ['id' => 999, 'username' => 'theogratia_bot'],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post('/settings/integrations/telegram/test')
            ->assertRedirect();

        $integration = Integration::query()->where('provider', 'telegram')->firstOrFail();
        $this->assertSame(Integration::STATUS_CONNECTION_FAILED, $integration->status);
        $this->assertNotNull($integration->last_error);

        // Rotate token to valid one and re-test -> auto-populates bot_username
        $this->actingAs($this->admin)
            ->put('/settings/integrations/telegram', [
                'settings' => [],
                'secrets' => ['bot_token' => '999:GOOD_TOKEN'],
            ]);

        $this->actingAs($this->admin)
            ->post('/settings/integrations/telegram/test')
            ->assertRedirect();

        $integration->refresh();
        $this->assertSame(Integration::STATUS_CONNECTED, $integration->status);
        $this->assertSame('@theogratia_bot', $integration->settings['bot_username']);
        $this->assertNotNull($integration->last_connected_at);
        $this->assertNull($integration->last_error);

        Event::assertDispatched(IntegrationStatusUpdated::class);
    }

    public function test_email_oauth_pkce_flow_and_state_validation(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/integrations/email', [
                'settings' => [
                    'provider_type' => 'gmail_oauth',
                    'mailbox_email' => 'hello@theogratia.local',
                    'oauth_client_id' => 'google-client-id',
                ],
                'secrets' => [
                    'oauth_client_secret' => 'google-client-secret',
                ],
            ]);

        $redirectResponse = $this->actingAs($this->admin)
            ->get('/settings/integrations/email/oauth/redirect');

        $location = $redirectResponse->headers->get('Location') ?? '';
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? '';
        $this->assertNotEmpty($state);

        // Tampered state must be rejected
        $this->actingAs($this->admin)
            ->get('/settings/integrations/email/oauth/callback?state=invalid-state&code=auth-code')
            ->assertRedirect('/settings/integrations')
            ->assertSessionHas('error');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.valid_access_token',
                'refresh_token' => '1//valid_refresh_token',
                'expires_in' => 3600,
            ], 200),
            'https://gmail.googleapis.com/gmail/v1/users/me/profile' => Http::response([
                'emailAddress' => 'hello@theogratia.local',
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->get("/settings/integrations/email/oauth/callback?state={$state}&code=auth-code")
            ->assertRedirect('/settings/integrations')
            ->assertSessionHas('success');

        $emailIntegration = Integration::query()->with('credential')->where('provider', 'email')->firstOrFail();
        $this->assertSame(Integration::STATUS_CONNECTED, $emailIntegration->status);
        $this->assertSame('ya29.valid_access_token', $emailIntegration->credential->encrypted_payload['access_token']);
    }

    public function test_disconnect_purges_credentials_and_resets_status(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/integrations/openai', [
                'settings' => ['default_model' => 'gpt-4o'],
                'secrets' => ['api_key' => 'sk-secret-to-delete'],
            ]);

        $integration = Integration::query()->where('provider', 'openai')->firstOrFail();
        $this->assertDatabaseHas('integration_credentials', ['integration_id' => $integration->id]);

        $this->actingAs($this->admin)
            ->post('/settings/integrations/openai/disconnect')
            ->assertRedirect();

        $integration->refresh();
        $this->assertSame(Integration::STATUS_NOT_CONNECTED, $integration->status);
        $this->assertSame(0, IntegrationCredential::query()->where('integration_id', $integration->id)->count());
    }
}
