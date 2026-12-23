<?php

namespace App\Services\Integrations;

use App\Events\IntegrationStatusUpdated;
use App\Models\Integration;
use App\Models\IntegrationOAuthState;
use App\Services\Encryption\SecretVaultService;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Str;

class OAuthManager
{
    public function __construct(
        private readonly IntegrationRegistry $registry,
        private readonly SecretVaultService $vault,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function initiateAuthorization(string $provider, int $userId): string
    {
        $driver = $this->registry->get($provider);
        if (! $driver->supportsOAuth()) {
            throw new \RuntimeException("{$driver->displayName()} does not support OAuth authorization.");
        }

        $integration = Integration::query()->where('provider', $provider)->firstOrFail();

        $state = Str::random(64);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $redirectUri = url("/settings/integrations/{$provider}/oauth/callback");

        $authUrl = $driver->buildAuthorizationUrl($integration, $state, $codeChallenge, $redirectUri);
        if (! $authUrl) {
            throw new \RuntimeException('Configure OAuth Client ID and Client Secret before initiating authorization.');
        }

        IntegrationOAuthState::query()->create([
            'integration_id' => $integration->id,
            'user_id' => $userId,
            'state' => hash('sha256', $state),
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $redirectUri,
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
        ]);

        $integration->update([
            'status' => Integration::STATUS_PENDING_AUTHORIZATION,
            'updated_by' => $userId,
        ]);

        $this->auditLogger->log(
            action: 'integrations.oauth_started',
            module: 'integrations',
            summary: "Initiated OAuth authorization for {$integration->display_name}.",
            auditable: $integration,
            userId: $userId,
        );

        return $authUrl;
    }

    public function handleCallback(string $provider, string $state, string $code, int $userId): Integration
    {
        $driver = $this->registry->get($provider);
        $integration = Integration::query()->with('credential')->where('provider', $provider)->firstOrFail();

        $oauthRecord = IntegrationOAuthState::query()
            ->where('integration_id', $integration->id)
            ->where('user_id', $userId)
            ->where('state', hash('sha256', $state))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $oauthRecord) {
            $integration->update([
                'status' => Integration::STATUS_CONNECTION_FAILED,
                'last_error' => 'Invalid or expired OAuth state parameter.',
            ]);

            throw new \RuntimeException('Invalid or expired OAuth state parameter.');
        }

        $oauthRecord->update(['used_at' => now()]);

        $existingSecrets = $this->vault->getDecryptedSecrets($integration);
        $tokens = $driver->exchangeOAuthCode(
            integration: $integration,
            secrets: $existingSecrets,
            code: $code,
            codeVerifier: $oauthRecord->code_verifier,
            redirectUri: $oauthRecord->redirect_uri,
        );

        $expiresAt = ! empty($tokens['expires_in']) ? now()->addSeconds((int) $tokens['expires_in']) : null;

        $this->vault->storeSecrets(
            integration: $integration,
            incomingSecrets: array_filter([
                'access_token' => $tokens['access_token'] ?? null,
                'refresh_token' => $tokens['refresh_token'] ?? null,
            ]),
            allowedSecretKeys: ['access_token', 'refresh_token'],
            userId: $userId,
            tokenExpiresAt: $expiresAt,
        );

        $fresh = $integration->fresh('credential');
        $testResult = $driver->testConnection($fresh, $this->vault->getDecryptedSecrets($fresh));

        $fresh->update([
            'status' => $testResult->success ? Integration::STATUS_CONNECTED : Integration::STATUS_CONNECTION_FAILED,
            'last_tested_at' => now(),
            'last_connected_at' => $testResult->success ? now() : $fresh->last_connected_at,
            'last_error' => $testResult->success ? null : $this->vault->sanitizeErrorMessage($testResult->message),
            'updated_by' => $userId,
        ]);

        $this->auditLogger->log(
            action: $testResult->success ? 'integrations.oauth_connected' : 'integrations.oauth_failed',
            module: 'integrations',
            summary: "Completed OAuth callback for {$fresh->display_name}.",
            auditable: $fresh,
            metadata: ['success' => $testResult->success],
            userId: $userId,
        );

        broadcast(new IntegrationStatusUpdated(
            provider: $fresh->provider,
            status: $fresh->status,
            lastConnectedAt: $fresh->last_connected_at?->toIso8601String(),
            lastError: $fresh->last_error,
        ));

        return $fresh;
    }
}
