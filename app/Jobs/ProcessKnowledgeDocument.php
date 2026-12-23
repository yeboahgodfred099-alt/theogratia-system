<?php

namespace App\Jobs;

use App\Models\KnowledgeDocument;
use App\Services\Knowledge\DocumentParserService;
use App\Services\Knowledge\KnowledgeEmbeddingService;
use App\Services\Knowledge\KnowledgeGraphService;
use App\Services\Knowledge\TextChunkerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessKnowledgeDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly int $documentId,
    ) {}

    public function handle(
        DocumentParserService $parser,
        TextChunkerService $chunker,
        KnowledgeEmbeddingService $embeddings,
        KnowledgeGraphService $graph,
    ): void {
        $document = KnowledgeDocument::query()->find($this->documentId);
        if (! $document) {
            return;
        }

        $document->update([
            'status' => 'processing',
            'vector_status' => 'processing',
            'graph_status' => 'processing',
            'error_message' => null,
        ]);

        try {
            $absolutePath = Storage::disk('local')->path($document->storage_path);
            $text = $parser->extractText($absolutePath, $document->extension);

            if ($text === '') {
                throw new \RuntimeException('No readable text could be extracted from the uploaded file.');
            }

            $chunks = $chunker->chunk($text);
            $errors = [];

            // 1. Vector Database (pgvector)
            try {
                $storedChunks = $embeddings->storeDocumentChunks($document, $chunks);
                $document->update([
                    'vector_status' => 'completed',
                    'chunks_count' => $storedChunks,
                ]);
            } catch (\Throwable $e) {
                $document->update(['vector_status' => 'failed']);
                $errors[] = 'Vector DB: '.$e->getMessage();
            }

            // 2. Graph Database (Apache AGE)
            try {
                $graphCounts = $graph->ingestDocumentGraph($document, $text);
                $document->update([
                    'graph_status' => 'completed',
                    'nodes_count' => $graphCounts['nodes'],
                    'edges_count' => $graphCounts['edges'],
                ]);
            } catch (\Throwable $e) {
                $document->update(['graph_status' => 'failed']);
                $errors[] = 'Graph DB: '.$e->getMessage();
            }

            $document->update([
                'status' => $errors === [] ? 'completed' : ($document->vector_status === 'completed' || $document->graph_status === 'completed' ? 'partial' : 'failed'),
                'error_message' => $errors !== [] ? implode(' | ', $errors) : null,
                'processed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $document->update([
                'status' => 'failed',
                'vector_status' => 'failed',
                'graph_status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);
        }
    }
}
