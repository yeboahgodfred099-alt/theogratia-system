<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { Database, FileText, Network, RefreshCw, Search, Trash2, Upload } from '@lucide/vue';

interface DocumentItem {
    id: number;
    title: string;
    collection_name: string;
    graph_name: string;
    original_filename: string;
    extension: string;
    file_size: number;
    status: string;
    vector_status: string;
    graph_status: string;
    chunks_count: number;
    nodes_count: number;
    edges_count: number;
    error_message: string | null;
    uploader: string | null;
    processed_at: string | null;
    created_at: string | null;
}

interface PgStatus {
    configured: boolean;
    connected: boolean;
    host: string | null;
    port: string | null;
    database: string | null;
    pgvector_available: boolean;
    pgvector_installed: boolean;
    age_available: boolean;
    age_installed: boolean;
    error: string | null;
}

interface VectorChunk {
    id: number;
    document_id: number;
    chunk_index: number;
    content: string;
    token_count: number;
    metadata: Record<string, string>;
    similarity?: number;
}

interface GraphNode {
    id: string;
    label: string;
    name: string;
    document_id: number | null;
    properties: Record<string, unknown>;
}

interface GraphEdge {
    id: string;
    source: string;
    target: string;
    type: string;
}

interface CollectionOption {
    name: string;
    graph_name: string;
}

const props = defineProps<{
    documents: DocumentItem[];
    collections: CollectionOption[];
    activeCollection: string;
    activeGraphName: string;
    pgStatus: PgStatus;
    vectorStats: {
        total_chunks: number;
        total_tokens: number;
        documents_indexed: number;
        dimensions: number;
    };
    vectorChunks: VectorChunk[];
    graphStats: {
        nodes: number;
        edges: number;
        labels: Record<string, number>;
    };
    graphData: {
        nodes: GraphNode[];
        edges: GraphEdge[];
    };
}>();

const { can } = usePermissions();
const canManage = computed(() => can('ai.manage'));

const activeTab = ref<'documents' | 'vector' | 'graph'>('documents');

const uploadForm = useForm({
    title: '',
    collection_mode: 'existing' as 'existing' | 'new',
    collection_name: props.activeCollection || 'default',
    new_collection_name: '',
    file: null as File | null,
});

function switchCollection(name: string) {
    router.get('/ai-management/knowledge', { collection: name }, { preserveState: true });
}

function handleFile(event: Event) {
    const input = event.target as HTMLInputElement;
    uploadForm.file = input.files?.[0] ?? null;
}

function submitUpload() {
    if (!uploadForm.file || !canManage.value) return;
    uploadForm.post('/ai-management/knowledge', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
        },
    });
}

function reprocessDoc(id: number) {
    router.post(`/ai-management/knowledge/${id}/reprocess`, {}, { preserveScroll: true });
}

function deleteDoc(id: number) {
    router.delete(`/ai-management/knowledge/${id}`, { preserveScroll: true });
}

function deleteVectorChunk(chunkId: number) {
    router.delete(`/ai-management/knowledge/vectors/chunks/${chunkId}`, { preserveScroll: true });
}

function clearAllVectors() {
    if (!window.confirm(`Clear all vector chunks in "${props.activeCollection}"?`)) return;
    router.delete(`/ai-management/knowledge/vectors/clear?collection=${encodeURIComponent(props.activeCollection)}`, {
        preserveScroll: true,
    });
}

function deleteSelectedGraphNode() {
    if (!selectedNode.value) return;
    const nodeId = selectedNode.value.id;
    router.delete(`/ai-management/knowledge/graph/nodes/${nodeId}?graph=${encodeURIComponent(props.activeGraphName)}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedNode.value = null;
        },
    });
}

function clearAllGraph() {
    if (!window.confirm(`Clear all nodes and edges in graph "${props.activeGraphName}"?`)) return;
    router.delete(`/ai-management/knowledge/graph/clear?graph=${encodeURIComponent(props.activeGraphName)}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedNode.value = null;
        },
    });
}

