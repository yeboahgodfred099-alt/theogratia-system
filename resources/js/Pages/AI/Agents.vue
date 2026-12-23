<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { Bot, RotateCcw } from '@lucide/vue';

interface AgentItem {
    id: number;
    channel: string;
    name: string;
    description: string | null;
    is_enabled: boolean;
    raw: Record<string, string | number | null>;
    effective: Record<string, string | number | null>;
    sources: Record<string, 'inherited' | 'overridden'>;
}

interface KnowledgeCollectionOption {
    name: string;
    graph_name: string;
}

const props = defineProps<{
    agents: AgentItem[];
    knowledgeCollections?: KnowledgeCollectionOption[];
    globalDefaults: Record<string, string | number | null>;
}>();

const { can } = usePermissions();
const canManage = computed(() => can('ai.manage'));

const PROVIDER_MODELS: Record<string, { value: string; label: string }[]> = {
    openai: [
        { value: 'gpt-4o-mini', label: 'gpt-4o-mini' },
        { value: 'gpt-4o', label: 'gpt-4o' },
        { value: 'gpt-4.1-mini', label: 'gpt-4.1-mini' },
        { value: 'gpt-4.1', label: 'gpt-4.1' },
        { value: 'o4-mini', label: 'o4-mini' },
    ],
    gemini: [
        { value: 'gemini-2.5-flash', label: 'gemini-2.5-flash' },
        { value: 'gemini-2.5-pro', label: 'gemini-2.5-pro' },
        { value: 'gemini-2.0-flash', label: 'gemini-2.0-flash' },
    ],
    openrouter: [
        { value: 'openai/gpt-4o-mini', label: 'openai/gpt-4o-mini' },
        { value: 'anthropic/claude-3.5-sonnet', label: 'anthropic/claude-3.5-sonnet' },
        { value: 'google/gemini-2.5-flash', label: 'google/gemini-2.5-flash' },
        { value: 'meta-llama/llama-3.3-70b-instruct', label: 'meta-llama/llama-3.3-70b-instruct' },
        { value: 'deepseek/deepseek-chat', label: 'deepseek/deepseek-chat' },
    ],
};

function providerLabel(provider: string | null | undefined): string {
    if (provider === 'gemini') return 'Google Gemini';
    if (provider === 'openrouter') return 'OpenRouter';
    if (provider === 'openai') return 'OpenAI';
    return provider ?? 'OpenAI';
}

const selectedChannel = ref<string>(props.agents[0]?.channel ?? 'whatsapp');
const customModelMode = ref(false);

const activeAgent = computed(() =>
    props.agents.find((a) => a.channel === selectedChannel.value) ?? props.agents[0],
);

const form = useForm({
    name: '',
    description: '',
    is_enabled: true,
    provider: '' as string | null,
    system_prompt: '' as string | null,
    personality: '' as string | null,
    tone: '' as string | null,
    instructions: '' as string | null,
    additional_instructions: '' as string | null,
    model: '' as string | null,
    knowledge_collection: '' as string | null,
    response_behaviour: '' as string | null,
    language: '' as string | null,
    response_length: '' as string | null,
    temperature: null as number | null,
    max_tokens: null as number | null,
    safety_instructions: '' as string | null,
    fallback_behaviour: '' as string | null,
});

const effectiveProvider = computed(() => {
    const rawProvider = form.provider;
    if (rawProvider === 'openai' || rawProvider === 'gemini' || rawProvider === 'openrouter') {
        return rawProvider;
    }
    return (props.globalDefaults.provider as string) || 'openai';
});

const availableModels = computed(() => PROVIDER_MODELS[effectiveProvider.value] ?? []);

const modelSelectValue = computed({
    get(): string {
        if (customModelMode.value) return '__custom__';
        const val = form.model ?? '';
        if (!val) return '';
        const inPreset = availableModels.value.some((m) => m.value === val);
        return inPreset ? val : '__custom__';
    },
    set(val: string) {
        if (val === '__custom__') {
            customModelMode.value = true;
            if (availableModels.value.some((m) => m.value === form.model)) {
                form.model = '';
            }
        } else {
            customModelMode.value = false;
            form.model = val;
        }
    },
});

function onProviderChange() {
    const current = form.model ?? '';
    if (!current) return;
    const allKnown = [
        ...PROVIDER_MODELS.openai,
        ...PROVIDER_MODELS.gemini,
        ...PROVIDER_MODELS.openrouter,
    ].map((m) => m.value);
    const inTarget = availableModels.value.some((m) => m.value === current);
    if (allKnown.includes(current) && !inTarget) {
        form.model = '';
        customModelMode.value = false;
    }
}

