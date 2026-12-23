<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * Keys whose values must always be redacted before persisting logs.
     *
     * @var array<int, string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'secret',
        'client_secret',
        'app_secret',
        'api_key',
        'openai_api_key',
        'access_token',
        'refresh_token',
        'page_access_token',
        'bot_token',
        'verify_token',
        'webhook_secret',
        'webhook_secret_token',
        'token',
        'code_verifier',
        'authorization',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        string $module,
        string $summary,
        ?Model $auditable = null,
        array $metadata = [],
        ?int $userId = null,
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? (app()->bound('request') ? request() : null);
        $resolvedUserId = $userId ?? auth()->id();

        return AuditLog::query()->create([
            'user_id' => $resolvedUserId,
            'action' => $action,
            'module' => $module,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'summary' => $summary,
            'metadata' => $this->redact($metadata),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Recursively redact any sensitive credential keys.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function redact(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if ($this->isSensitiveKey($normalizedKey)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->redact($value);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $normalizedKey): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if ($normalizedKey === $sensitive || str_contains($normalizedKey, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
