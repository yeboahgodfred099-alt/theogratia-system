<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';

interface AgentMeta {
    channel: string;
    name: string;
    is_enabled: boolean;
    effective: Record<string, string | number | null>;
    sources: Record<string, 'inherited' | 'overridden'>;
}

interface LogRow {
    id: number;
    channel: string;
    model: string;
    total_tokens: number;
    latency_ms: number;
    status: string;
    is_test: boolean;
    error_message: string | null;
    created_at: string;
}

const props = defineProps<{
    agents: AgentMeta[];
    recentLogs: LogRow[];
}>();

const { can } = usePermissions();
const canManage = computed(() => can('ai.manage'));

const selectedChannel = ref<string>(props.agents[0]?.channel ?? 'whatsapp');
const message = ref('');
const running = ref(false);
const error = ref<string | null>(null);
const promptPreview = ref<string | null>(null);
const turns = ref<{ role: 'user' | 'assistant'; content: string }[]>([]);

const activeAgent = computed(() =>
    props.agents.find((a) => a.channel === selectedChannel.value) ?? props.agents[0],
);

function switchChannel(channel: string) {
    selectedChannel.value = channel;
    turns.value = [];
    error.value = null;
    promptPreview.value = null;
}

async function sendTestMessage() {
    if (!message.value.trim() || !canManage.value) return;

    running.value = true;
    error.value = null;
    const outgoing = message.value.trim();
    const history = [...turns.value];
    turns.value.push({ role: 'user', content: outgoing });
    message.value = '';

    try {
        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const xsrfCookie = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')[1];

        const res = await fetch(`/ai-management/testing/${selectedChannel.value}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                ...(xsrfCookie ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrfCookie) } : {}),
            },
            body: JSON.stringify({
                message: outgoing,
                history,
            }),
        });

        const data = await res.json();
        promptPreview.value = data.system_prompt_preview ?? null;

        if (!res.ok || !data.success) {
            error.value = data.error_message ?? 'Test execution failed.';
        } else {
            turns.value.push({ role: 'assistant', content: data.reply });
        }

        router.reload({ only: ['recentLogs'] });
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Network error during AI test.';
    } finally {
        running.value = false;
    }
}
</script>

<template>
    <Head title="AI Agent Testing" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">AI Management · Agent Testing Sandbox</h1>
        </template>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-4">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="agent in agents"
                        :key="agent.channel"
                        type="button"
                        :class="[
                            'px-3.5 py-2 rounded-lg text-xs font-medium border transition-colors',
                            selectedChannel === agent.channel
                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                        ]"
                        @click="switchChannel(agent.channel)"
                    >
                        {{ agent.name }}
                    </button>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">{{ activeAgent?.name }}</h2>
                            <p class="text-xs text-slate-500">
                                Effective Model: {{ activeAgent?.effective.model }} · Tone: {{ activeAgent?.effective.tone }}
                            </p>
                        </div>
                        <button type="button" class="text-xs text-slate-500 hover:text-slate-900" @click="switchChannel(selectedChannel)">
                            Clear Sandbox
                        </button>
                    </div>

                    <div class="min-h-60 max-h-96 overflow-y-auto space-y-3 rounded-lg bg-white border border-slate-200 p-4">
                        <div v-if="turns.length === 0" class="text-xs text-slate-400">
                            Send a simulated customer message below to test {{ activeAgent?.name }} without affecting live channel tables.
                        </div>
                        <div
                            v-for="(turn, idx) in turns"
                            :key="idx"
                            :class="[
                                'rounded-lg px-3.5 py-2.5 text-sm max-w-[85%] whitespace-pre-wrap',
                                turn.role === 'user'
                                    ? 'ml-auto bg-indigo-50 text-slate-900 border border-indigo-200'
                                    : 'bg-white text-slate-800 border border-slate-200',
                            ]"
                        >
                            {{ turn.content }}
                        </div>
                    </div>

                    <div v-if="error" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
                        {{ error }}
                    </div>

                    <form v-if="canManage" class="flex gap-2" @submit.prevent="sendTestMessage">
                        <input
                            v-model="message"
                            type="text"
                            placeholder="Type a simulated customer enquiry..."
                            class="flex-1 rounded-lg bg-white border border-slate-300 px-3.5 py-2 text-sm text-slate-900"
                        />
                        <button
                            type="submit"
                            :disabled="running || !message.trim()"
                            class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-sm font-semibold text-white"
                        >
                            {{ running ? 'Running...' : 'Run Test' }}
                        </button>
                    </form>
                </div>

                <div v-if="promptPreview" class="rounded-xl bg-white border border-slate-200 p-5">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">
                        Resolved System Prompt Sent to OpenAI
                    </h3>
                    <pre class="text-xs text-slate-700 whitespace-pre-wrap font-mono bg-white p-3 rounded-lg border border-slate-200">{{ promptPreview }}</pre>
                </div>
            </div>

            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden h-fit">
                <div class="px-5 py-4 border-b border-slate-200">
                    <h2 class="text-sm font-semibold text-slate-900">Recent AI Execution Logs</h2>
                </div>
                <div v-if="recentLogs.length === 0" class="p-5 text-xs text-slate-500">
                    No AI requests logged yet.
                </div>
                <ul v-else class="divide-y divide-slate-200 text-xs">
                    <li v-for="log in recentLogs" :key="log.id" class="p-4 space-y-1">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-900 uppercase">{{ log.channel }} · {{ log.model }}</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-medium',
                                    log.status === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700',
                                ]"
                            >
                                {{ log.status }}{{ log.is_test ? ' (test)' : '' }}
                            </span>
                        </div>
                        <div class="text-slate-500">
                            Tokens: {{ log.total_tokens }} · Latency: {{ log.latency_ms }}ms
                        </div>
                        <div v-if="log.error_message" class="text-rose-700">{{ log.error_message }}</div>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