function dropActiveCollection() {
    if (!window.confirm(`Permanently delete collection "${props.activeCollection}", its documents, vectors, and drop graph "${props.activeGraphName}"?`)) {
        return;
    }
    router.delete(`/ai-management/knowledge/collections?collection=${encodeURIComponent(props.activeCollection)}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedNode.value = null;
        },
    });
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function statusBadge(status: string): string {
    switch (status) {
        case 'completed':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'processing':
        case 'queued':
            return 'bg-sky-50 text-sky-700 border-sky-200';
        case 'partial':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'failed':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        default:
            return 'bg-slate-100 text-slate-600 border-slate-200';
    }
}

// Vector Similarity Search
const searchQuery = ref('');
const searching = ref(false);
const searchError = ref<string | null>(null);
const searchResults = ref<VectorChunk[] | null>(null);

async function runVectorSearch() {
    if (!searchQuery.value.trim()) return;
    searching.value = true;
    searchError.value = null;

    try {
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const res = await fetch('/ai-management/knowledge/search', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify({
                query: searchQuery.value,
                collection: props.activeCollection,
                limit: 6,
            }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            searchError.value = data.error ?? 'Vector search failed.';
            searchResults.value = [];
        } else {
            searchResults.value = data.results;
        }
    } catch {
        searchError.value = 'Network error while searching vectors.';
    } finally {
        searching.value = false;
    }
}

// Graph Visualization Layout
const selectedLabelFilter = ref<string>('ALL');
const selectedNode = ref<GraphNode | null>(null);

const labelColors: Record<string, string> = {
    Document: '#4f46e5',
    Organization: '#0284c7',
    Person: '#059669',
    Product: '#d97706',
    Service: '#7c3aed',
    Topic: '#db2777',
    Location: '#0d9488',
    Concept: '#475569',
};

function colorForLabel(label: string): string {
    return labelColors[label] ?? '#475569';
}

const filteredNodes = computed(() => {
    if (selectedLabelFilter.value === 'ALL') return props.graphData.nodes;
    return props.graphData.nodes.filter((n) => n.label === selectedLabelFilter.value);
});

const positionedNodes = computed(() => {
    const nodes = filteredNodes.value;
    const width = 760;
    const height = 440;
    const cx = width / 2;
    const cy = height / 2;

    return nodes.map((node, idx) => {
        if (nodes.length === 1) {
            return { ...node, x: cx, y: cy };
        }
        const ring = node.label === 'Document' ? 0.42 : 0.82;
        const angle = (idx / nodes.length) * Math.PI * 2;
        const rx = (width * 0.42) * ring;
        const ry = (height * 0.42) * ring;
        return {
            ...node,
            x: cx + Math.cos(angle) * rx,
            y: cy + Math.sin(angle) * ry,
        };
    });
});

const nodeMap = computed(() => {
    const map: Record<string, { x: number; y: number; name: string; label: string }> = {};
    for (const n of positionedNodes.value) {
        map[n.id] = n;
    }
    return map;
});

const visibleEdges = computed(() => {
    const map = nodeMap.value;
    return props.graphData.edges.filter((e) => map[e.source] && map[e.target]);
});

const selectedNodeConnections = computed(() => {
    if (!selectedNode.value) return [];
    const id = selectedNode.value.id;
    const allNodes: Record<string, GraphNode> = {};
    for (const n of props.graphData.nodes) {
        allNodes[n.id] = n;
    }
    return props.graphData.edges
        .filter((e) => e.source === id || e.target === id)
        .map((e) => ({
            id: e.id,
            type: e.type,
            direction: e.source === id ? 'outgoing' : 'incoming',
            peer: e.source === id ? allNodes[e.target] : allNodes[e.source],
        }));
});
</script>

<template>
    <Head title="AI Knowledge Base" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">AI Management · Knowledge Base (Vector &amp; Graph DB)</h1>
        </template>

        <div class="space-y-6">
            <!-- PostgreSQL Extensions Status Banner -->
            <div class="rounded-xl bg-white border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 border border-indigo-200 flex items-center justify-center text-indigo-600">
                        <Database class="w-4 h-4" />
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-slate-900">
                            PostgreSQL Knowledge Engine
                            <span v-if="pgStatus.host" class="font-mono text-xs text-slate-500 ml-1">
                                ({{ pgStatus.database }}@{{ pgStatus.host }}:{{ pgStatus.port }})
                            </span>
                        </div>
                        <p v-if="pgStatus.error" class="text-xs text-rose-600">{{ pgStatus.error }}</p>
                        <p v-else-if="!pgStatus.pgvector_installed || !pgStatus.age_installed" class="text-xs text-amber-700">
                            Connect a PostgreSQL instance with <strong>pgvector</strong> and <strong>Apache AGE</strong> extensions in Settings → Integrations.
                        </p>
                        <p v-else class="text-xs text-emerald-700">
                            Both pgvector and Apache AGE are active and ready for ingestion.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs font-medium">
                    <span
                        :class="[
                            'px-2.5 py-1 rounded-full border',
                            pgStatus.connected ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200',
                        ]"
                    >
                        PostgreSQL: {{ pgStatus.connected ? 'Connected' : 'Disconnected' }}
                    </span>
                    <span
                        :class="[
                            'px-2.5 py-1 rounded-full border',
                            pgStatus.pgvector_installed ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200',
                        ]"
                    >
                        pgvector: {{ pgStatus.pgvector_installed ? 'Active' : (pgStatus.pgvector_available ? 'Available' : 'Missing') }}
                    </span>
                    <span
                        :class="[
                            'px-2.5 py-1 rounded-full border',
                            pgStatus.age_installed ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200',
                        ]"
                    >
                        Apache AGE: {{ pgStatus.age_installed ? 'Active' : (pgStatus.age_available ? 'Available' : 'Missing') }}
                    </span>
                </div>
            </div>

            <!-- Collection / Graph Switcher -->
            <div class="rounded-xl bg-white border border-slate-200 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold text-slate-700">Active Knowledge Base:</span>
                    <button
                        v-for="col in collections"
                        :key="col.name"
                        type="button"
                        :class="[
                            'px-3 py-1 rounded-full text-xs font-medium border',
                            activeCollection === col.name
                                ? 'bg-indigo-600 text-white border-indigo-600'
                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100',
                        ]"
                        @click="switchCollection(col.name)"
                    >
                        {{ col.name }}
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                    <span>Graph: <code class="text-indigo-700">{{ activeGraphName }}</code></span>
                    <button
                        v-if="canManage"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100"
                        @click="dropActiveCollection"
                    >
                        <Trash2 class="w-3.5 h-3.5" />
                        <span>Delete Collection &amp; Graph</span>
                    </button>
                </div>
            </div>

            <!-- Section Tabs -->
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :class="[
                        'inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-semibold border',
                        activeTab === 'documents'
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-white text-slate-600 border-slate-200 hover:text-slate-900',
                    ]"
                    @click="activeTab = 'documents'"
                >
                    <FileText class="w-3.5 h-3.5" />
                    <span>Documents ({{ documents.length }})</span>
                </button>
                <button
                    type="button"
                    :class="[
                        'inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-semibold border',
                        activeTab === 'vector'
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-white text-slate-600 border-slate-200 hover:text-slate-900',
                    ]"
                    @click="activeTab = 'vector'"
                >
                    <Database class="w-3.5 h-3.5" />
                    <span>Vector Database ({{ vectorStats.total_chunks }} vectors)</span>
                </button>
                <button
                    type="button"
                    :class="[
                        'inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-semibold border',
                        activeTab === 'graph'
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-white text-slate-600 border-slate-200 hover:text-slate-900',
                    ]"
                    @click="activeTab = 'graph'"
                >
                    <Network class="w-3.5 h-3.5" />
                    <span>Graph Database ({{ graphStats.nodes }} nodes · {{ graphStats.edges }} edges)</span>
                </button>
            </div>

            <!-- TAB 1: UPLOAD & DOCUMENTS -->
            <div v-if="activeTab === 'documents'" class="space-y-6">
                <form
                    v-if="canManage"
                    class="rounded-xl bg-white border border-slate-200 p-5 space-y-4"
                    @submit.prevent="submitUpload"
                >
                    <div class="flex items-center gap-2">
                        <Upload class="w-4 h-4 text-indigo-600" />
                        <h2 class="text-sm font-semibold text-slate-900">Upload Knowledge Document (CSV, DOC/DOCX, PDF)</h2>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Destination Vector &amp; Graph</label>
                            <select
                                v-model="uploadForm.collection_mode"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            >
                                <option value="existing">Add to Existing Collection</option>
                                <option value="new">Create New Vector &amp; Graph</option>
                            </select>
                        </div>
                        <div v-if="uploadForm.collection_mode === 'existing'">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Existing Collection</label>
                            <select
                                v-model="uploadForm.collection_name"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            >
                                <option v-for="col in collections" :key="col.name" :value="col.name">
                                    {{ col.name }} ({{ col.graph_name }})
                                </option>
                            </select>
                        </div>
                        <div v-else>
                            <label class="block text-xs font-medium text-slate-700 mb-1">New Collection Name *</label>
                            <input
                                v-model="uploadForm.new_collection_name"
                                type="text"
                                required
                                placeholder="e.g. Sales Playbook"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Document Title (Optional)</label>
                            <input
                                v-model="uploadForm.title"
                                type="text"
                                placeholder="e.g. Company Services & Pricing"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">File (.csv, .pdf, .doc, .docx, .txt, .md)</label>
                            <input
                                type="file"
                                accept=".csv,.pdf,.doc,.docx,.txt,.md"
                                required
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-1.5 text-xs text-slate-700"
                                @change="handleFile"
                            />
                            <p v-if="uploadForm.errors.file" class="mt-1 text-xs text-rose-600">{{ uploadForm.errors.file }}</p>
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="uploadForm.processing || !uploadForm.file"
                            class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-sm font-semibold text-white"
                        >
                            {{ uploadForm.processing ? 'Uploading...' : 'Upload & Process' }}
                        </button>
                    </div>
                </form>

                <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div v-if="documents.length === 0" class="p-8 text-center text-sm text-slate-500">
                        No knowledge documents uploaded yet. Upload a CSV, PDF, or Word file above to populate the Vector &amp; Graph databases.
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Document</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3">Vector DB (pgvector)</th>
                                    <th class="px-5 py-3">Graph DB (Apache AGE)</th>
                                    <th class="px-5 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <tr v-for="doc in documents" :key="doc.id" class="hover:bg-slate-50">
                                    <td class="px-5 py-3.5">
                                        <div class="font-medium text-slate-900">{{ doc.title }}</div>
                                        <div class="text-xs text-slate-500">
                                            {{ doc.original_filename }} · {{ doc.extension.toUpperCase() }} · {{ formatBytes(doc.file_size) }}
                                        </div>
                                        <div v-if="doc.error_message" class="mt-1 text-xs text-rose-600">{{ doc.error_message }}</div>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span :class="['px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize', statusBadge(doc.status)]">
                                            {{ doc.status }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-xs">
                                        <span :class="['px-2 py-0.5 rounded-full border capitalize', statusBadge(doc.vector_status)]">
                                            {{ doc.vector_status }}
                                        </span>
                                        <span class="ml-2 text-slate-600">{{ doc.chunks_count }} chunks</span>
                                    </td>
                                    <td class="px-5 py-3.5 text-xs">
                                        <span :class="['px-2 py-0.5 rounded-full border capitalize', statusBadge(doc.graph_status)]">
                                            {{ doc.graph_status }}
                                        </span>
                                        <span class="ml-2 text-slate-600">{{ doc.nodes_count }} nodes · {{ doc.edges_count }} edges</span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <div v-if="canManage" class="inline-flex items-center gap-2">
                                            <button
                                                type="button"
                                                title="Reprocess"
                                                class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:text-indigo-700 hover:bg-indigo-50"
                                                @click="reprocessDoc(doc.id)"
                                            >
                                                <RefreshCw class="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                title="Delete"
                                                class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:text-rose-700 hover:bg-rose-50"
                                                @click="deleteDoc(doc.id)"
                                            >
                                                <Trash2 class="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: VECTOR DATABASE VISUAL -->
            <div v-if="activeTab === 'vector'" class="space-y-6">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Stored Vector Chunks</div>
                        <div class="text-2xl font-semibold text-indigo-700 mt-1">{{ vectorStats.total_chunks }}</div>
                    </div>
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Total Tokens Indexed</div>
                        <div class="text-2xl font-semibold text-slate-900 mt-1">{{ vectorStats.total_tokens.toLocaleString() }}</div>
                    </div>
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Indexed Documents</div>
                        <div class="text-2xl font-semibold text-emerald-700 mt-1">{{ vectorStats.documents_indexed }}</div>
                    </div>
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Vector Dimensions</div>
                        <div class="text-2xl font-semibold text-sky-700 mt-1">{{ vectorStats.dimensions }}</div>
                    </div>
                </div>

                <!-- Semantic Search Tester -->
                <form class="rounded-xl bg-white border border-slate-200 p-5 space-y-3" @submit.prevent="runVectorSearch">
                    <div class="flex items-center gap-2">
                        <Search class="w-4 h-4 text-indigo-600" />
                        <h2 class="text-sm font-semibold text-slate-900">Vector Similarity Search (pgvector Cosine Distance)</h2>
                    </div>
                    <div class="flex gap-2">
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Ask a question or enter keywords to test vector retrieval..."
                            class="flex-1 rounded-lg bg-white border border-slate-300 px-3.5 py-2 text-sm text-slate-900"
                        />
                        <button
                            type="submit"
                            :disabled="searching || !pgStatus.pgvector_installed"
                            class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-sm font-semibold text-white"
                        >
                            {{ searching ? 'Searching...' : 'Search Vectors' }}
                        </button>
                    </div>
                    <p v-if="searchError" class="text-xs text-rose-600">{{ searchError }}</p>

                    <div v-if="searchResults !== null" class="space-y-2 pt-2">
                        <div v-if="searchResults.length === 0" class="text-xs text-slate-500">No matching vector chunks found.</div>
                        <div
                            v-for="res in searchResults"
                            :key="res.id"
                            class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 space-y-1.5"
                        >
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-900">
                                    {{ res.metadata?.title || 'Document' }} · Chunk #{{ res.chunk_index }}
                                </span>
                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">
                                    Similarity: {{ ((res.similarity ?? 0) * 100).toFixed(1) }}%
                                </span>
                            </div>
                            <div class="w-full h-1.5 rounded-full bg-slate-200 overflow-hidden">
                                <div
                                    class="h-full bg-indigo-600 rounded-full"
                                    :style="{ width: `${Math.max(0, Math.min(100, (res.similarity ?? 0) * 100))}%` }"
                                />
                            </div>
                            <p class="text-xs text-slate-700 whitespace-pre-wrap">{{ res.content }}</p>
                        </div>
                    </div>
                </form>

                <!-- Stored Vector Chunks Explorer -->
                <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-900">Stored Vector Chunks (Latest 40)</h2>
                        <button
                            v-if="canManage && vectorChunks.length > 0"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100"
                            @click="clearAllVectors"
                        >
                            <Trash2 class="w-3.5 h-3.5" />
                            <span>Clear All Vectors</span>
                        </button>
                    </div>
                    <div v-if="vectorChunks.length === 0" class="p-6 text-sm text-slate-500">
                        No vectors stored in <code class="text-indigo-700">knowledge_chunks</code> yet.
                    </div>
                    <div v-else class="divide-y divide-slate-200">
                        <div v-for="chunk in vectorChunks" :key="chunk.id" class="p-4 space-y-1">
                            <div class="flex items-center justify-between text-xs gap-3">
                                <span class="font-medium text-indigo-700">
                                    {{ chunk.metadata?.title || `Doc #${chunk.document_id}` }} · Chunk #{{ chunk.chunk_index }}
                                </span>
                                <div class="flex items-center gap-2">
                                    <span class="text-slate-500">{{ chunk.token_count }} tokens · vector({{ vectorStats.dimensions }})</span>
                                    <button
                                        v-if="canManage"
                                        type="button"
                                        title="Delete chunk"
                                        class="p-1 rounded border border-slate-200 text-slate-500 hover:text-rose-700 hover:bg-rose-50"
                                        @click="deleteVectorChunk(chunk.id)"
                                    >
                                        <Trash2 class="w-3 h-3" />
                                    </button>
                                </div>
                            </div>
                            <p class="text-xs text-slate-700 line-clamp-3 whitespace-pre-wrap">{{ chunk.content }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: GRAPH DATABASE VISUAL -->
            <div v-if="activeTab === 'graph'" class="space-y-6">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Graph Nodes</div>
                        <div class="text-2xl font-semibold text-indigo-700 mt-1">{{ graphStats.nodes }}</div>
                    </div>
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Graph Relationships (Edges)</div>
                        <div class="text-2xl font-semibold text-emerald-700 mt-1">{{ graphStats.edges }}</div>
                    </div>
                    <div class="rounded-xl bg-white border border-slate-200 p-4">
                        <div class="text-xs text-slate-500">Entity Labels</div>
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                v-for="(count, lbl) in graphStats.labels"
                                :key="lbl"
                                class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200"
                            >
                                {{ lbl }}: {{ count }}
                            </span>
                            <span v-if="Object.keys(graphStats.labels).length === 0" class="text-xs text-slate-400">None</span>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                    <!-- Interactive Graph Canvas -->
                    <div class="xl:col-span-2 rounded-xl bg-white border border-slate-200 overflow-hidden">
                        <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                            <h2 class="text-sm font-semibold text-slate-900">Apache AGE Knowledge Graph</h2>
                            <div class="flex items-center gap-2">
                                <select
                                    v-model="selectedLabelFilter"
                                    class="rounded-lg bg-white border border-slate-300 px-2.5 py-1 text-xs text-slate-900"
                                >
                                    <option value="ALL">All Entity Types</option>
                                    <option v-for="(_, lbl) in graphStats.labels" :key="lbl" :value="String(lbl)">
                                        {{ lbl }}
                                    </option>
                                </select>
                                <button
                                    v-if="canManage && graphStats.nodes > 0"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100"
                                    @click="clearAllGraph"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                    <span>Clear Graph</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="positionedNodes.length === 0" class="p-10 text-center text-sm text-slate-500">
                            No graph nodes stored in Apache AGE yet. Upload a document to extract entities and relationships.
                        </div>
                        <div v-else class="bg-slate-50 p-3 overflow-x-auto">
                            <svg viewBox="0 0 760 440" class="w-full h-[420px] rounded-lg bg-white border border-slate-200">
                                <!-- Edges -->
                                <g v-for="edge in visibleEdges" :key="edge.id">
                                    <line
                                        :x1="nodeMap[edge.source].x"
                                        :y1="nodeMap[edge.source].y"
                                        :x2="nodeMap[edge.target].x"
                                        :y2="nodeMap[edge.target].y"
                                        stroke="#cbd5e1"
                                        stroke-width="1.5"
                                    />
                                    <text
                                        :x="(nodeMap[edge.source].x + nodeMap[edge.target].x) / 2"
                                        :y="(nodeMap[edge.source].y + nodeMap[edge.target].y) / 2 - 4"
                                        text-anchor="middle"
                                        class="fill-slate-400 text-[9px]"
                                    >
                                        {{ edge.type }}
                                    </text>
                                </g>

                                <!-- Nodes -->
                                <g
                                    v-for="node in positionedNodes"
                                    :key="node.id"
                                    class="cursor-pointer"
                                    @click="selectedNode = node"
                                >
                                    <circle
                                        :cx="node.x"
                                        :cy="node.y"
                                        :r="node.label === 'Document' ? 18 : 13"
                                        :fill="colorForLabel(node.label)"
                                        :stroke="selectedNode?.id === node.id ? '#0f172a' : '#ffffff'"
                                        :stroke-width="selectedNode?.id === node.id ? 3 : 2"
                                    />
                                    <text
                                        :x="node.x"
                                        :y="node.y + (node.label === 'Document' ? 30 : 24)"
                                        text-anchor="middle"
                                        class="fill-slate-800 text-[10px] font-medium"
                                    >
                                        {{ node.name.length > 20 ? `${node.name.slice(0, 20)}…` : node.name }}
                                    </text>
                                </g>
                            </svg>
                        </div>
                    </div>

                    <!-- Node Inspector -->
                    <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4 h-fit">
                        <h2 class="text-sm font-semibold text-slate-900">Node Inspector</h2>
                        <div v-if="!selectedNode" class="text-xs text-slate-500">
                            Click any node in the graph to inspect its entity label, properties, and relationships.
                        </div>
                        <div v-else class="space-y-3 text-xs">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span
                                        class="px-2 py-0.5 rounded-full text-[11px] font-semibold text-white"
                                        :style="{ backgroundColor: colorForLabel(selectedNode.label) }"
                                    >
                                        {{ selectedNode.label }}
                                    </span>
                                    <button
                                        v-if="canManage"
                                        type="button"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 text-[11px] font-semibold"
                                        @click="deleteSelectedGraphNode"
                                    >
                                        <Trash2 class="w-3 h-3" />
                                        <span>Delete Node</span>
                                    </button>
                                </div>
                                <div class="text-sm font-semibold text-slate-900 mt-2">{{ selectedNode.name }}</div>
                            </div>

                            <div class="border-t border-slate-200 pt-2 space-y-1">
                                <div class="font-semibold text-slate-700">Properties</div>
                                <div v-for="(val, key) in selectedNode.properties" :key="key" class="flex justify-between gap-2 text-slate-600">
                                    <span class="font-mono text-[11px]">{{ key }}</span>
                                    <span class="truncate">{{ val }}</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-200 pt-2 space-y-1.5">
                                <div class="font-semibold text-slate-700">Relationships ({{ selectedNodeConnections.length }})</div>
                                <div v-if="selectedNodeConnections.length === 0" class="text-slate-400">No edges connected.</div>
                                <div
                                    v-for="conn in selectedNodeConnections"
                                    :key="conn.id"
                                    class="rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-1.5"
                                >
                                    <span class="font-mono text-[10px] text-indigo-700">{{ conn.type }}</span>
                                    <span class="text-slate-500 mx-1">{{ conn.direction === 'outgoing' ? '→' : '←' }}</span>
                                    <span class="font-medium text-slate-900">{{ conn.peer?.name ?? 'Unknown' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
