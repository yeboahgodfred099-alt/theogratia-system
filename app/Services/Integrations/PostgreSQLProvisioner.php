<?php

namespace App\Services\Integrations;

use App\Models\AIAgent;
use App\Models\AIGlobalSetting;
use App\Models\Integration;
use App\Models\IntegrationCredential;
use App\Models\Role;
use App\Models\User;
use App\Services\Encryption\SecretVaultService;
use App\Services\Security\AuditLogger;
use Database\Seeders\AISeeder;
use Database\Seeders\CreativeBriefTemplateSeeder;
use Database\Seeders\IntegrationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PostgreSQLProvisioner
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create all system tables and columns on the verified PostgreSQL integration,
     * seed/preserve admin & credentials, and switch .env primary DB to pgsql.
     *
     * @return array{tables_migrated: bool, switched_primary: bool, database: string, host: string}
     */
    public function provisionAndSwitch(
        User $actor,
        bool $switchPrimary = true,
        string $targetConnection = 'pgsql_provision',
        ?string $envFilePath = null,
    ): array {
        $creds = $this->integrations->getActiveCredentials('postgresql');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('PostgreSQL integration is disabled. Enable it first.');
        }

        if ($integration->status !== Integration::STATUS_CONNECTED) {
            throw new \RuntimeException('Please run "Test Connection" and confirm PostgreSQL is Connected before initializing tables.');
        }

        $settings = $integration->settings ?? [];
        $host = trim((string) ($settings['host'] ?? ''));
        $port = (int) ($settings['port'] ?? 5432);
        $database = trim((string) ($settings['database'] ?? ''));
        $username = trim((string) ($settings['username'] ?? ''));
        $password = (string) ($secrets['password'] ?? '');
        $sslmode = (string) ($settings['sslmode'] ?? 'prefer');

        if ($host === '' || $database === '' || $username === '' || $password === '') {
            throw new \RuntimeException('PostgreSQL connection details are incomplete.');
        }

        // Snapshot current state from active DB before switching
        $actorRoles = $actor->roles()->pluck('name')->all();
        $sessionId = app()->bound('session') ? session()->getId() : null;
        $sessionRow = ($sessionId && Schema::hasTable('sessions'))
            ? DB::table('sessions')->where('id', $sessionId)->first()
            : null;

        $existingIntegrations = Integration::query()->with('credential')->get();
        $existingGlobalAi = AIGlobalSetting::query()->first();
        $existingAgents = AIAgent::query()->get();

        // Register dynamic pgsql connection (or reuse injected test connection if already configured)
        if ($targetConnection === 'pgsql_provision') {
            config([
                "database.connections.{$targetConnection}" => [
                    'driver' => 'pgsql',
                    'host' => $host,
                    'port' => (string) $port,
                    'database' => $database,
                    'username' => $username,
                    'password' => $password,
                    'charset' => 'utf8',
                    'prefix' => '',
                    'prefix_indexes' => true,
                    'search_path' => 'public',
                    'sslmode' => $sslmode,
                ],
            ]);
        }

        DB::purge($targetConnection);

        $previousDefault = DB::getDefaultConnection();

        try {
            // 1. Run all Laravel migrations on the target PostgreSQL database
            $exitCode = Artisan::call('migrate', [
                '--database' => $targetConnection,
                '--force' => true,
            ]);

            if ($exitCode !== 0) {
                throw new \RuntimeException('Migration failed on target PostgreSQL database: '.Artisan::output());
            }

            // 2. Temporarily point Eloquent default connection to target DB for seeding & state sync
            DB::setDefaultConnection($targetConnection);

            (new RbacSeeder)->run();
            (new IntegrationSeeder($this->integrations))->run($this->integrations);
            (new AISeeder)->run();
            (new CreativeBriefTemplateSeeder)->run();

            // Preserve current actor account + roles
            $targetUser = User::query()->updateOrCreate(
                ['email' => $actor->email],
                [
                    'name' => $actor->name,
                    'password' => $actor->password,
                    'is_active' => $actor->is_active,
                    'email_verified_at' => $actor->email_verified_at ?? now(),
                ]
            );

            $roleIds = Role::query()->whereIn('name', $actorRoles ?: ['admin'])->pluck('id')->all();
            if ($roleIds !== []) {
                $targetUser->roles()->sync($roleIds);
            }

            // Preserve integration settings & encrypted credentials (including PostgreSQL itself)
            foreach ($existingIntegrations as $srcIntegration) {
                $dstIntegration = Integration::query()->where('provider', $srcIntegration->provider)->first();
                if (! $dstIntegration) {
                    continue;
                }

                $dstIntegration->update([
                    'status' => $srcIntegration->status,
                    'settings' => $srcIntegration->settings,
                    'last_connected_at' => $srcIntegration->last_connected_at,
                    'last_tested_at' => $srcIntegration->last_tested_at,
                    'last_error' => $srcIntegration->last_error,
                    'is_enabled' => $srcIntegration->is_enabled,
                    'updated_by' => $targetUser->id,
                ]);

                if ($srcIntegration->credential) {
                    $payload = $this->vault->getDecryptedSecrets($srcIntegration);
                    IntegrationCredential::query()->updateOrCreate(
                        ['integration_id' => $dstIntegration->id],
                        [
                            'encrypted_payload' => $payload,
                            'secret_fingerprints' => $srcIntegration->credential->secret_fingerprints,
                            'token_expires_at' => $srcIntegration->credential->token_expires_at,
                            'rotated_at' => $srcIntegration->credential->rotated_at ?? now(),
                            'updated_by' => $targetUser->id,
                        ]
                    );
                }
            }

            // Preserve Global AI settings and channel overrides
            if ($existingGlobalAi) {
                $dstGlobal = AIGlobalSetting::query()->first();
                $dstGlobal?->update($existingGlobalAi->only([
                    'default_provider',
                    'default_model',
                    'default_system_instructions',
                    'default_personality',
                    'default_tone',
                    'default_response_behaviour',
                    'default_temperature',
                    'default_max_tokens',
                    'default_language',
                    'default_response_length',
                    'default_safety_instructions',
                    'default_fallback_behaviour',
                ]));
            }

            foreach ($existingAgents as $srcAgent) {
                AIAgent::query()->where('channel', $srcAgent->channel)->update($srcAgent->only([
                    'name',
                    'description',
                    'is_enabled',
                    'system_prompt',
                    'personality',
                    'tone',
                    'instructions',
                    'additional_instructions',
                    'model',
                    'response_behaviour',
                    'language',
                    'response_length',
                    'temperature',
                    'max_tokens',
                    'safety_instructions',
                    'fallback_behaviour',
                ]));
            }

            // Preserve current session row so the admin stays signed in seamlessly after switch
            if ($sessionRow && Schema::connection($targetConnection)->hasTable('sessions')) {
                DB::connection($targetConnection)->table('sessions')->updateOrInsert(
                    ['id' => $sessionRow->id],
                    [
                        'user_id' => $targetUser->id,
                        'ip_address' => $sessionRow->ip_address,
                        'user_agent' => $sessionRow->user_agent,
                        'payload' => $sessionRow->payload,
                        'last_activity' => $sessionRow->last_activity,
                    ]
                );
            }

            $this->auditLogger->log(
                action: 'integrations.postgresql_provisioned',
                module: 'integrations',
                summary: "Initialized system tables on PostgreSQL ({$database}@{$host}:{$port}).",
                metadata: [
                    'host' => $host,
                    'port' => $port,
                    'database' => $database,
                    'switched_primary' => $switchPrimary,
                ],
                userId: $targetUser->id,
            );
        } finally {
            DB::setDefaultConnection($previousDefault);
        }

        if ($switchPrimary) {
            $envPath = $envFilePath ?? base_path('.env');
            if ($envFilePath !== null || ! app()->environment('testing')) {
                $this->updateEnvDatabaseConfig($envPath, [
                    'DB_CONNECTION' => 'pgsql',
                    'DB_HOST' => $host,
                    'DB_PORT' => (string) $port,
                    'DB_DATABASE' => $database,
                    'DB_USERNAME' => $username,
                    'DB_PASSWORD' => $password,
                    'DB_SSLMODE' => $sslmode,
                ]);
            }

            if (! app()->environment('testing')) {
                Artisan::call('config:clear');
                Artisan::call('queue:restart');
            }
        }

        return [
            'tables_migrated' => true,
            'switched_primary' => $switchPrimary,
            'database' => $database,
            'host' => $host,
        ];
    }

    /**
     * Safely update or append database keys in the target .env file.
     *
     * @param  array<string, string>  $updates
     */
    private function updateEnvDatabaseConfig(string $envPath, array $updates): void
    {
        if (! is_file($envPath)) {
            throw new \RuntimeException('.env file not found for database configuration update.');
        }

        $content = (string) file_get_contents($envPath);

        foreach ($updates as $key => $rawValue) {
            $formatted = $this->formatEnvValue($rawValue);
            $pattern = "/^#?\s*".preg_quote($key, '/').'=.*$/m';

            if (preg_match($pattern, $content)) {
                $replaced = false;
                $content = preg_replace_callback($pattern, function () use ($key, $formatted, &$replaced) {
                    if ($replaced) {
                        return '';
                    }
                    $replaced = true;

                    return "{$key}={$formatted}";
                }, $content) ?? $content;
            } else {
                $content = rtrim($content).PHP_EOL."{$key}={$formatted}".PHP_EOL;
            }
        }

        file_put_contents($envPath, $content);
    }

    private function formatEnvValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/[\s#"\'\\\\]/', $value)) {
            $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

            return "\"{$escaped}\"";
        }

        return $value;
    }
}
