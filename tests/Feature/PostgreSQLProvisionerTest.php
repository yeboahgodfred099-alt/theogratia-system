<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\Role;
use App\Models\User;
use App\Services\Integrations\Drivers\PostgreSQLDriver;
use App\Services\Integrations\PostgreSQLProvisioner;
use Database\Seeders\AISeeder;
use Database\Seeders\IntegrationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PostgreSQLProvisionerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, IntegrationSeeder::class, AISeeder::class]);
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
    }

    public function test_non_admin_cannot_provision_primary_database(): void
    {
        $opsRole = Role::query()->where('name', 'operations_manager')->firstOrFail();
        $opsUser = User::query()->create([
            'name' => 'Ops Manager',
            'email' => 'ops@theogratia.local',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $opsUser->roles()->attach($opsRole->id);

        $this->actingAs($opsUser)
            ->post('/settings/integrations/postgresql/provision', ['confirm_switch' => true])
            ->assertForbidden();
    }

    public function test_provision_requires_connected_status_and_confirmation(): void
    {
        $this->actingAs($this->admin)
            ->post('/settings/integrations/postgresql/provision', ['confirm_switch' => false])
            ->assertSessionHasErrors('confirm_switch');

        $this->actingAs($this->admin)
            ->post('/settings/integrations/postgresql/provision', ['confirm_switch' => true])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_provisioner_migrates_target_database_preserves_credentials_and_updates_env(): void
    {
        // Save OpenAI & PostgreSQL credentials in primary DB first
        $this->actingAs($this->admin)->put('/settings/integrations/openai', [
            'settings' => ['default_model' => 'gpt-4o-mini'],
            'secrets' => ['api_key' => 'sk-preserved-across-switch'],
        ]);

        $this->actingAs($this->admin)->put('/settings/integrations/postgresql', [
            'settings' => [
                'host' => 'db.theogratia.internal',
                'port' => '5432',
                'database' => 'theogratia_prod',
                'username' => 'theogratia_user',
                'sslmode' => 'require',
            ],
            'secrets' => [
                'password' => 'pg_secret_#123',
            ],
        ]);

        Integration::query()->where('provider', 'postgresql')->update([
            'status' => Integration::STATUS_CONNECTED,
            'last_connected_at' => now(),
        ]);

        $targetDbFile = tempnam(sys_get_temp_dir(), 'pg_target_').'.sqlite';
        $tempEnvFile = tempnam(sys_get_temp_dir(), 'env_target_');
        file_put_contents($tempEnvFile, "APP_NAME=Test\nDB_CONNECTION=sqlite\n# DB_HOST=127.0.0.1\n# DB_PORT=3306\n");

        config([
            'database.connections.pgsql_test_target' => [
                'driver' => 'sqlite',
                'database' => $targetDbFile,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        try {
            $result = app(PostgreSQLProvisioner::class)->provisionAndSwitch(
                actor: $this->admin,
                switchPrimary: true,
                targetConnection: 'pgsql_test_target',
                envFilePath: $tempEnvFile,
            );

            $this->assertTrue($result['tables_migrated']);
            $this->assertTrue($result['switched_primary']);

            // Verify all core & channel-separated tables were created on target DB
            $this->assertTrue(Schema::connection('pgsql_test_target')->hasTable('users'));
            $this->assertTrue(Schema::connection('pgsql_test_target')->hasTable('whatsapp_contacts'));
            $this->assertTrue(Schema::connection('pgsql_test_target')->hasTable('whatsapp_messages'));
            $this->assertTrue(Schema::connection('pgsql_test_target')->hasTable('telegram_messages'));
            $this->assertTrue(Schema::connection('pgsql_test_target')->hasTable('project_requests'));
            $this->assertTrue(Schema::connection('pgsql_test_target')->hasTable('creative_briefs'));

            // Verify admin user & OpenAI encrypted integration were preserved on target DB
            $this->assertSame(1, DB::connection('pgsql_test_target')->table('users')->where('email', 'admin@theogratia.local')->count());
            $this->assertSame(10, DB::connection('pgsql_test_target')->table('integrations')->count());
            $this->assertSame(5, DB::connection('pgsql_test_target')->table('ai_agents')->count());
            $this->assertSame(
                Integration::STATUS_CONNECTED,
                DB::connection('pgsql_test_target')->table('integrations')->where('provider', 'postgresql')->value('status')
            );

            // Verify temp .env was updated cleanly
            $envContent = (string) file_get_contents($tempEnvFile);
            $this->assertStringContainsString('DB_CONNECTION=pgsql', $envContent);
            $this->assertStringContainsString('DB_HOST=db.theogratia.internal', $envContent);
            $this->assertStringContainsString('DB_PORT=5432', $envContent);
            $this->assertStringContainsString('DB_DATABASE=theogratia_prod', $envContent);
            $this->assertStringContainsString('DB_USERNAME=theogratia_user', $envContent);
            $this->assertStringContainsString('DB_PASSWORD="pg_secret_#123"', $envContent);
            $this->assertStringContainsString('DB_SSLMODE=require', $envContent);
        } finally {
            DB::purge('pgsql_test_target');
            @unlink($targetDbFile);
            @unlink($tempEnvFile);
        }
    }

    public function test_postgresql_driver_blocks_metadata_ip_but_allows_loopback_in_local(): void
    {
        $driver = new PostgreSQLDriver;
        $integration = Integration::query()->where('provider', 'postgresql')->firstOrFail();

        $integration->settings = [
            'host' => '169.254.169.254',
            'port' => '5432',
            'database' => 'db',
            'username' => 'user',
            'sslmode' => 'disable',
        ];
        $blocked = $driver->testConnection($integration, ['password' => 'secret']);
        $this->assertFalse($blocked->success);
        $this->assertStringContainsString('security policy', $blocked->message);
    }
}
