<?php

namespace App\Services\Knowledge;

use App\Models\KnowledgeDocument;

class KnowledgeRetrievalService
{
    public function __construct(
        private readonly KnowledgeEmbeddingService $embeddings,
        private readonly KnowledgeGraphService $graph,
    ) {}

    /**
     * Retrieve vector chunks and graph relationships for an agent's assigned knowledge collection.
     */
    public function retrieveContext(?string $collectionName, string $query, int $vectorLimit = 5): string
    {
        $collection = trim((string) $collectionName);
        if ($collection === '') {
            return '';
        }

        $sections = [];

        // 1. Vector Similarity Retrieval (pgvector)
        try {
            $chunks = $this->embeddings->search($query, $vectorLimit, $collection);
            if ($chunks !== []) {
                $lines = [];
                foreach ($chunks as $i => $chunk) {
                    $title = $chunk['metadata']['title'] ?? ('Doc #'.$chunk['document_id']);
                    $score = isset($chunk['similarity']) ? round(((float) $chunk['similarity']) * 100, 1).'%' : 'n/a';
                    $lines[] = '['.($i + 1)." | {$title} | Match: {$score}]\n".trim((string) $chunk['content']);
                }
                $sections[] = "Relevant Knowledge Chunks:\n".implode("\n\n", $lines);
            }
        } catch (\Throwable) {
            // Gracefully skip if pgvector or embedding provider is unavailable
        }

        // 2. Graph Relationship Retrieval (Apache AGE)
        try {
            $graphNames = $collection === 'ALL'
                ? KnowledgeDocument::query()->distinct()->pluck('graph_name')->filter()->values()->all()
                : [KnowledgePostgresService::resolveGraphName($collection)];

            if ($graphNames === [] && $collection === 'ALL') {
                $graphNames = [KnowledgePostgresService::GRAPH_NAME];
            }

            $relations = [];
            foreach ($graphNames as $graphName) {
                $data = $this->graph->getGraphData(80, (string) $graphName);
                if ($data['nodes'] === [] || $data['edges'] === []) {
                    continue;
                }

                $nodesById = [];
                foreach ($data['nodes'] as $node) {
                    $nodesById[$node['id']] = $node;
                }

                $queryLower = mb_strtolower($query);
                foreach ($data['edges'] as $edge) {
                    $src = $nodesById[$edge['source']] ?? null;
                    $dst = $nodesById[$edge['target']] ?? null;
                    if (! $src || ! $dst) {
                        continue;
                    }

                    $srcName = (string) ($src['name'] ?? '');
                    $dstName = (string) ($dst['name'] ?? '');
                    $isMatch = str_contains($queryLower, mb_strtolower($srcName))
                        || str_contains($queryLower, mb_strtolower($dstName));

                    $line = "{$srcName} ({$src['label']}) -[{$edge['type']}]-> {$dstName} ({$dst['label']})";
                    if ($isMatch) {
                        array_unshift($relations, $line);
                    } else {
                        $relations[] = $line;
                    }
                }
            }

            $relations = array_values(array_unique(array_slice($relations, 0, 15)));
            if ($relations !== []) {
                $sections[] = "Knowledge Graph Relationships:\n- ".implode("\n- ", $relations);
            }
        } catch (\Throwable) {
            // Gracefully skip if Apache AGE is unavailable
        }

        return implode("\n\n", $sections);
    }
}
