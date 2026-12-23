<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\IntegrationDriverInterface;

abstract class AbstractIntegrationDriver implements IntegrationDriverInterface
{
    public function webhookPath(): ?string
    {
        return null;
    }

    public function supportsOAuth(): bool
    {
        return false;
    }

    public function secretKeys(): array
    {
        return collect($this->schema())
            ->where('secret', true)
            ->pluck('key')
            ->values()
            ->all();
    }

    public function settingKeys(): array
    {
        return collect($this->schema())
            ->where('secret', false)
            ->where('type', '!=', 'url_readonly')
            ->pluck('key')
            ->values()
            ->all();
    }

    public function hasMinimumConfiguration(array $settings, array $secrets): bool
    {
        foreach ($this->schema() as $field) {
            if (! ($field['required'] ?? false)) {
                continue;
            }

            $key = $field['key'];
            $value = ($field['secret'] ?? false) ? ($secrets[$key] ?? null) : ($settings[$key] ?? null);

            if ($value === null || $value === '') {
                return false;
            }
        }

        return true;
    }

    public function buildAuthorizationUrl(Integration $integration, string $state, string $codeChallenge, string $redirectUri): ?string
    {
        return null;
    }

    public function exchangeOAuthCode(Integration $integration, array $secrets, string $code, string $codeVerifier, string $redirectUri): array
    {
        throw new \RuntimeException("{$this->displayName()} does not support OAuth code exchange.");
    }
}
