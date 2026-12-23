<?php

namespace App\Services\Integrations\Contracts;

readonly class ConnectionTestResult
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public bool $success,
        public string $message,
        public array $metadata = [],
    ) {}
}