function selectAgent(agent: AgentItem) {
    selectedChannel.value = agent.channel;
    form.name = agent.name;
    form.description = agent.description ?? '';
    form.is_enabled = agent.is_enabled;
    form.provider = (agent.raw.provider as string | null) ?? '';
    form.system_prompt = (agent.raw.system_prompt as string | null) ?? '';
    form.personality = (agent.raw.personality as string | null) ?? '';
    form.tone = (agent.raw.tone as string | null) ?? '';
    form.instructions = (agent.raw.instructions as string | null) ?? '';
    form.additional_instructions = (agent.raw.additional_instructions as string | null) ?? '';
    form.model = (agent.raw.model as string | null) ?? '';
    form.knowledge_collection = (agent.raw.knowledge_collection as string | null) ?? '';
    const providerKey = form.provider || (props.globalDefaults.provider as string) || 'openai';
    const presets = PROVIDER_MODELS[providerKey] ?? [];
    customModelMode.value = Boolean(form.model && !presets.some((m) => m.value === form.model));
    form.response_behaviour = (agent.raw.response_behaviour as string | null) ?? '';
    form.language = (agent.raw.language as string | null) ?? '';
    form.response_length = (agent.raw.response_length as string | null) ?? '';
    form.temperature = agent.raw.temperature !== null ? Number(agent.raw.temperature) : null;
    form.max_tokens = agent.raw.max_tokens !== null ? Number(agent.raw.max_tokens) : null;
    form.safety_instructions = (agent.raw.safety_instructions as string | null) ?? '';
    form.fallback_behaviour = (agent.raw.fallback_behaviour as string | null) ?? '';
}

if (props.agents[0]) {
    selectAgent(props.agents[0]);
}

function sourceBadge(field: string) {
    const src = activeAgent.value?.sources?.[field] ?? 'inherited';
    return src === 'overridden'
        ? { label: 'Custom Override', cls: 'bg-amber-50 text-amber-700 border-amber-200' }
        : { label: 'Inherited', cls: 'bg-slate-100 text-slate-500 border-slate-300' };
}

function saveAgent() {
    if (!activeAgent.value || !canManage.value) return;
    form.put(`/ai-management/agents/${activeAgent.value.channel}`, {
        preserveScroll: true,
        onSuccess: () => {
            const refreshed = props.agents.find((a) => a.channel === selectedChannel.value);
            if (refreshed) selectAgent(refreshed);
        },
    });
}

function restoreAllDefaults() {
    if (!activeAgent.value || !canManage.value) return;
    router.post(`/ai-management/agents/${activeAgent.value.channel}/restore-defaults`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            const refreshed = props.agents.find((a) => a.channel === selectedChannel.value);
            if (refreshed) selectAgent(refreshed);
        },
    });
}
</script>

