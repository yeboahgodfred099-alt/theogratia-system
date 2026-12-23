<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { CheckCircle2, Copy, Database, KeyRound, Plug, RefreshCw, ShieldAlert, Unplug } from '@lucide/vue';

interface SchemaField {
    key: string;
    label: string;
    type: 'text' | 'password' | 'select';
    secret: boolean;
    required: boolean;
    placeholder?: string;
    options?: { value: string; label: string }[];
}

interface SecretFingerprint {
    configured: boolean;
    masked: string;
}

interface IntegrationItem {
    id: number;
    provider: string;
    display_name: string;
    description: string;
    category: string;
    status: string;
    is_enabled: boolean;
    supports_oauth: boolean;
    webhook_url: string | null;
    oauth_redirect_url: string | null;
    schema: SchemaField[];
    settings: Record<string, string>;
    secret_fingerprints: Record<string, SecretFingerprint>;
    last_connected_at: string | null;
    last_tested_at: string | null;
    last_error: string | null;
    rotated_at: string | null;
}

const props = defineProps<{
    integrations: IntegrationItem[];
    databaseStatus: {
        driver: string;
        database: string;
        host: string | null;
    };
}>();

const { user, can } = usePermissions();
const canManage = computed(() => can('integrations.manage'));
const isAdmin = computed(() => Boolean(user.value?.is_admin));

const selectedProvider = ref<string>(props.integrations[0]?.provider ?? 'whatsapp');
const saving = ref(false);
const testing = ref<string | null>(null);
const provisioning = ref(false);
const confirmPostgresSwitch = ref(false);
const copiedField = ref<string | null>(null);

const formSettings = reactive<Record<string, string>>({});
const formSecrets = reactive<Record<string, string>>({});

const activeIntegration = computed(() =>
    props.integrations.find((item) => item.provider === selectedProvider.value) ?? props.integrations[0],
);

function loadIntegrationForm(item: IntegrationItem) {
    selectedProvider.value = item.provider;

    for (const key of Object.keys(formSettings)) delete formSettings[key];
    for (const key of Object.keys(formSecrets)) delete formSecrets[key];

    for (const field of item.schema) {
        if (field.secret) {
            formSecrets[field.key] = '';
        } else {
            formSettings[field.key] = item.settings?.[field.key] ?? (field.options?.[0]?.value ?? '');
        }
    }
}

if (props.integrations[0]) {
    loadIntegrationForm(props.integrations[0]);
}

function statusMeta(status: string): { label: string; classes: string } {
    switch (status) {
        case 'connected':
            return { label: 'Connected', classes: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
        case 'configuration_required':
            return { label: 'Configuration Required', classes: 'bg-amber-50 text-amber-700 border-amber-200' };
        case 'pending_authorization':
            return { label: 'Pending Authorization', classes: 'bg-sky-50 text-sky-700 border-sky-200' };
        case 'connection_failed':
            return { label: 'Connection Failed', classes: 'bg-rose-50 text-rose-700 border-rose-200' };
        case 'expired':
            return { label: 'Expired', classes: 'bg-orange-500/15 text-orange-300 border-orange-500/30' };
        case 'disabled':
            return { label: 'Disabled', classes: 'bg-slate-100 text-slate-500 border-slate-300' };
        default:
            return { label: 'Not Connected', classes: 'bg-slate-100 text-slate-700 border-slate-300' };
    }
}

function saveConfiguration() {
    if (!activeIntegration.value || !canManage.value) return;

    saving.value = true;
    router.put(
        `/settings/integrations/${activeIntegration.value.provider}`,
        {
            settings: { ...formSettings },
            secrets: { ...formSecrets },
        },
        {
            preserveScroll: true,
            onFinish: () => {
                saving.value = false;
                if (activeIntegration.value) {
                    for (const key of Object.keys(formSecrets)) formSecrets[key] = '';
                }
            },
        },
    );
}

function testConnection(provider: string) {
    if (!canManage.value) return;
    testing.value = provider;
    router.post(`/settings/integrations/${provider}/test`, {}, {
        preserveScroll: true,
        onFinish: () => {
            testing.value = null;
        },
    });
}

function disconnect(provider: string) {
    if (!canManage.value) return;
    router.post(`/settings/integrations/${provider}/disconnect`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            if (activeIntegration.value) {
                loadIntegrationForm(activeIntegration.value);
            }
        },
    });
}

function toggleEnabled(provider: string) {
    if (!canManage.value) return;
    router.post(`/settings/integrations/${provider}/toggle`, {}, { preserveScroll: true });
}

function copyText(key: string, value: string | null) {
    if (!value) return;
    navigator.clipboard?.writeText(value);
    copiedField.value = key;
    setTimeout(() => {
        if (copiedField.value === key) copiedField.value = null;
    }, 1500);
}

function provisionPostgres() {
    if (!isAdmin.value || !confirmPostgresSwitch.value) return;
    provisioning.value = true;
    router.post('/settings/integrations/postgresql/provision', {
        confirm_switch: confirmPostgresSwitch.value,
    }, {
        preserveScroll: true,
        onFinish: () => {
            provisioning.value = false;
            confirmPostgresSwitch.value = false;
        },
    });
}

