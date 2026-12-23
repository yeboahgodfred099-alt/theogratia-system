<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessKnowledgeDocument;
use App\Models\KnowledgeDocument;
use App\Services\Knowledge\KnowledgeEmbeddingService;
use App\Services\Knowledge\KnowledgeGraphService;
use App\Services\Knowledge\KnowledgePostgresService;
use App\Services\Security\AuditLogger;
use App\Services\Storage\PrivateAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class KnowledgeController extends Controller
{
    public function index(
        Request $request,
        KnowledgePostgresService $pg,
        KnowledgeEmbeddingService $embeddings,
        KnowledgeGraphService $graph,
    ): Response {
        $pgStatus = $pg->status();

        $collections = KnowledgeDocument::query()
            ->select('collection_name', 'graph_name')
            ->distinct()
            ->orderBy('collection_name')
            ->get()
            ->map(fn ($c) => [
                'name' => $c->collection_name,
                'graph_name' => $c->graph_name,
            ])
            ->values();

        if ($collections->where('name', 'default')->isEmpty()) {
            $collections->prepend([
                'name' => 'default',
                'graph_name' => KnowledgePostgresService::GRAPH_NAME,
            ]);
        }

        $activeCollection = trim($request->string('collection', 'default')->toString()) ?: 'default';
        $activeGraphName = $collections->firstWhere('name', $activeCollection)['graph_name']
            ?? KnowledgePostgresService::resolveGraphName($activeCollection);

        $vectorStats = [
            'total_chunks' => 0,
            'total_tokens' => 0,
            'documents_indexed' => 0,
            'dimensions' => KnowledgePostgresService::VECTOR_DIMENSIONS,
        ];
        $vectorChunks = [];
        $graphStats = ['nodes' => 0, 'edges' => 0, 'labels' => []];
        $graphData = ['nodes' => [], 'edges' => []];

        if ($pgStatus['connected'] && $pgStatus['pgvector_installed']) {
            try {
                $vectorStats = $embeddings->stats($activeCollection);
                $vectorChunks = $embeddings->listChunks(null, 40, $activeCollection);
            } catch (\Throwable) {
                // Handled gracefully in UI via status bar
            }
        }

        if ($pgStatus['connected'] && $pgStatus['age_installed']) {
            try {
                $graphData = $graph->getGraphData(150, $activeGraphName);
                $graphStats = $graph->stats($activeGraphName);
            } catch (\Throwable) {
                // Handled gracefully in UI via status bar
            }
        }

        $documents = KnowledgeDocument::query()
            ->with('uploader:id,name')
            ->when($activeCollection !== 'ALL', fn ($q) => $q->where('collection_name', $activeCollection))
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (KnowledgeDocument $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'collection_name' => $d->collection_name,
                'graph_name' => $d->graph_name,
                'original_filename' => $d->original_filename,
                'extension' => $d->extension,
                'file_size' => $d->file_size,
                'status' => $d->status,
                'vector_status' => $d->vector_status,
                'graph_status' => $d->graph_status,
                'chunks_count' => $d->chunks_count,
                'nodes_count' => $d->nodes_count,
                'edges_count' => $d->edges_count,
                'error_message' => $d->error_message,
                'uploader' => $d->uploader?->name,
                'processed_at' => $d->processed_at?->toIso8601String(),
                'created_at' => $d->created_at?->toIso8601String(),
            ]);

        return Inertia::render('AI/Knowledge', [
            'documents' => $documents,
            'collections' => $collections,
            'activeCollection' => $activeCollection,
            'activeGraphName' => $activeGraphName,
            'pgStatus' => $pgStatus,
            'vectorStats' => $vectorStats,
            'vectorChunks' => $vectorChunks,
            'graphStats' => $graphStats,
            'graphData' => $graphData,
        ]);
    }

    public function store(
        Request $request,
        PrivateAssetService $assets,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'collection_mode' => ['nullable', 'string', 'in:existing,new'],
            'collection_name' => ['nullable', 'string', 'max:80'],
            'new_collection_name' => ['nullable', 'string', 'max:80'],
            'file' => ['required', 'file', 'mimes:csv,txt,md,pdf,doc,docx', 'max:20480'],
        ]);

        $mode = $validated['collection_mode'] ?? 'existing';
        $rawCollection = $mode === 'new'
            ? ($validated['new_collection_name'] ?? 'default')
            : ($validated['collection_name'] ?? 'default');

        $collectionName = trim((string) $rawCollection) ?: 'default';
        $graphName = KnowledgePostgresService::resolveGraphName($collectionName);

        $file = $request->file('file');
        $stored = $assets->storeUploadedFile($file, 'knowledge-documents');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'txt');
        $title = trim((string) ($validated['title'] ?? ''));
        if ($title === '') {
            $title = pathinfo($stored['original_filename'], PATHINFO_FILENAME);
        }

        $doc = KnowledgeDocument::query()->create([
            'title' => $title,
            'collection_name' => $collectionName,
            'graph_name' => $graphName,
            'original_filename' => $stored['original_filename'],
            'extension' => $ext,
            'mime_type' => $stored['mime_type'],
            'file_size' => $stored['file_size'],
            'storage_path' => $stored['storage_path'],
            'status' => 'queued',
            'vector_status' => 'pending',
            'graph_status' => 'pending',
            'uploaded_by' => $request->user()->id,
        ]);

        ProcessKnowledgeDocument::dispatch($doc->id);

        $auditLogger->log(
            action: 'knowledge.document_uploaded',
            module: 'ai',
            summary: "Uploaded knowledge document \"{$doc->title}\" to collection \"{$collectionName}\" (graph: {$graphName}).",
            auditable: $doc,
            userId: $request->user()->id,
        );

        return redirect()
            ->route('ai.knowledge.index', ['collection' => $collectionName])
            ->with('success', "Document \"{$doc->title}\" queued into \"{$collectionName}\" (Vector + Graph: {$graphName}).");
    }

    public function reprocess(KnowledgeDocument $document): RedirectResponse
    {
        $document->update([
            'status' => 'queued',
            'vector_status' => 'pending',
            'graph_status' => 'pending',
            'error_message' => null,
        ]);

        ProcessKnowledgeDocument::dispatch($document->id);

        return back()->with('success', "Reprocessing \"{$document->title}\" into Vector and Graph databases.");
    }

    public function destroy(
        Request $request,
        KnowledgeDocument $document,
        KnowledgeEmbeddingService $embeddings,
        KnowledgeGraphService $graph,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        try {
            $embeddings->deleteDocumentChunks($document->id);
        } catch (\Throwable) {
        }

        try {
            $graph->deleteDocumentGraph($document->id, $document->graph_name ?: KnowledgePostgresService::GRAPH_NAME);
        } catch (\Throwable) {
        }

        if ($document->storage_path && Storage::disk('local')->exists($document->storage_path)) {
            Storage::disk('local')->delete($document->storage_path);
        }

        $title = $document->title;
        $document->delete();

        $auditLogger->log(
            action: 'knowledge.document_deleted',
            module: 'ai',
            summary: "Deleted knowledge document \"{$title}\" and its vector/graph entries.",
            userId: $request->user()->id,
        );

        return back()->with('success', "Deleted \"{$title}\" from Knowledge Base.");
    }

    public function searchVectors(Request $request, KnowledgeEmbeddingService $embeddings): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:1000'],
            'collection' => ['nullable', 'string', 'max:80'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        try {
            $results = $embeddings->search(
                $validated['query'],
                (int) ($validated['limit'] ?? 6),
                $validated['collection'] ?? null,
            );

            return response()->json([
                'success' => true,
                'results' => $results,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'results' => [],
            ], 422);
        }
    }

    public function deleteVectorChunk(
        Request $request,
        int $chunkId,
        KnowledgeEmbeddingService $embeddings,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $embeddings->deleteChunk($chunkId);

        $auditLogger->log(
            action: 'knowledge.vector_chunk_deleted',
            module: 'ai',
            summary: "Deleted vector chunk #{$chunkId}.",
            userId: $request->user()->id,
        );

        return back()->with('success', "Deleted vector chunk #{$chunkId}.");
    }

    public function clearVectors(
        Request $request,
        KnowledgeEmbeddingService $embeddings,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $collection = trim($request->string('collection', 'default')->toString()) ?: 'default';
        $embeddings->clearVectors($collection);

        KnowledgeDocument::query()
            ->when($collection !== 'ALL', fn ($q) => $q->where('collection_name', $collection))
            ->update([
                'vector_status' => 'pending',
                'chunks_count' => 0,
            ]);

        $auditLogger->log(
            action: 'knowledge.vectors_cleared',
            module: 'ai',
            summary: "Cleared all vector chunks for collection \"{$collection}\".",
            userId: $request->user()->id,
        );

        return back()->with('success', "Cleared all vector data for \"{$collection}\".");
    }

    public function deleteGraphNode(
        Request $request,
        string $nodeId,
        KnowledgeGraphService $graph,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $graphName = trim($request->string('graph', KnowledgePostgresService::GRAPH_NAME)->toString()) ?: KnowledgePostgresService::GRAPH_NAME;
        $graph->deleteNode($nodeId, $graphName);

        $auditLogger->log(
            action: 'knowledge.graph_node_deleted',
            module: 'ai',
            summary: "Deleted graph node #{$nodeId} from {$graphName}.",
            userId: $request->user()->id,
        );

        return back()->with('success', "Deleted node #{$nodeId} from graph {$graphName}.");
    }

    public function clearGraph(
        Request $request,
        KnowledgeGraphService $graph,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $graphName = trim($request->string('graph', KnowledgePostgresService::GRAPH_NAME)->toString()) ?: KnowledgePostgresService::GRAPH_NAME;
        $graph->clearGraph($graphName);

        KnowledgeDocument::query()
            ->where('graph_name', $graphName)
            ->update([
                'graph_status' => 'pending',
                'nodes_count' => 0,
                'edges_count' => 0,
            ]);

        $auditLogger->log(
            action: 'knowledge.graph_cleared',
            module: 'ai',
            summary: "Cleared all nodes and edges from graph {$graphName}.",
            userId: $request->user()->id,
        );

        return back()->with('success', "Cleared all graph data from {$graphName}.");
    }

    public function destroyCollection(
        Request $request,
        KnowledgeEmbeddingService $embeddings,
        KnowledgeGraphService $graph,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $collection = trim($request->string('collection', 'default')->toString()) ?: 'default';
        $graphName = KnowledgePostgresService::resolveGraphName($collection);

        try {
            $embeddings->clearVectors($collection);
        } catch (\Throwable) {
        }

        try {
            $graph->dropGraph($graphName);
        } catch (\Throwable) {
        }

        $docs = KnowledgeDocument::query()->where('collection_name', $collection)->get();
        foreach ($docs as $doc) {
            if ($doc->storage_path && Storage::disk('local')->exists($doc->storage_path)) {
                Storage::disk('local')->delete($doc->storage_path);
            }
            $doc->delete();
        }

        $auditLogger->log(
            action: 'knowledge.collection_dropped',
            module: 'ai',
            summary: "Dropped knowledge collection \"{$collection}\" and graph \"{$graphName}\".",
            userId: $request->user()->id,
        );

        return redirect()
            ->route('ai.knowledge.index', ['collection' => 'default'])
            ->with('success', "Removed collection \"{$collection}\" and dropped graph \"{$graphName}\".");
    }
}
