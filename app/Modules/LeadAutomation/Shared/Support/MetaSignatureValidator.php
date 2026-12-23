<?php

namespace App\Modules\LeadAutomation\Shared\Support;

class MetaSignatureValidator
{
    public static function verify(string $rawBody, ?string $signatureHeader, string $appSecret): bool
    {
        if ($appSecret === '' || ! $signatureHeader || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $appSecret);

        return hash_equals($expected, $signatureHeader);
    }
}
