<?php

namespace App\Services\Integrations\Contracts;

use App\Models\Integration;

interface IntegrationDriverInterface
{
    public function provider(): string;

    public function displayName(): string;

    public function description(): string;

    public function category(): string;

    public function webhookPath(): ?string;

    public function supportsOAuth(): bool;

    /**
     * Schema defining non-secret settings and secret fields rendered on the frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    public function schema(): array;

    /**
     * @return array<int, string>
     */
    public function secretKeys(): array;

    /**
     * @return array<int, string>
     */
    public function settingKeys(): array;

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, string>  $secrets
     */
    public function hasMinimumConfiguration(array $settings, array $secrets): bool;

    /**
     * Execute a genuine backend validation request against the external service.
     *
     * @param  array<string, string>  $secrets
     */
    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult;

    /**
     * Optional OAuth 2.0 authorization URL builder.
     *
     * @param  array<string, mixed>  $settings
     */
    public function buildAuthorizationUrl(Integration $integration, string $state, string $codeChallenge, string $redirectUri): ?string;

    /**
     * Optional OAuth 2.0 code exchange handler.
     *
     * @param  array<string, string>  $secrets
     * @return array{access_token: string, refresh_token?: string|null, expires_in?: int|null, account_email?: string|null}
     */
    public function exchangeOAuthCode(Integration $integration, array $secrets, string $code, string $codeVerifier, string $redirectUri): array;
}
