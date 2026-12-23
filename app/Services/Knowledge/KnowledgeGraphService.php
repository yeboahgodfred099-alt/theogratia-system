<?php

namespace App\Services\Knowledge;

use App\Models\AIGlobalSetting;
use App\Models\KnowledgeDocument;
use App\Services\AI\GeminiClientService;
use App\Services\AI\OpenAIClientService;
use App\Services\AI\OpenRouterClientService;
use App\Services\Integrations\IntegrationManager;
use PDO;

class KnowledgeGraphService
{
    public function __construct(
        private readonly KnowledgePostgresService $pg,
        private readonly IntegrationManager $integrations,
        private readonly OpenAIClientService $openAI,
        private readonly GeminiClientService $gemini,
        private readonly OpenRouterClientService $openRouter,
    ) {}

    /**
     * Extract entities and relationships from a document and store them in Apache AGE.
     *
     * @return array{nodes: int, edges: int}
     */
    public function ingestDocumentGraph(KnowledgeDocument $document, string $text): array
    {
        $graph = KnowledgePostgresService::sanitizeGraphName($document->graph_name ?: KnowledgePostgresService::GRAPH_NAME);
        $pdo = $this->pg->pdo();
        $this->pg->ensureGraphSchema($pdo, $graph);
        $this->deleteDocumentGraph($document->id, $graph, $pdo);

        $extracted = $this->extractEntitiesAndRelations($document, $text);
        $docNodeKey = "doc_{$document->id}";

        $this->mergeNode($pdo, $graph, 'Document', $docNodeKey, $document->title, $document->id, [
            'filename' => $document->original_filename,
            'extension' => $document->extension,
        ]);

        $nodeKeys = [$docNodeKey => true];
        $edgeCount = 0;

        foreach ($extracted['nodes'] as $node) {
            $label = $this->sanitizeLabel((string) ($node['label'] ?? 'Concept'));
            $name = trim((string) ($node['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = $this->nodeKey($label, $name);
            $this->mergeNode($pdo, $graph, $label, $key, $name, $document->id, $node['properties'] ?? []);
            $nodeKeys[$key] = true;

            $this->mergeEdge($pdo, $graph, $docNodeKey, $key, 'MENTIONS', $document->id);
            $edgeCount++;
        }

        foreach ($extracted['edges'] as $edge) {
            $sourceName = trim((string) ($edge['source'] ?? ''));
            $targetName = trim((string) ($edge['target'] ?? ''));
            if ($sourceName === '' || $targetName === '') {
                continue;
            }

            $sourceLabel = $this->sanitizeLabel((string) ($edge['source_label'] ?? 'Concept'));
            $targetLabel = $this->sanitizeLabel((string) ($edge['target_label'] ?? 'Concept'));
            $sourceKey = $this->nodeKey($sourceLabel, $sourceName);
            $targetKey = $this->nodeKey($targetLabel, $targetName);

            if (! isset($nodeKeys[$sourceKey])) {
                $this->mergeNode($pdo, $graph, $sourceLabel, $sourceKey, $sourceName, $document->id);
                $nodeKeys[$sourceKey] = true;
            }
            if (! isset($nodeKeys[$targetKey])) {
                $this->mergeNode($pdo, $graph, $targetLabel, $targetKey, $targetName, $document->id);
                $nodeKeys[$targetKey] = true;
            }

            $relType = $this->sanitizeLabel((string) ($edge['type'] ?? 'RELATED_TO'), true);
            $this->mergeEdge($pdo, $graph, $sourceKey, $targetKey, $relType, $document->id);
            $edgeCount++;
        }

        return [
            'nodes' => count($nodeKeys),
            'edges' => $edgeCount,
        ];
    }

    public function deleteDocumentGraph(int $documentId, string $graphName = KnowledgePostgresService::GRAPH_NAME, ?PDO $existingPdo = null): void
    {
        $pdo = $existingPdo ?? $this->pg->pdo();
        $hasAge = (bool) $pdo->query("SELECT 1 FROM pg_extension WHERE extname = 'age'")->fetchColumn();
        if (! $hasAge) {
            return;
        }

        $this->pg->prepareAgeSession($pdo);
        $graph = KnowledgePostgresService::sanitizeGraphName($graphName);
        $hasGraph = (bool) $pdo->query("SELECT 1 FROM ag_catalog.ag_graph WHERE name = '{$graph}'")->fetchColumn();
        if (! $hasGraph) {
            return;
        }

        $cypher = "MATCH (n {document_id: {$documentId}}) DETACH DELETE n";
        $pdo->exec("SELECT * FROM cypher('{$graph}', \$\$ {$cypher} \$\$) AS (v agtype)");
    }

    public function deleteNode(string $nodeId, string $graphName = KnowledgePostgresService::GRAPH_NAME): void
    {
        if (! ctype_digit($nodeId)) {
            throw new \InvalidArgumentException('Invalid graph node ID.');
        }

        $pdo = $this->pg->pdo();
        $hasAge = (bool) $pdo->query("SELECT 1 FROM pg_extension WHERE extname = 'age'")->fetchColumn();
        if (! $hasAge) {
            return;
        }

        $this->pg->prepareAgeSession($pdo);
        $graph = KnowledgePostgresService::sanitizeGraphName($graphName);
        $hasGraph = (bool) $pdo->query("SELECT 1 FROM ag_catalog.ag_graph WHERE name = '{$graph}'")->fetchColumn();
        if (! $hasGraph) {
            return;
        }

        $cypher = "MATCH (n) WHERE id(n) = {$nodeId} DETACH DELETE n";
        $pdo->exec("SELECT * FROM cypher('{$graph}', \$\$ {$cypher} \$\$) AS (v agtype)");
    }

    public function clearGraph(string $graphName = KnowledgePostgresService::GRAPH_NAME): void
    {
        $pdo = $this->pg->pdo();
        $hasAge = (bool) $pdo->query("SELECT 1 FROM pg_extension WHERE extname = 'age'")->fetchColumn();
        if (! $hasAge) {
            return;
        }

        $this->pg->prepareAgeSession($pdo);
        $graph = KnowledgePostgresService::sanitizeGraphName($graphName);
        $hasGraph = (bool) $pdo->query("SELECT 1 FROM ag_catalog.ag_graph WHERE name = '{$graph}'")->fetchColumn();
        if (! $hasGraph) {
            return;
        }

        $pdo->exec("SELECT * FROM cypher('{$graph}', \$\$ MATCH (n) DETACH DELETE n \$\$) AS (v agtype)");
    }

    public function dropGraph(string $graphName): void
    {
        $pdo = $this->pg->pdo();
        $hasAge = (bool) $pdo->query("SELECT 1 FROM pg_extension WHERE extname = 'age'")->fetchColumn();
        if (! $hasAge) {
            return;
        }

        $this->pg->prepareAgeSession($pdo);
        $graph = KnowledgePostgresService::sanitizeGraphName($graphName);
        $hasGraph = (bool) $pdo->query("SELECT 1 FROM ag_catalog.ag_graph WHERE name = '{$graph}'")->fetchColumn();
        if (! $hasGraph) {
            return;
        }

        $pdo->exec("SELECT ag_catalog.drop_graph('{$graph}', true)");
    }

    /**
     * @return array{nodes: int, edges: int, labels: array<string, int>}
     */
    public function stats(string $graphName = KnowledgePostgresService::GRAPH_NAME): array
    {
        $data = $this->getGraphData(500, $graphName);
        $labels = [];
        foreach ($data['nodes'] as $n) {
            $lbl = $n['label'] ?? 'Concept';
            $labels[$lbl] = ($labels[$lbl] ?? 0) + 1;
        }

        return [
            'nodes' => count($data['nodes']),
            'edges' => count($data['edges']),
            'labels' => $labels,
        ];
    }

    /**
     * Read nodes and edges from Apache AGE for visualization.
     *
     * @return array{
     *     nodes: array<int, array{id: string, label: string, name: string, document_id: int|null, properties: array<string, mixed>}>,
     *     edges: array<int, array{id: string, source: string, target: string, type: string}>
     * }
     */
    public function getGraphData(int $limit = 120, string $graphName = KnowledgePostgresService::GRAPH_NAME): array
    {
        $pdo = $this->pg->pdo();
        $hasAge = (bool) $pdo->query("SELECT 1 FROM pg_extension WHERE extname = 'age'")->fetchColumn();
        if (! $hasAge) {
            return ['nodes' => [], 'edges' => []];
        }

        $this->pg->prepareAgeSession($pdo);
        $graph = KnowledgePostgresService::sanitizeGraphName($graphName);
        $hasGraph = (bool) $pdo->query("SELECT 1 FROM ag_catalog.ag_graph WHERE name = '{$graph}'")->fetchColumn();
        if (! $hasGraph) {
            return ['nodes' => [], 'edges' => []];
        }

        $lim = max(1, min($limit, 500));
        $nodesById = [];
        $edges = [];

        $nodeRows = $pdo->query("SELECT * FROM cypher('{$graph}', \$\$ MATCH (n) RETURN n LIMIT {$lim} \$\$) AS (n agtype)")
            ->fetchAll(PDO::FETCH_COLUMN);

        foreach ($nodeRows as $raw) {
            $parsed = $this->parseAgType((string) $raw);
            if (! is_array($parsed) || ! isset($parsed['id'])) {
                continue;
            }
            $id = (string) $parsed['id'];
            $props = is_array($parsed['properties'] ?? null) ? $parsed['properties'] : [];
            $nodesById[$id] = [
                'id' => $id,
                'label' => (string) ($parsed['label'] ?? 'Concept'),
                'name' => (string) ($props['name'] ?? $props['key'] ?? "Node {$id}"),
                'document_id' => isset($props['document_id']) ? (int) $props['document_id'] : null,
                'properties' => $props,
            ];
        }

        $edgeRows = $pdo->query("SELECT * FROM cypher('{$graph}', \$\$ MATCH ()-[r]->() RETURN r LIMIT {$lim} \$\$) AS (r agtype)")
            ->fetchAll(PDO::FETCH_COLUMN);

        foreach ($edgeRows as $raw) {
            $parsed = $this->parseAgType((string) $raw);
            if (! is_array($parsed) || ! isset($parsed['start_id'], $parsed['end_id'])) {
                continue;
            }
            $source = (string) $parsed['start_id'];
            $target = (string) $parsed['end_id'];
            if (! isset($nodesById[$source]) || ! isset($nodesById[$target])) {
                continue;
            }

            $edges[] = [
                'id' => (string) ($parsed['id'] ?? "{$source}_{$target}"),
                'source' => $source,
                'target' => $target,
                'type' => (string) ($parsed['label'] ?? 'RELATED_TO'),
            ];
        }

        return [
            'nodes' => array_values($nodesById),
            'edges' => $edges,
        ];
    }

    /**
     * @return array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>}
     */
    private function extractEntitiesAndRelations(KnowledgeDocument $document, string $text): array
    {
        $snippet = mb_substr(trim($text), 0, 8000);
        if ($snippet === '') {
            return ['nodes' => [], 'edges' => []];
        }

        $knowledgeCreds = $this->integrations->getActiveCredentials('knowledge_ai');
        $knowledgeSettings = $knowledgeCreds['integration']->settings ?? [];
        $dedicatedProvider = $knowledgeCreds['integration']->is_enabled
            ? ($knowledgeSettings['graph_provider'] ?? null)
            : null;
        $dedicatedModel = $knowledgeCreds['integration']->is_enabled
            ? ($knowledgeSettings['graph_model'] ?? null)
            : null;

        $global = AIGlobalSetting::query()->first();
        $candidates = ! empty($dedicatedProvider)
            ? [(string) $dedicatedProvider]
            : array_values(array_unique([$global?->default_provider ?? 'openai', 'openai', 'openrouter', 'gemini']));

        foreach ($candidates as $provider) {
            $creds = $this->integrations->getActiveCredentials($provider);
            if (! $creds['integration']->is_enabled || empty($creds['secrets']['api_key'])) {
                continue;
            }

            $client = match ($provider) {
                'gemini' => $this->gemini,
                'openrouter' => $this->openRouter,
                default => $this->openAI,
            };

            $model = (! empty($dedicatedProvider) && ! empty($dedicatedModel))
                ? (string) $dedicatedModel
                : match ($provider) {
                    'gemini' => 'gemini-2.5-flash',
                    'openrouter' => 'openai/gpt-4o-mini',
                    default => 'gpt-4o-mini',
                };

            $messages = [
                [
                    'role' => 'system',
                    'content' => 'Extract key entities and relationships from the provided document as strict JSON with keys "nodes" and "edges". '
                        .'Each node: {"label": "Organization|Person|Product|Service|Topic|Location", "name": "short name"}. '
                        .'Each edge: {"source": "entity name", "source_label": "label", "type": "UPPER_SNAKE_CASE", "target": "entity name", "target_label": "label"}. '
                        .'Return at most 15 nodes and 20 edges. Respond with ONLY raw JSON, no markdown.',
                ],
                [
                    'role' => 'user',
                    'content' => "Document Title: {$document->title}\n\n{$snippet}",
                ],
            ];

            try {
                $res = $client->chatCompletion($messages, $model, 0.1, 1000);
                $rawJson = trim($res['content']);
                $rawJson = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $rawJson) ?? $rawJson;
                $decoded = json_decode($rawJson, true);
                if (is_array($decoded)) {
                    return [
                        'nodes' => is_array($decoded['nodes'] ?? null) ? $decoded['nodes'] : [],
                        'edges' => is_array($decoded['edges'] ?? null) ? $decoded['edges'] : [],
                    ];
                }
            } catch (\Throwable) {
                continue;
            }
        }

        // Fallback: extract basic keyword topic nodes if no chat LLM is available
        return ['nodes' => [], 'edges' => []];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function mergeNode(PDO $pdo, string $graph, string $label, string $key, string $name, int $documentId, array $properties = []): void
    {
        $safeKey = $this->escapeCypherString($key);
        $safeName = $this->escapeCypherString($name);
        $extra = '';
        foreach ($properties as $k => $v) {
            if (is_scalar($v)) {
                $propKey = $this->sanitizeLabel((string) $k);
                $extra .= ", n.{$propKey} = '".$this->escapeCypherString((string) $v)."'";
            }
        }

        $cypher = "MERGE (n:{$label} {key: '{$safeKey}'}) SET n.name = '{$safeName}', n.document_id = {$documentId}{$extra} RETURN n";
        $pdo->exec("SELECT * FROM cypher('{$graph}', \$\$ {$cypher} \$\$) AS (n agtype)");
    }

    private function mergeEdge(PDO $pdo, string $graph, string $sourceKey, string $targetKey, string $relType, int $documentId): void
    {
        $sKey = $this->escapeCypherString($sourceKey);
        $tKey = $this->escapeCypherString($targetKey);

        $cypher = "MATCH (a {key: '{$sKey}'}), (b {key: '{$tKey}'}) MERGE (a)-[r:{$relType} {document_id: {$documentId}}]->(b) RETURN r";
        $pdo->exec("SELECT * FROM cypher('{$graph}', \$\$ {$cypher} \$\$) AS (r agtype)");
    }

    private function parseAgType(string $raw): mixed
    {
        $cleaned = preg_replace('/::(?:vertex|edge|path|numeric|integer|float|boolean|text)\b/', '', trim($raw));

        return json_decode((string) $cleaned, true);
    }

    private function sanitizeLabel(string $label, bool $upper = false): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_]/', '_', trim($label)) ?: 'Concept';
        if (preg_match('/^[0-9]/', $clean)) {
            $clean = 'N_'.$clean;
        }

        return $upper ? strtoupper($clean) : $clean;
    }

    private function nodeKey(string $label, string $name): string
    {
        return strtolower($label.'::'.preg_replace('/\s+/', ' ', trim($name)));
    }

    private function escapeCypherString(string $value): string
    {
        return str_replace(['\\', "'", '$$'], ['\\\\', "\\'", ''], $value);
    }
}
