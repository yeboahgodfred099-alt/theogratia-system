<?php

namespace App\Services\Knowledge;

use App\Services\Integrations\IntegrationManager;
use PDO;

class KnowledgePostgresService
{
    public const GRAPH_NAME = 'theogratia_knowledge';

    public const VECTOR_DIMENSIONS = 1536;

    public function __construct(
        private readonly IntegrationManager $integrations,
    ) {}

    /**
     * Inspect the PostgreSQL integration connection and extension readiness.
     *
     * @return array{
     *     configured: bool,
     *     connected: bool,
     *     host: string|null,
     *     port: string|null,
     *     database: string|null,
     *     pgvector_available: bool,
     *     pgvector_installed: bool,
     *     age_available: bool,
     *     age_installed: bool,
     *     error: string|null
     * }
     */
    public function status(): array
    {
        $status = [
            'configured' => false,
            'connected' => false,
            'host' => null,
            'port' => null,
            'database' => null,
            'pgvector_available' => false,
            'pgvector_installed' => false,
            'age_available' => false,
            'age_installed' => false,
            'error' => null,
        ];

        try {
            $config = $this->resolveConnectionConfig();
            $status['configured'] = true;
            $status['host'] = $config['host'];
            $status['port'] = (string) $config['port'];
            $status['database'] = $config['database'];

            $pdo = $this->connectPdo($config);
            $status['connected'] = true;

            $rows = $pdo->query("SELECT name, installed_version FROM pg_available_extensions WHERE name IN ('vector', 'age')")
                ->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                if ($row['name'] === 'vector') {
                    $status['pgvector_available'] = true;
                    $status['pgvector_installed'] = ! empty($row['installed_version']);
                }
                if ($row['name'] === 'age') {
                    $status['age_available'] = true;
                    $status['age_installed'] = ! empty($row['installed_version']);
                }
            }

            if ($status['pgvector_available'] && ! $status['pgvector_installed']) {
                $pdo->exec('CREATE EXTENSION IF NOT EXISTS vector');
                $status['pgvector_installed'] = true;
            }

            if ($status['age_available'] && ! $status['age_installed']) {
                $pdo->exec('CREATE EXTENSION IF NOT EXISTS age');
                $status['age_installed'] = true;
            }
        } catch (\Throwable $e) {
            $status['error'] = $e->getMessage();
        }

        return $status;
    }

    public function pdo(): PDO
    {
        return $this->connectPdo($this->resolveConnectionConfig());
    }

    public function ensureVectorSchema(PDO $pdo): void
    {
        $pdo->exec('CREATE EXTENSION IF NOT EXISTS vector');
        $dim = self::VECTOR_DIMENSIONS;
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS knowledge_chunks (
                id BIGSERIAL PRIMARY KEY,
                document_id BIGINT NOT NULL,
                collection_name VARCHAR(80) NOT NULL DEFAULT 'default',
                chunk_index INTEGER NOT NULL,
                content TEXT NOT NULL,
                token_count INTEGER NOT NULL DEFAULT 0,
                metadata JSONB NOT NULL DEFAULT '{}'::jsonb,
                embedding vector({$dim}) NOT NULL,
                created_at TIMESTAMP NULL DEFAULT NOW()
            )
        ");
        $pdo->exec("ALTER TABLE knowledge_chunks ADD COLUMN IF NOT EXISTS collection_name VARCHAR(80) NOT NULL DEFAULT 'default'");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_knowledge_chunks_document_id ON knowledge_chunks (document_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_knowledge_chunks_collection_name ON knowledge_chunks (collection_name)');
    }

    public function ensureGraphSchema(PDO $pdo, string $graphName = self::GRAPH_NAME): void
    {
        $pdo->exec('CREATE EXTENSION IF NOT EXISTS age');
        $this->prepareAgeSession($pdo);

        $safeGraph = self::sanitizeGraphName($graphName);
        $stmt = $pdo->prepare('SELECT count(*) FROM ag_catalog.ag_graph WHERE name = :name');
        $stmt->execute(['name' => $safeGraph]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("SELECT ag_catalog.create_graph('{$safeGraph}')");
        }
    }

    public static function resolveGraphName(string $collectionName): string
    {
        $trimmed = strtolower(trim($collectionName));
        if ($trimmed === '' || $trimmed === 'default') {
            return self::GRAPH_NAME;
        }

        $slug = preg_replace('/[^a-z0-9]+/', '_', $trimmed) ?: 'custom';
        $slug = trim($slug, '_');

        return substr('kg_'.$slug, 0, 60);
    }

    public static function sanitizeGraphName(string $graphName): string
    {
        $clean = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim($graphName))) ?: self::GRAPH_NAME;

        return substr($clean, 0, 60);
    }

    public function prepareAgeSession(PDO $pdo): void
    {
        $pdo->exec("LOAD 'age'");
        $pdo->exec('SET search_path = ag_catalog, "$user", public');
    }

    /**
     * @return array{host: string, port: int, database: string, username: string, password: string, sslmode: string}
     */
    private function resolveConnectionConfig(): array
    {
        $creds = $this->integrations->getActiveCredentials('postgresql');
        $integration = $creds['integration'];
        $settings = $integration->settings ?? [];
        $secrets = $creds['secrets'] ?? [];

        if (
            $integration->is_enabled
            && ! empty($settings['host'])
            && ! empty($settings['database'])
            && ! empty($settings['username'])
            && ! empty($secrets['password'])
        ) {
            return [
                'host' => (string) $settings['host'],
                'port' => (int) ($settings['port'] ?? 5432),
                'database' => (string) $settings['database'],
                'username' => (string) $settings['username'],
                'password' => (string) $secrets['password'],
                'sslmode' => (string) ($settings['sslmode'] ?? 'prefer'),
            ];
        }

        if (config('database.default') === 'pgsql') {
            $pg = config('database.connections.pgsql');

            return [
                'host' => (string) ($pg['host'] ?? '127.0.0.1'),
                'port' => (int) ($pg['port'] ?? 5432),
                'database' => (string) ($pg['database'] ?? 'theogratia'),
                'username' => (string) ($pg['username'] ?? 'postgres'),
                'password' => (string) ($pg['password'] ?? ''),
                'sslmode' => (string) ($pg['sslmode'] ?? 'prefer'),
            ];
        }

        throw new \RuntimeException('PostgreSQL integration is not configured in Settings → Integrations.');
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string, sslmode: string}  $config
     */
    private function connectPdo(array $config): PDO
    {
        if (! in_array('pgsql', PDO::getAvailableDrivers(), true)) {
            throw new \RuntimeException('PHP pdo_pgsql extension is not installed.');
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=5',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['sslmode']
        );

        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 10,
        ]);
    }
}