onMounted(() => {
    window.Echo?.private('system.integrations').listen('.integration.status.updated', () => {
        router.reload({ only: ['integrations'] });
    });
});

onUnmounted(() => {
    window.Echo?.leave('system.integrations');
});
</script>

<template>
    <Head title="Integrations" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Settings · Integrations</h1>
        </template>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Integration Cards List -->
            <div class="space-y-3">
                <div
                    v-for="item in integrations"
                    :key="item.provider"
                    :class="[
                        'rounded-xl border p-4 cursor-pointer transition-colors',
                        selectedProvider === item.provider
                            ? 'bg-indigo-600/15 border-indigo-200'
                            : 'bg-white border-slate-200 hover:border-slate-300',
                    ]"
                    @click="loadIntegrationForm(item)"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">{{ item.display_name }}</h2>
                            <p class="mt-0.5 text-xs text-slate-500 line-clamp-2">{{ item.description }}</p>
                        </div>
                        <span :class="['px-2 py-0.5 rounded-full text-[11px] font-medium border shrink-0', statusMeta(item.status).classes]">
                            {{ statusMeta(item.status).label }}
                        </span>
                    </div>

                    <div class="mt-3 flex items-center justify-between text-[11px] text-slate-400">
                        <span>Category: {{ item.category }}</span>
                        <span v-if="item.last_connected_at">Verified: {{ item.last_connected_at }}</span>
                    </div>
                </div>
            </div>

            <!-- Configuration Panel -->
            <div v-if="activeIntegration" class="xl:col-span-2 rounded-xl bg-white border border-slate-200 p-6 space-y-6 h-fit">
                <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-5">
                    <div>
                        <div class="flex items-center gap-2.5">
                            <Plug class="w-5 h-5 text-indigo-600" />
                            <h2 class="text-lg font-semibold text-slate-900">{{ activeIntegration.display_name }}</h2>
                            <span :class="['px-2.5 py-0.5 rounded-full text-xs font-medium border', statusMeta(activeIntegration.status).classes]">
                                {{ statusMeta(activeIntegration.status).label }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-slate-500">{{ activeIntegration.description }}</p>
                    </div>

                    <div v-if="canManage" class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300"
                            @click="toggleEnabled(activeIntegration.provider)"
                        >
                            {{ activeIntegration.is_enabled ? 'Disable' : 'Enable' }}
                        </button>
                        <button
                            type="button"
                            :disabled="testing === activeIntegration.provider"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white"
                            @click="testConnection(activeIntegration.provider)"
                        >
                            <RefreshCw :class="['w-3.5 h-3.5', testing === activeIntegration.provider ? 'animate-spin' : '']" />
                            <span>{{ testing === activeIntegration.provider ? 'Testing...' : 'Test Connection' }}</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-rose-600/20 hover:bg-rose-600/30 text-rose-700 border border-rose-200"
                            @click="disconnect(activeIntegration.provider)"
                        >
                            <Unplug class="w-3.5 h-3.5" />
                            <span>Disconnect</span>
                        </button>
                    </div>
                </div>

                <!-- Last Connection Error -->
                <div
                    v-if="activeIntegration.last_error"
                    class="rounded-lg border border-rose-200 bg-rose-50 p-3.5 text-xs text-rose-700 flex items-start gap-2.5"
                >
                    <ShieldAlert class="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
                    <div>
                        <div class="font-semibold">Last Connection Error</div>
                        <div class="mt-0.5">{{ activeIntegration.last_error }}</div>
                    </div>
                </div>

                <!-- Webhook / OAuth Redirect Endpoints -->
                <div v-if="activeIntegration.webhook_url || activeIntegration.oauth_redirect_url" class="grid grid-cols-1 gap-3">
                    <div
                        v-if="activeIntegration.webhook_url"
                        class="rounded-lg bg-white border border-slate-200 px-3.5 py-2.5 flex items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <div class="text-[11px] uppercase tracking-wider text-slate-500">Webhook URL</div>
                            <div class="text-xs font-mono text-indigo-700 truncate">{{ activeIntegration.webhook_url }}</div>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-xs text-slate-800 shrink-0"
                            @click="copyText('webhook', activeIntegration.webhook_url)"
                        >
                            <Copy class="w-3 h-3" />
                            <span>{{ copiedField === 'webhook' ? 'Copied' : 'Copy' }}</span>
                        </button>
                    </div>

                    <div
                        v-if="activeIntegration.oauth_redirect_url"
                        class="rounded-lg bg-white border border-slate-200 px-3.5 py-2.5 flex items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <div class="text-[11px] uppercase tracking-wider text-slate-500">OAuth 2.0 Redirect URL</div>
                            <div class="text-xs font-mono text-indigo-700 truncate">{{ activeIntegration.oauth_redirect_url }}</div>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-xs text-slate-800 shrink-0"
                            @click="copyText('oauth', activeIntegration.oauth_redirect_url)"
                        >
                            <Copy class="w-3 h-3" />
                            <span>{{ copiedField === 'oauth' ? 'Copied' : 'Copy' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Credential & Settings Form -->
                <form class="space-y-4" @submit.prevent="saveConfiguration">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div v-for="field in activeIntegration.schema" :key="field.key">
                            <label class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1.5">
                                <span>
                                    {{ field.label }}
                                    <span v-if="field.required" class="text-rose-600">*</span>
                                </span>
                                <span
                                    v-if="field.secret && activeIntegration.secret_fingerprints?.[field.key]?.configured"
                                    class="inline-flex items-center gap-1 text-[11px] text-emerald-600"
                                >
                                    <CheckCircle2 class="w-3 h-3" />
                                    Configured ({{ activeIntegration.secret_fingerprints[field.key].masked }})
                                </span>
                            </label>

                            <select
                                v-if="field.type === 'select'"
                                v-model="formSettings[field.key]"
                                :disabled="!canManage"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none disabled:opacity-60"
                            >
                                <option v-for="opt in field.options" :key="opt.value" :value="opt.value">
                                    {{ opt.label }}
                                </option>
                            </select>

                            <input
                                v-else-if="field.secret"
                                v-model="formSecrets[field.key]"
                                type="password"
                                autocomplete="new-password"
                                :disabled="!canManage"
                                :placeholder="
                                    activeIntegration.secret_fingerprints?.[field.key]?.configured
                                        ? activeIntegration.secret_fingerprints[field.key].masked + ' (leave blank to keep)'
                                        : (field.placeholder ?? '')
                                "
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none disabled:opacity-60"
                            />

                            <input
                                v-else
                                v-model="formSettings[field.key]"
                                type="text"
                                :disabled="!canManage"
                                :placeholder="field.placeholder ?? ''"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none disabled:opacity-60"
                            />
                        </div>
                    </div>

                    <div v-if="canManage" class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200">
                        <div class="flex items-center gap-2 text-xs text-slate-500">
                            <KeyRound class="w-3.5 h-3.5 text-indigo-600" />
                            <span>Secrets are encrypted at rest and never exposed to client JavaScript.</span>
                        </div>

                        <div class="flex items-center gap-2.5">
                            <a
                                v-if="activeIntegration.supports_oauth && formSettings.provider_type !== 'imap_smtp'"
                                :href="`/settings/integrations/${activeIntegration.provider}/oauth/redirect`"
                                class="px-4 py-2 rounded-lg text-xs font-semibold bg-sky-600 hover:bg-sky-500 text-white transition-colors"
                            >
                                Authorize with OAuth
                            </a>
                            <button
                                type="submit"
                                :disabled="saving"
                                class="px-4 py-2 rounded-lg text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white transition-colors"
                            >
                                {{ saving ? 'Saving...' : 'Save Configuration' }}
                            </button>
                        </div>
                    </div>
                </form>

                <!-- PostgreSQL Schema Provision & Primary Database Switch -->
                <div
                    v-if="activeIntegration.provider === 'postgresql' && canManage && isAdmin"
                    class="rounded-xl border border-indigo-200 bg-slate-50 p-5 space-y-4"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-2.5">
                            <Database class="w-5 h-5 text-indigo-600 shrink-0 mt-0.5" />
                            <div>
                                <h3 class="text-sm font-semibold text-slate-900">Initialize Tables & Switch Primary Database</h3>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    Active primary database:
                                    <code class="text-indigo-700">{{ databaseStatus.driver }}</code>
                                    ({{ databaseStatus.host ? `${databaseStatus.database}@${databaseStatus.host}` : databaseStatus.database }})
                                </p>
                            </div>
                        </div>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-full text-[11px] font-medium border',
                                activeIntegration.status === 'connected'
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    : 'bg-slate-100 text-slate-500 border-slate-300',
                            ]"
                        >
                            {{ activeIntegration.status === 'connected' ? 'Ready to Initialize' : 'Test Connection First' }}
                        </span>
                    </div>

                    <p class="text-xs text-slate-700 leading-relaxed">
                        Once <strong>Test Connection</strong> succeeds, clicking the button below will automatically create all required system tables &amp; columns in this PostgreSQL database, preserve your current administrator login and encrypted integration credentials, and switch the platform to run on PostgreSQL.
                    </p>

                    <label class="flex items-start gap-2 text-xs text-slate-700">
                        <input
                            v-model="confirmPostgresSwitch"
                            type="checkbox"
                            :disabled="activeIntegration.status !== 'connected' || provisioning"
                            class="mt-0.5 rounded border-slate-300 bg-white text-indigo-600 disabled:opacity-50"
                        />
                        <span>I confirm creating all system tables in the connected PostgreSQL database and switching the primary database connection.</span>
                    </label>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            :disabled="activeIntegration.status !== 'connected' || !confirmPostgresSwitch || provisioning"
                            class="px-4 py-2 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white transition-colors"
                            @click="provisionPostgres"
                        >
                            {{ provisioning ? 'Creating Tables & Switching...' : 'Initialize Tables & Switch to PostgreSQL' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