<template>
    <Head title="AI Agent Management" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">AI Management · Independent Channel Agents</h1>
        </template>

        <div class="grid grid-cols-1 xl:grid-cols-4 gap-6">
            <div class="space-y-2.5">
                <button
                    v-for="agent in agents"
                    :key="agent.channel"
                    type="button"
                    :class="[
                        'w-full text-left rounded-xl border p-4 transition-colors',
                        selectedChannel === agent.channel
                            ? 'bg-indigo-600/15 border-indigo-200'
                            : 'bg-white border-slate-200 hover:border-slate-300',
                    ]"
                    @click="selectAgent(agent)"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-slate-900">{{ agent.name }}</span>
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[11px] font-medium',
                                agent.is_enabled ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500',
                            ]"
                        >
                            {{ agent.is_enabled ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ providerLabel(agent.effective.provider as string) }} · {{ agent.effective.model }} · {{ agent.effective.tone }}
                    </p>
                    <p class="mt-1 text-[11px] text-indigo-700 font-medium">
                        Brain: {{ agent.raw.knowledge_collection === 'ALL' ? 'All Knowledge Bases' : (agent.raw.knowledge_collection || 'None') }}
                    </p>
                </button>
            </div>

            <form
                v-if="activeAgent"
                class="xl:col-span-3 rounded-xl bg-white border border-slate-200 p-6 space-y-5"
                @submit.prevent="saveAgent"
            >
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
                    <div class="flex items-center gap-2.5">
                        <Bot class="w-5 h-5 text-indigo-600" />
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">{{ activeAgent.name }}</h2>
                            <p class="text-xs text-slate-500">
                                Channel isolation: <span class="text-indigo-700">{{ activeAgent.channel }}</span> · Leave any inheritable field blank to inherit the global default.
                            </p>
                        </div>
                    </div>

                    <div v-if="canManage" class="flex items-center gap-3">
                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input v-model="form.is_enabled" type="checkbox" class="rounded border-slate-300 bg-white text-indigo-600" />
                            <span>Agent Enabled</span>
                        </label>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300"
                            @click="restoreAllDefaults"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            <span>Restore Global Defaults</span>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Agent Name</label>
                        <input v-model="form.name" type="text" required :disabled="!canManage" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>AI Provider</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('provider').cls]">{{ sourceBadge('provider').label }}</span>
                        </label>
                        <select
                            v-model="form.provider"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            @change="onProviderChange"
                        >
                            <option value="">Inherit Global ({{ providerLabel(globalDefaults.provider as string) }})</option>
                            <option value="openai">OpenAI</option>
                            <option value="gemini">Google Gemini</option>
                            <option value="openrouter">OpenRouter</option>
                        </select>
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>AI Model</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('model').cls]">{{ sourceBadge('model').label }}</span>
                        </label>
                        <select
                            v-model="modelSelectValue"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        >
                            <option value="">Inherit Global ({{ globalDefaults.model }})</option>
                            <option v-for="m in availableModels" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                            <option value="__custom__">Custom Model...</option>
                        </select>
                        <input
                            v-if="modelSelectValue === '__custom__'"
                            v-model="form.model"
                            type="text"
                            :disabled="!canManage"
                            placeholder="Enter custom model ID"
                            class="mt-2 w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Knowledge Base (Agent Brain)</label>
                    <select
                        v-model="form.knowledge_collection"
                        :disabled="!canManage"
                        class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    >
                        <option value="">None (No Knowledge Base)</option>
                        <option value="ALL">All Knowledge Bases</option>
                        <option
                            v-for="col in (knowledgeCollections ?? [])"
                            :key="col.name"
                            :value="col.name"
                        >
                            {{ col.name }} (Graph: {{ col.graph_name }})
                        </option>
                    </select>
                    <p class="mt-1 text-[11px] text-slate-500">
                        Select which Vector + Graph Knowledge Base this agent uses to answer customer messages.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Tone</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('tone').cls]">{{ sourceBadge('tone').label }}</span>
                        </label>
                        <input
                            v-model="form.tone"
                            type="text"
                            :disabled="!canManage"
                            :placeholder="`Inherits: ${globalDefaults.tone}`"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Personality</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('personality').cls]">{{ sourceBadge('personality').label }}</span>
                        </label>
                        <input
                            v-model="form.personality"
                            type="text"
                            :disabled="!canManage"
                            :placeholder="`Inherits: ${globalDefaults.personality}`"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Language</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('language').cls]">{{ sourceBadge('language').label }}</span>
                        </label>
                        <input
                            v-model="form.language"
                            type="text"
                            :disabled="!canManage"
                            :placeholder="`Inherits: ${globalDefaults.language}`"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Behaviour</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('response_behaviour').cls]">{{ sourceBadge('response_behaviour').label }}</span>
                        </label>
                        <input
                            v-model="form.response_behaviour"
                            type="text"
                            :disabled="!canManage"
                            :placeholder="`Inherits: ${globalDefaults.response_behaviour}`"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Response Length</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('response_length').cls]">{{ sourceBadge('response_length').label }}</span>
                        </label>
                        <select v-model="form.response_length" :disabled="!canManage" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900">
                            <option value="">Inherit ({{ globalDefaults.response_length }})</option>
                            <option value="short">Short</option>
                            <option value="medium">Medium</option>
                            <option value="detailed">Detailed</option>
                        </select>
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Temperature</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('temperature').cls]">{{ sourceBadge('temperature').label }}</span>
                        </label>
                        <input
                            v-model.number="form.temperature"
                            type="number"
                            step="0.05"
                            min="0"
                            max="2"
                            :disabled="!canManage"
                            :placeholder="`Inherits: ${globalDefaults.temperature}`"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                    <div>
                        <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                            <span>Max Tokens</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('max_tokens').cls]">{{ sourceBadge('max_tokens').label }}</span>
                        </label>
                        <input
                            v-model.number="form.max_tokens"
                            type="number"
                            min="50"
                            max="8192"
                            :disabled="!canManage"
                            :placeholder="`Inherits: ${globalDefaults.max_tokens}`"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                </div>

                <div>
                    <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                        <span>System Prompt Override</span>
                        <span :class="['px-2 py-0.5 rounded-full text-[10px] border', sourceBadge('system_prompt').cls]">{{ sourceBadge('system_prompt').label }}</span>
                    </label>
                    <textarea
                        v-model="form.system_prompt"
                        rows="3"
                        :disabled="!canManage"
                        :placeholder="`Inherits global instructions: ${globalDefaults.system_prompt}`"
                        class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                    />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Channel-Specific Instructions</label>
                        <textarea
                            v-model="form.instructions"
                            rows="3"
                            :disabled="!canManage"
                            placeholder="Optional instructions specific to this channel..."
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Additional Channel Guidance</label>
                        <textarea
                            v-model="form.additional_instructions"
                            rows="3"
                            :disabled="!canManage"
                            placeholder="Formatting rules, CTA preferences, etc..."
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400"
                        />
                    </div>
                </div>

                <div v-if="canManage" class="flex justify-end pt-2 border-t border-slate-200">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-sm font-semibold text-white"
                    >
                        Save {{ activeAgent.name }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
