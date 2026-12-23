<?php

namespace App\Services\Knowledge;

use App\Models\AIGlobalSetting;
use App\Models\KnowledgeDocument;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;

class KnowledgeEmbeddingService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly KnowledgePostgresService $pg,
    ) {}

    /**
     * @param  array<int, array{index: int, content: string, token_count: int}>  $chunks
     */
    public function storeDocumentChunks(KnowledgeDocument $document, array $chunks): int
    {
        if ($chunks === []) {
            return 0;
        }

        $pdo = $this->pg->pdo();
        $this->pg->ensureVectorSchema($pdo);

        $del = $pdo->prepare('DELETE FROM knowledge_chunks WHERE document_id = :doc_id');
        $del->execute(['doc_id' => $document->id]);

        $collectionName = $document->collection_name ?: 'default';

        $stmt = $pdo->prepare('
            INSERT INTO knowledge_chunks (document_id, collection_name, chunk_index, content, token_count, metadata, embedding, created_at)
            VALUES (:document_id, :collection_name, :chunk_index, :content, :token_count, :metadata, :embedding::vector, NOW())
        ');

        $stored = 0;
        foreach ($chunks as $chunk) {
            $vector = $this->embed($chunk['content']);
            $vectorLiteral = '['.implode(',', $vector).']';

            $stmt->execute([
                'document_id' => $document->id,
                'collection_name' => $collectionName,
                'chunk_index' => $chunk['index'],
                'content' => $chunk['content'],
                'token_count' => $chunk['token_count'],
                'metadata' => json_encode([
                    'title' => $document->title,
                    'collection' => $collectionName,
                    'filename' => $document->original_filename,
                    'extension' => $document->extension,
                ], JSON_UNESCAPED_UNICODE),
                'embedding' => $vectorLiteral,
            ]);
            $stored++;
        }

        return $stored;
    }

    public function deleteDocumentChunks(int $documentId): void
    {
        $pdo = $this->pg->pdo();
        $exists = (bool) $pdo->query("SELECT to_regclass('public.knowledge_chunks')")->fetchColumn();
        if (! $exists) {
            return;
        }

        $stmt = $pdo->prepare('DELETE FROM knowledge_chunks WHERE document_id = :doc_id');
        $stmt->execute(['doc_id' => $documentId]);
    }

    public function deleteChunk(int $chunkId): void
    {
        $pdo = $this->pg->pdo();
        $exists = (bool) $pdo->query("SELECT to_regclass('public.knowledge_chunks')")->fetchColumn();
        if (! $exists) {
            return;
        }

        $stmt = $pdo->prepare('DELETE FROM knowledge_chunks WHERE id = :id');
        $stmt->execute(['id' => $chunkId]);
    }

    public function clearVectors(?string $collection = null): void
    {
        $pdo = $this->pg->pdo();
        $exists = (bool) $pdo->query("SELECT to_regclass('public.knowledge_chunks')")->fetchColumn();
        if (! $exists) {
            return;
        }

        if ($collection !== null && $collection !== '' && $collection !== 'ALL') {
            $stmt = $pdo->prepare('DELETE FROM knowledge_chunks WHERE collection_name = :collection');
            $stmt->execute(['collection' => $collection]);

            return;
        }

        $pdo->exec('TRUNCATE TABLE knowledge_chunks RESTART IDENTITY');
    }

    /**
     * @return array{total_chunks: int, total_tokens: int, documents_indexed: int, dimensions: int}
     */
    public function stats(?string $collection = null): array
    {
        $pdo = $this->pg->pdo();
        $exists = (bool) $pdo->query("SELECT to_regclass('public.knowledge_chunks')")->fetchColumn();
        if (! $exists) {
            return [
                'total_chunks' => 0,
                'total_tokens' => 0,
                'documents_indexed' => 0,
                'dimensions' => KnowledgePostgresService::VECTOR_DIMENSIONS,
            ];
        }

        $sql = '
            SELECT
                COUNT(*)::int AS total_chunks,
                COALESCE(SUM(token_count), 0)::int AS total_tokens,
                COUNT(DISTINCT document_id)::int AS documents_indexed
            FROM knowledge_chunks
        ';
        $params = [];
        if ($collection !== null && $collection !== '' && $collection !== 'ALL') {
            $sql .= ' WHERE collection_name = :collection';
            $params['collection'] = $collection;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return [
            'total_chunks' => (int) ($row['total_chunks'] ?? 0),
            'total_tokens' => (int) ($row['total_tokens'] ?? 0),
            'documents_indexed' => (int) ($row['documents_indexed'] ?? 0),
            'dimensions' => KnowledgePostgresService::VECTOR_DIMENSIONS,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listChunks(?int $documentId = null, int $limit = 40, ?string $collection = null): array
    {
        $pdo = $this->pg->pdo();
        $exists = (bool) $pdo->query("SELECT to_regclass('public.knowledge_chunks')")->fetchColumn();
        if (! $exists) {
            return [];
        }

        $sql = '
            SELECT id, document_id, collection_name, chunk_index, content, token_count, metadata, created_at
            FROM knowledge_chunks
        ';
        $conditions = [];
        $params = [];
        if ($documentId !== null) {
            $conditions[] = 'document_id = :document_id';
            $params['document_id'] = $documentId;
        }
        if ($collection !== null && $collection !== '' && $collection !== 'ALL') {
            $conditions[] = 'collection_name = :collection';
            $params['collection'] = $collection;
        }
        if ($conditions !== []) {
            $sql .= ' WHERE '.implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY id DESC LIMIT '.max(1, min($limit, 100));

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(function (array $row): array {
            $meta = is_string($row['metadata']) ? json_decode($row['metadata'], true) : $row['metadata'];

            return [
                'id' => (int) $row['id'],
                'document_id' => (int) $row['document_id'],
                'collection_name' => (string) ($row['collection_name'] ?? 'default'),
                'chunk_index' => (int) $row['chunk_index'],
                'content' => (string) $row['content'],
                'token_count' => (int) $row['token_count'],
                'metadata' => is_array($meta) ? $meta : [],
                'created_at' => $row['created_at'],
            ];
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 6, ?string $collection = null): array
    {
        $pdo = $this->pg->pdo();
        $this->pg->ensureVectorSchema($pdo);

        $vector = $this->embed($query);
        $vectorLiteral = '['.implode(',', $vector).']';

        $where = '';
        if ($collection !== null && $collection !== '' && $collection !== 'ALL') {
            $where = 'WHERE collection_name = :collection';
        }

        $stmt = $pdo->prepare("
            SELECT
                id,
                document_id,
                collection_name,
                chunk_index,
                content,
                token_count,
                metadata,
                ROUND((1 - (embedding <=> :query_vec::vector))::numeric, 4) AS similarity
            FROM knowledge_chunks
            {$where}
            ORDER BY embedding <=> :query_vec::vector
            LIMIT :lim
        ");
        $stmt->bindValue('query_vec', $vectorLiteral);
        if ($where !== '') {
            $stmt->bindValue('collection', $collection);
        }
        $stmt->bindValue('lim', max(1, min($limit, 20)), \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(function (array $row): array {
            $meta = is_string($row['metadata']) ? json_decode($row['metadata'], true) : $row['metadata'];

            return [
                'id' => (int) $row['id'],
                'document_id' => (int) $row['document_id'],
                'collection_name' => (string) ($row['collection_name'] ?? 'default'),
                'chunk_index' => (int) $row['chunk_index'],
                'content' => (string) $row['content'],
                'token_count' => (int) $row['token_count'],
                'metadata' => is_array($meta) ? $meta : [],
                'similarity' => (float) $row['similarity'],
            ];
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Generate a normalized embedding vector using the dedicated Knowledge AI integration
     * (falling back to Global Default / active AI providers if not configured).
     *
     * @return array<int, float>
     */
    public function embed(string $text): array
    {
        $knowledgeCreds = $this->integrations->getActiveCredentials('knowledge_ai');
        $knowledgeSettings = $knowledgeCreds['integration']->settings ?? [];
        $dedicatedProvider = $knowledgeCreds['integration']->is_enabled
            ? ($knowledgeSettings['embedding_provider'] ?? null)
            : null;
        $dedicatedModel = $knowledgeCreds['integration']->is_enabled
            ? ($knowledgeSettings['embedding_model'] ?? null)
            : null;

        if (! empty($dedicatedProvider)) {
            $creds = $this->integrations->getActiveCredentials((string) $dedicatedProvider);
            if (! $creds['integration']->is_enabled || empty($creds['secrets']['api_key'])) {
                throw new \RuntimeException("Selected Knowledge Embedding provider ({$dedicatedProvider}) is not configured or enabled in Settings → Integrations.");
            }

            $model = ! empty($dedicatedModel) ? (string) $dedicatedModel : null;
            $raw = match ($dedicatedProvider) {
                'gemini' => $this->embedWithGemini($text, $creds['integration']->settings ?? [], $creds['secrets'], $model ?? 'text-embedding-004'),
                'openrouter' => $this->embedWithOpenRouter($text, $creds['integration']->settings ?? [], $creds['secrets'], $model ?? 'openai/text-embedding-3-small'),
                default => $this->embedWithOpenAI($text, $creds['integration']->settings ?? [], $creds['secrets'], $model ?? 'text-embedding-3-small'),
            };

            return $this->normalizeDimensions($raw);
        }

        $globalProvider = AIGlobalSetting::query()->first()?->default_provider ?? 'openai';
        $candidates = array_values(array_unique([$globalProvider, 'openai', 'openrouter', 'gemini']));

        foreach ($candidates as $provider) {
            $creds = $this->integrations->getActiveCredentials($provider);
            if (! $creds['integration']->is_enabled || empty($creds['secrets']['api_key'])) {
                continue;
            }

            $raw = match ($provider) {
                'gemini' => $this->embedWithGemini($text, $creds['integration']->settings ?? [], $creds['secrets']),
                'openrouter' => $this->embedWithOpenRouter($text, $creds['integration']->settings ?? [], $creds['secrets']),
                default => $this->embedWithOpenAI($text, $creds['integration']->settings ?? [], $creds['secrets']),
            };

            return $this->normalizeDimensions($raw);
        }

        throw new \RuntimeException('No active AI provider with an API key (OpenAI, OpenRouter, or Gemini) is configured in Settings → Integrations for generating embeddings.');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $secrets
     * @return array<int, float>
     */
    private function embedWithOpenAI(string $text, array $settings, array $secrets, string $model = 'text-embedding-3-small'): array
    {
        $headers = [];
        if (! empty($settings['organization_id'])) {
            $headers['OpenAI-Organization'] = (string) $settings['organization_id'];
        }

        $response = Http::withToken((string) $secrets['api_key'])
            ->withHeaders($headers)
            ->timeout(30)
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => $model,
                'input' => $text,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('OpenAI embeddings failed: HTTP '.$response->status());
        }

        $vec = $response->json('data.0.embedding');
        if (! is_array($vec) || $vec === []) {
            throw new \RuntimeException('OpenAI returned an empty embedding vector.');
        }

        return array_map('floatval', $vec);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $secrets
     * @return array<int, float>
     */
    private function embedWithOpenRouter(string $text, array $settings, array $secrets, string $model = 'openai/text-embedding-3-small'): array
    {
        $headers = [];
        if (! empty($settings['site_url'])) {
            $headers['HTTP-Referer'] = (string) $settings['site_url'];
        }
        if (! empty($settings['app_name'])) {
            $headers['X-Title'] = (string) $settings['app_name'];
        }

        $response = Http::withToken((string) $secrets['api_key'])
            ->withHeaders($headers)
            ->timeout(30)
            ->post('https://openrouter.ai/api/v1/embeddings', [
                'model' => $model,
                'input' => $text,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('OpenRouter embeddings failed: HTTP '.$response->status());
        }

        $vec = $response->json('data.0.embedding');
        if (! is_array($vec) || $vec === []) {
            throw new \RuntimeException('OpenRouter returned an empty embedding vector.');
        }

        return array_map('floatval', $vec);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $secrets
     * @return array<int, float>
     */
    private function embedWithGemini(string $text, array $settings, array $secrets, string $model = 'text-embedding-004'): array
    {
        $host = rtrim((string) ($settings['host'] ?? 'https://generativelanguage.googleapis.com'), '/');
        $cleanModel = str_starts_with($model, 'models/') ? substr($model, 7) : $model;
        $response = Http::withHeaders([
            'x-goog-api-key' => (string) $secrets['api_key'],
        ])->timeout(30)->post("{$host}/v1beta/models/{$cleanModel}:embedContent", [
            'model' => "models/{$cleanModel}",
            'content' => ['parts' => [['text' => $text]]],
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Gemini embeddings failed: HTTP '.$response->status());
        }

        $vec = $response->json('embedding.values');
        if (! is_array($vec) || $vec === []) {
            throw new \RuntimeException('Gemini returned an empty embedding vector.');
        }

        return array_map('floatval', $vec);
    }

    /**
     * @param  array<int, float>  $vector
     * @return array<int, float>
     */
    private function normalizeDimensions(array $vector): array
    {
        $target = KnowledgePostgresService::VECTOR_DIMENSIONS;
        $count = count($vector);
        if ($count === $target) {
            return $vector;
        }
        if ($count > $target) {
            return array_slice($vector, 0, $target);
        }

        return array_merge($vector, array_fill(0, $target - $count, 0.0));
    }
}
