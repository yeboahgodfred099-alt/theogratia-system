<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';

const props = defineProps<{
    globalSettings: {
        default_provider: string;
        default_model: string;
        default_system_instructions: string;
        default_personality: string;
        default_tone: string;
        default_response_behaviour: string;
        default_temperature: number | null;
        default_max_tokens: number;
        default_language: string;
        default_response_length: string;
        default_safety_instructions: string | null;
        default_fallback_behaviour: string | null;
        updated_at: string | null;
    };
}>();

const { can } = usePermissions();
const canManage = computed(() => can('ai.manage'));

const PROVIDER_MODELS: Record<string, string[]> = {
    openai: ['gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1', 'o4-mini'],
    gemini: ['gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-2.0-flash'],
    openrouter: [
        'openai/gpt-4o-mini',
        'anthropic/claude-3.5-sonnet',
        'google/gemini-2.5-flash',
        'meta-llama/llama-3.3-70b-instruct',
        'deepseek/deepseek-chat',
    ],
};

const form = useForm({
    default_provider: props.globalSettings.default_provider,
    default_model: props.globalSettings.default_model,
    default_system_instructions: props.globalSettings.default_system_instructions,
    default_personality: props.globalSettings.default_personality,
    default_tone: props.globalSettings.default_tone,
    default_response_behaviour: props.globalSettings.default_response_behaviour,
    default_temperature: props.globalSettings.default_temperature ?? 0.7,
    default_max_tokens: props.globalSettings.default_max_tokens,
    default_language: props.globalSettings.default_language,
    default_response_length: props.globalSettings.default_response_length,
    default_safety_instructions: props.globalSettings.default_safety_instructions ?? '',
    default_fallback_behaviour: props.globalSettings.default_fallback_behaviour ?? '',
});

const availableModels = computed(() => PROVIDER_MODELS[form.default_provider] ?? []);

function onProviderChange() {
    const models = PROVIDER_MODELS[form.default_provider] ?? [];
    if (models.length > 0 && !models.includes(form.default_model)) {
        form.default_model = models[0];
    }
}

function submit() {
    if (!canManage.value) return;
    form.put('/ai-management/global', { preserveScroll: true });
}
</script>

<template>
    <Head title="Global AI Settings" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">AI Management · Global AI Defaults</h1>
        </template>

        <div class="max-w-4xl space-y-4">
            <div class="rounded-xl bg-indigo-600/10 border border-indigo-200 p-4 text-xs text-indigo-700">
                <strong>Option C Inheritance:</strong> Updates saved here propagate immediately to every channel AI agent
                that still inherits that field. Custom channel-specific overrides are never overwritten.
            </div>

            <form class="rounded-xl bg-white border border-slate-200 p-6 space-y-5" @submit.prevent="submit">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Provider</label>
                        <select
                            v-model="form.default_provider"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            @change="onProviderChange"
                        >
                            <option value="openai">OpenAI</option>
                            <option value="gemini">Google Gemini</option>
                            <option value="openrouter">OpenRouter</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Model</label>
                        <input
                            v-model="form.default_model"
                            type="text"
                            list="global-provider-models"
                            required
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                        <datalist id="global-provider-models">
                            <option v-for="m in availableModels" :key="m" :value="m" />
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Language</label>
                        <input
                            v-model="form.default_language"
                            type="text"
                            required
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Tone</label>
                        <input
                            v-model="form.default_tone"
                            type="text"
                            required
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Personality</label>
                        <input
                            v-model="form.default_personality"
                            type="text"
                            required
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Response Behaviour</label>
                        <input
                            v-model="form.default_response_behaviour"
                            type="text"
                            required
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Response Length</label>
                        <select
                            v-model="form.default_response_length"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        >
                            <option value="short">Short</option>
                            <option value="medium">Medium</option>
                            <option value="detailed">Detailed</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Temperature (0–2)</label>
                        <input
                            v-model.number="form.default_temperature"
                            type="number"
                            step="0.05"
                            min="0"
                            max="2"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Max Output Tokens</label>
                        <input
                            v-model.number="form.default_max_tokens"
                            type="number"
                            min="50"
                            max="8192"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1.5">Default System Instructions</label>
                    <textarea
                        v-model="form.default_system_instructions"
                        rows="4"
                        required
                        :disabled="!canManage"
                        class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Safety Instructions</label>
                        <textarea
                            v-model="form.default_safety_instructions"
                            rows="3"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Default Fallback Behaviour</label>
                        <textarea
                            v-model="form.default_fallback_behaviour"
                            rows="3"
                            :disabled="!canManage"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                </div>

                <div v-if="canManage" class="flex justify-end pt-2 border-t border-slate-200">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-sm font-semibold text-white"
                    >
                        Save Global Defaults
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
