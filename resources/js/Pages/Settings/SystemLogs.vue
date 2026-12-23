<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface AuditRow {
    id: number;
    action: string;
    module: string;
    summary: string;
    ip_address: string | null;
    actor: { name: string; email: string } | null;
    created_at: string;
}

interface FailedJobRow {
    id: number;
    uuid: string;
    connection: string;
    queue: string;
    failed_at: string;
    exception_excerpt: string;
}

interface AIErrorRow {
    id: number;
    channel: string;
    model: string;
    status: string;
    error_message: string | null;
    created_at: string;
}

interface IntegrationStatusRow {
    provider: string;
    display_name: string;
    status: string;
    last_error: string | null;
}

defineProps<{
    logs: AuditRow[];
    failedJobs: FailedJobRow[];
    aiErrors: AIErrorRow[];
    integrationStatuses: IntegrationStatusRow[];
    activeModule: string;
}>();

function filterModule(moduleName: string) {
    router.get('/settings/logs', moduleName ? { module: moduleName } : {}, { preserveState: true });
}

function retryJob(uuid: string) {
    router.post(`/settings/logs/failed-jobs/${uuid}/retry`, {}, { preserveScroll: true });
}

function forgetJob(uuid: string) {
    router.delete(`/settings/logs/failed-jobs/${uuid}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="System Logs" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Settings · System Monitoring & Audit Logs</h1>
        </template>

        <div class="space-y-6">
            <!-- Integration Connectivity Snapshot -->
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2.5">
                <div
                    v-for="item in integrationStatuses"
                    :key="item.provider"
                    class="rounded-xl bg-white border border-slate-200 p-3 text-xs"
                >
                    <div class="font-semibold text-slate-900 truncate">{{ item.provider.toUpperCase() }}</div>
                    <div class="mt-1 text-[11px] text-slate-500">{{ item.status.replace('_', ' ') }}</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-for="mod in ['', 'auth', 'settings', 'integrations', 'ai', 'lead_automation', 'project_intake', 'creative_brief']"
                    :key="mod || 'all'"
                    type="button"
                    :class="[
                        'px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors',
                        activeModule === mod
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                    ]"
                    @click="filterModule(mod)"
                >
                    {{ mod ? mod.replace('_', ' ') : 'All Modules' }}
                </button>
            </div>

            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200">
                    <h2 class="text-sm font-semibold text-slate-900">Audit Trail (Secrets Redacted)</h2>
                </div>
                <div v-if="logs.length === 0" class="p-6 text-sm text-slate-500">
                    No audit entries match the current filter.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Timestamp</th>
                                <th class="px-5 py-3">Module / Action</th>
                                <th class="px-5 py-3">Summary</th>
                                <th class="px-5 py-3">Actor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="log in logs" :key="log.id">
                                <td class="px-5 py-3 text-xs text-slate-500 whitespace-nowrap">{{ log.created_at }}</td>
                                <td class="px-5 py-3">
                                    <span class="text-xs font-medium text-indigo-700 block">{{ log.module }}</span>
                                    <span class="text-xs text-slate-400">{{ log.action }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-800">{{ log.summary }}</td>
                                <td class="px-5 py-3 text-xs text-slate-500">
                                    {{ log.actor ? `${log.actor.name} (${log.actor.email})` : 'System' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200">
                        <h2 class="text-sm font-semibold text-slate-900">Failed Queue Jobs</h2>
                    </div>
                    <div v-if="failedJobs.length === 0" class="p-6 text-sm text-emerald-300/90">
                        No failed jobs recorded.
                    </div>
                    <div v-else class="divide-y divide-slate-200">
                        <div v-for="job in failedJobs" :key="job.id" class="p-4 text-xs space-y-2">
                            <div class="flex justify-between text-slate-700 font-medium">
                                <span>Queue: {{ job.queue }} ({{ job.connection }})</span>
                                <span class="text-slate-400">{{ job.failed_at }}</span>
                            </div>
                            <p class="text-rose-700 font-mono">{{ job.exception_excerpt }}</p>
                            <div class="flex gap-2">
                                <button type="button" class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-700 border border-indigo-200" @click="retryJob(job.uuid)">
                                    Retry
                                </button>
                                <button type="button" class="px-2.5 py-1 rounded bg-rose-600/20 text-rose-700 border border-rose-200" @click="forgetJob(job.uuid)">
                                    Discard
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200">
                        <h2 class="text-sm font-semibold text-slate-900">Recent AI Request Errors & Fallbacks</h2>
                    </div>
                    <div v-if="aiErrors.length === 0" class="p-6 text-sm text-emerald-300/90">
                        No AI errors recorded.
                    </div>
                    <div v-else class="divide-y divide-slate-200">
                        <div v-for="err in aiErrors" :key="err.id" class="p-4 text-xs space-y-1">
                            <div class="flex justify-between text-slate-700 font-medium">
                                <span class="uppercase">{{ err.channel }} · {{ err.model }}</span>
                                <span class="text-amber-700">{{ err.status }}</span>
                            </div>
                            <p class="text-rose-700">{{ err.error_message }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
