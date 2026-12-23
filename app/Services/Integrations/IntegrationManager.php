<?php

namespace App\Services\Integrations;

use App\Events\IntegrationStatusUpdated;
use App\Models\Integration;
use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use App\Services\Security\AuditLogger;

class IntegrationManager
{
    public function __construct(
        private readonly IntegrationRegistry $registry,
        private readonly SecretVaultService $vault,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function ensureSeeded(): void
    {
        foreach ($this->registry->all() as $driver) {
            Integration::query()->firstOrCreate(
                ['provider' => $driver->provider()],
                [
                    'display_name' => $driver->displayName(),
                    'description' => $driver->description(),
                    'category' => $driver->category(),
                    'status' => Integration::STATUS_NOT_CONNECTED,
                    'settings' => [],
                    'webhook_path' => $driver->webhookPath(),
                    'is_enabled' => true,
                ]
            );
        }
    }

    /**
     * Build UI-safe integration summaries (never includes raw encrypted secrets).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForUi(): array
    {
        $this->ensureSeeded();

        $integrations = Integration::query()
            ->with('credential')
            ->get()
            ->keyBy('provider');

        $rows = [];
        foreach ($this->registry->all() as $provider => $driver) {
            /** @var Integration $integration */
            $integration = $integrations->get($provider);
            $fingerprints = $integration->credential?->secret_fingerprints ?? [];

            $rows[] = [
                'id' => $integration->id,
                'provider' => $provider,
                'display_name' => $integration->display_name,
                'description' => $integration->description,
                'category' => $integration->category,
                'status' => $integration->status,
                'is_enabled' => $integration->is_enabled,
                'supports_oauth' => $driver->supportsOAuth(),
                'webhook_url' => $driver->webhookPath() ? url($driver->webhookPath()) : null,
                'oauth_redirect_url' => $driver->supportsOAuth() ? url("/settings/integrations/{$provider}/oauth/callback") : null,
                'schema' => $driver->schema(),
                'settings' => $integration->settings ?? [],
                'secret_fingerprints' => $fingerprints,
                'last_connected_at' => $integration->last_connected_at?->toIso8601String(),
                'last_tested_at' => $integration->last_tested_at?->toIso8601String(),
                'last_error' => $integration->last_error,
                'rotated_at' => $integration->credential?->rotated_at?->toIso8601String(),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $settingsInput
     * @param  array<string, mixed>  $secretsInput
     */
    public function saveConfiguration(
        string $provider,
        array $settingsInput,
        array $secretsInput,
        ?int $userId = null,
    ): Integration {
        $driver = $this->registry->get($provider);
        $integration = Integration::query()->where('provider', $provider)->firstOrFail();

        $allowedSettings = $driver->settingKeys();
        $cleanSettings = $integration->settings ?? [];
        foreach ($allowedSettings as $key) {
            if (array_key_exists($key, $settingsInput)) {
                $cleanSettings[$key] = $settingsInput[$key];
            }
        }

        $credential = $this->vault->storeSecrets(
            integration: $integration,
            incomingSecrets: $secretsInput,
            allowedSecretKeys: $driver->secretKeys(),
            userId: $userId,
        );

        $secrets = $this->vault->getDecryptedSecrets($integration->fresh('credential'));
        $hasMinConfig = $driver->hasMinimumConfiguration($cleanSettings, $secrets);

        $nextStatus = Integration::STATUS_CONFIGURATION_REQUIRED;
        if (! $integration->is_enabled) {
            $nextStatus = Integration::STATUS_DISABLED;
        } elseif ($hasMinConfig) {
            $isOAuthEmail = $provider === 'email' && (($cleanSettings['provider_type'] ?? 'gmail_oauth') !== 'imap_smtp');
            $nextStatus = ($isOAuthEmail && empty($secrets['access_token']))
                ? Integration::STATUS_PENDING_AUTHORIZATION
                : Integration::STATUS_CONFIGURATION_REQUIRED;
        }

        $integration->update([
            'settings' => $cleanSettings,
            'status' => $nextStatus,
            'last_error' => null,
            'updated_by' => $userId,
        ]);

        $this->auditLogger->log(
            action: 'integrations.configured',
            module: 'integrations',
            summary: "Updated configuration for {$integration->display_name}.",
            auditable: $integration,
            metadata: [
                'provider' => $provider,
                'status' => $nextStatus,
                'rotated_at' => $credential->rotated_at?->toIso8601String(),
            ],
            userId: $userId,
        );

        $this->broadcastStatus($integration);

        return $integration;
    }

    public function testConnection(string $provider, ?int $userId = null): ConnectionTestResult
    {
        $driver = $this->registry->get($provider);
        $integration = Integration::query()->with('credential')->where('provider', $provider)->firstOrFail();
        $secrets = $this->vault->getDecryptedSecrets($integration);

        if (! $integration->is_enabled) {
            return new ConnectionTestResult(false, 'Integration is currently disabled. Enable it before testing.');
        }

        try {
            $result = $driver->testConnection($integration, $secrets);
        } catch (\Throwable $e) {
            $sanitized = $this->vault->sanitizeErrorMessage($e->getMessage(), $secrets);
            $result = new ConnectionTestResult(false, $sanitized);
        }

        $sanitizedMessage = $this->vault->sanitizeErrorMessage($result->message, $secrets);

        $integration->update([
            'status' => $result->success ? Integration::STATUS_CONNECTED : Integration::STATUS_CONNECTION_FAILED,
            'last_tested_at' => now(),
            'last_connected_at' => $result->success ? now() : $integration->last_connected_at,
            'last_error' => $result->success ? null : $sanitizedMessage,
            'updated_by' => $userId,
        ]);

        $this->auditLogger->log(
            action: $result->success ? 'integrations.test_passed' : 'integrations.test_failed',
            module: 'integrations',
            summary: "{$integration->display_name} connection test ".($result->success ? 'passed' : 'failed').'.',
            auditable: $integration,
            metadata: ['provider' => $provider, 'success' => $result->success],
            userId: $userId,
        );

        $this->broadcastStatus($integration->fresh());

        return new ConnectionTestResult($result->success, $sanitizedMessage, $result->metadata);
    }

    public function disconnect(string $provider, ?int $userId = null): Integration
    {
        $integration = Integration::query()->where('provider', $provider)->firstOrFail();

        $integration->credential()?->delete();
        $integration->oauthStates()->delete();
        $integration->update([
            'status' => Integration::STATUS_NOT_CONNECTED,
            'last_error' => null,
            'updated_by' => $userId,
        ]);

        $this->auditLogger->log(
            action: 'integrations.disconnected',
            module: 'integrations',
            summary: "Disconnected {$integration->display_name} and purged stored credentials.",
            auditable: $integration,
            metadata: ['provider' => $provider],
            userId: $userId,
        );

        $this->broadcastStatus($integration->fresh());

        return $integration;
    }

    public function toggleEnabled(string $provider, ?int $userId = null): Integration
    {
        $integration = Integration::query()->with('credential')->where('provider', $provider)->firstOrFail();
        $nextEnabled = ! $integration->is_enabled;

        $nextStatus = $nextEnabled
            ? ($integration->credential ? Integration::STATUS_CONFIGURATION_REQUIRED : Integration::STATUS_NOT_CONNECTED)
            : Integration::STATUS_DISABLED;

        $integration->update([
            'is_enabled' => $nextEnabled,
            'status' => $nextStatus,
            'updated_by' => $userId,
        ]);

        $this->auditLogger->log(
            action: $nextEnabled ? 'integrations.enabled' : 'integrations.disabled',
            module: 'integrations',
            summary: ($nextEnabled ? 'Enabled' : 'Disabled')." {$integration->display_name}.",
            auditable: $integration,
            metadata: ['provider' => $provider, 'is_enabled' => $nextEnabled],
            userId: $userId,
        );

        $this->broadcastStatus($integration->fresh());

        return $integration;
    }

    /**
     * Helper for downstream modules/services to fetch active decrypted credentials safely on the backend.
     *
     * @return array{integration: Integration, secrets: array<string, string>}
     */
    public function getActiveCredentials(string $provider): array
    {
        $integration = Integration::query()->with('credential')->where('provider', $provider)->firstOrFail();

        return [
            'integration' => $integration,
            'secrets' => $this->vault->getDecryptedSecrets($integration),
        ];
    }

    private function broadcastStatus(Integration $integration): void
    {
        broadcast(new IntegrationStatusUpdated(
            provider: $integration->provider,
            status: $integration->status,
            lastConnectedAt: $integration->last_connected_at?->toIso8601String(),
            lastError: $integration->last_error,
        ));
    }
}
