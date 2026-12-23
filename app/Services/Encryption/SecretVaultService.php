<?php

namespace App\Services\Encryption;

use App\Models\Integration;
use App\Models\IntegrationCredential;

class SecretVaultService
{
    /**
     * Merge incoming secret inputs with any previously stored encrypted secrets.
     * Blank values keep the existing stored secret so rotating one field does not wipe others.
     *
     * @param  array<string, mixed>  $incomingSecrets
     * @param  array<int, string>  $allowedSecretKeys
     */
    public function storeSecrets(
        Integration $integration,
        array $incomingSecrets,
        array $allowedSecretKeys,
        ?int $userId = null,
        ?\DateTimeInterface $tokenExpiresAt = null,
    ): IntegrationCredential {
        $existing = $integration->credential;
        $currentPayload = $existing?->encrypted_payload ?? [];
        $updatedPayload = is_array($currentPayload) ? $currentPayload : [];
        $rotated = false;

        foreach ($allowedSecretKeys as $key) {
            if (! array_key_exists($key, $incomingSecrets)) {
                continue;
            }

            $value = $incomingSecrets[$key];
            if ($value === null || $value === '' || $this->isMaskPlaceholder((string) $value)) {
                continue;
            }

            $updatedPayload[$key] = (string) $value;
            $rotated = true;
        }

        $fingerprints = $this->buildFingerprints($updatedPayload);

        return IntegrationCredential::query()->updateOrCreate(
            ['integration_id' => $integration->id],
            [
                'encrypted_payload' => $updatedPayload,
                'secret_fingerprints' => $fingerprints,
                'token_expires_at' => $tokenExpiresAt ?? $existing?->token_expires_at,
                'rotated_at' => $rotated ? now() : ($existing?->rotated_at ?? now()),
                'updated_by' => $userId,
            ]
        );
    }

    /**
     * Retrieve decrypted secrets strictly for authorized backend services.
     *
     * @return array<string, string>
     */
    public function getDecryptedSecrets(Integration $integration): array
    {
        $payload = $integration->credential?->encrypted_payload;

        return is_array($payload) ? $payload : [];
    }

    /**
     * Generate UI-safe masked fingerprints without returning raw secret values.
     *
     * @param  array<string, mixed>  $secrets
     * @return array<string, array{configured: bool, masked: string}>
     */
    public function buildFingerprints(array $secrets): array
    {
        $fingerprints = [];

        foreach ($secrets as $key => $value) {
            $str = (string) $value;
            if ($str === '') {
                continue;
            }

            $fingerprints[$key] = [
                'configured' => true,
                'masked' => $this->maskValue($str),
            ];
        }

        return $fingerprints;
    }

    public function maskValue(string $secret): string
    {
        $length = mb_strlen($secret);
        if ($length <= 8) {
            return '••••••••••••';
        }

        return '••••••••••••'.mb_substr($secret, -4);
    }

    /**
     * Strip any known secret strings or bearer tokens from diagnostic messages.
     *
     * @param  array<string, string>  $secrets
     */
    public function sanitizeErrorMessage(string $message, array $secrets = []): string
    {
        $clean = $message;

        foreach ($secrets as $secret) {
            if ($secret !== '' && strlen($secret) >= 4) {
                $clean = str_replace($secret, '[REDACTED]', $clean);
            }
        }

        $clean = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $clean) ?? $clean;
        $clean = preg_replace('/sk-[A-Za-z0-9\-_]{10,}/', '[REDACTED]', $clean) ?? $clean;

        return mb_substr($clean, 0, 500);
    }

    private function isMaskPlaceholder(string $value): bool
    {
        return str_starts_with($value, '••••');
    }
}
