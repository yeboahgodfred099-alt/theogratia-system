<?php

namespace Tests\Feature;

use App\Events\SystemPingBroadcast;
use App\Models\Role;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_admin_can_login_and_access_dashboard(): void
    {
        $response = $this->post('/login', [
            'email' => 'admin@theogratia.local',
            'password' => 'Password123!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login',
            'module' => 'auth',
        ]);
    }

    public function test_rbac_restricts_support_agent_from_admin_settings(): void
    {
        $agent = User::query()->create([
            'name' => 'Support Agent',
            'email' => 'agent@theogratia.local',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);

        $role = Role::query()->where('name', 'support_agent')->firstOrFail();
        $agent->roles()->attach($role->id);

        $this->actingAs($agent)->get('/dashboard')->assertOk();
        $this->actingAs($agent)->get('/lead-automation')->assertOk();
        $this->actingAs($agent)->get('/settings/users')->assertForbidden();
        $this->actingAs($agent)->get('/settings/roles')->assertForbidden();
        $this->actingAs($agent)->get('/settings/integrations')->assertForbidden();
    }

    public function test_disabled_user_is_logged_out(): void
    {
        $user = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_audit_logger_redacts_sensitive_keys(): void
    {
        $logger = app(AuditLogger::class);

        $log = $logger->log(
            action: 'test.redaction',
            module: 'settings',
            summary: 'Testing secret redaction.',
            metadata: [
                'provider' => 'openai',
                'api_key' => 'sk-live-secret-value',
                'nested' => [
                    'client_secret' => 'super-secret',
                    'bot_token' => '12345:ABC',
                    'safe_field' => 'ok',
                ],
            ],
        );

        $this->assertSame('[REDACTED]', $log->metadata['api_key']);
        $this->assertSame('[REDACTED]', $log->metadata['nested']['client_secret']);
        $this->assertSame('[REDACTED]', $log->metadata['nested']['bot_token']);
        $this->assertSame('ok', $log->metadata['nested']['safe_field']);
    }

    public function test_reverb_ping_dispatches_broadcast_event(): void
    {
        Event::fake([SystemPingBroadcast::class]);

        $admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();

        $this->actingAs($admin)
            ->post('/dashboard/ping-reverb')
            ->assertRedirect();

        Event::assertDispatched(SystemPingBroadcast::class);
    }
}
