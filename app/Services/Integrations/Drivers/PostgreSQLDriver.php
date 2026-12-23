<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use PDO;

class PostgreSQLDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'postgresql';
    }

    public function displayName(): string
    {
        return 'External PostgreSQL Connection';
    }

    public function description(): string
    {
        return 'Optional external PostgreSQL connection managed securely on the backend with host safety checks.';
    }

    public function category(): string
    {
        return 'database';
    }

    public function schema(): array
    {
        return [
            ['key' => 'host', 'label' => 'PostgreSQL Host', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'db.example.com'],
            ['key' => 'port', 'label' => 'Port', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => '5432'],
            ['key' => 'database', 'label' => 'Database Name', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'analytics_db'],
            ['key' => 'username', 'label' => 'Username', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'readonly_user'],
            ['key' => 'password', 'label' => 'Password', 'type' => 'password', 'secret' => true, 'required' => true, 'placeholder' => 'Database password'],
            [
                'key' => 'sslmode',
                'label' => 'SSL Mode',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'require', 'label' => 'require'],
                    ['value' => 'verify-full', 'label' => 'verify-full'],
                    ['value' => 'prefer', 'label' => 'prefer'],
                    ['value' => 'disable', 'label' => 'disable'],
                ],
            ],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $settings = $integration->settings ?? [];
        $host = trim((string) ($settings['host'] ?? ''));
        $port = (int) ($settings['port'] ?? 5432);
        $database = trim((string) ($settings['database'] ?? ''));
        $username = trim((string) ($settings['username'] ?? ''));
        $password = (string) ($secrets['password'] ?? '');
        $sslmode = (string) ($settings['sslmode'] ?? 'prefer');

        if ($host === '' || $database === '' || $username === '' || $password === '') {
            return new ConnectionTestResult(false, 'Host, database, username, and password are required.');
        }

        if ($this->isBlockedHost($host)) {
            return new ConnectionTestResult(false, 'Host is blocked by security policy (cloud metadata / restricted link-local address).');
        }

        if (! in_array('pgsql', PDO::getAvailableDrivers(), true)) {
            return new ConnectionTestResult(false, 'PHP pdo_pgsql driver is not available in this runtime.');
        }

        try {
            $dsn = "pgsql:host={$host};port={$port};dbname={$database};sslmode={$sslmode};connect_timeout=5";
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $pdo->query('SELECT 1');

            return new ConnectionTestResult(true, "PostgreSQL connection to {$database}@{$host}:{$port} verified.");
        } catch (\Throwable $e) {
            return new ConnectionTestResult(false, 'PostgreSQL connection failed: '.$e->getMessage());
        }
    }

    private function isBlockedHost(string $host): bool
    {
        $lower = strtolower($host);
        if (in_array($lower, ['169.254.169.254', 'metadata.google.internal', 'fd00:ec2::254'], true)) {
            return true;
        }

        if (app()->isLocal() && in_array($lower, ['127.0.0.1', '::1', 'localhost'], true)) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_RES_RANGE
            ) || str_starts_with($host, '169.254.');
        }

        return false;
    }
}
