<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Activity, ArrowRight, CheckCircle2, Database, Radio, Users } from '@lucide/vue';

interface ModuleSummary {
    key: string;
    name: string;
    status: string;
    description: string;
    href: string;
}

interface ActivityItem {
    id: number;
    action: string;
    module: string;
    summary: string;
    actor: string;
    created_at: string;
}

defineProps<{
    systemHealth: {
        databaseDriver: string;
        databaseConnected: boolean;
        queueDriver: string;
        pendingJobs: number;
        failedJobs: number;
        broadcastDriver: string;
        activeUsers: number;
    };
    modules: ModuleSummary[];
    recentActivity: ActivityItem[];
}>();

const lastPing = ref<{ message: string; triggeredBy: string; timestamp: string } | null>(null);
const pinging = ref(false);

function sendPing() {
    pinging.value = true;
    router.post('/dashboard/ping-reverb', {}, {
        preserveScroll: true,
        onFinish: () => {
            pinging.value = false;
        },
    });
}

onMounted(() => {
    window.Echo?.private('system.monitoring').listen('.system.ping', (payload: { message: string; triggeredBy: string; timestamp: string }) => {
        lastPing.value = payload;
    });
});

onUnmounted(() => {
    window.Echo?.leave('system.monitoring');
});
</script>

<template>
    <Head title="Main Dashboard" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Main Dashboard</h1>
        </template>

        <div class="space-y-6">
            <!-- System Health Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wider text-slate-500">Database</span>
                        <Database class="w-4 h-4 text-indigo-600" />
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <CheckCircle2 v-if="systemHealth.databaseConnected" class="w-4 h-4 text-emerald-600" />
                        <span class="text-lg font-semibold text-slate-900">{{ systemHealth.databaseDriver.toUpperCase() }}</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ systemHealth.databaseConnected ? 'Connection healthy' : 'Connection error' }}
                    </p>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wider text-slate-500">Queue Pipeline</span>
                        <Activity class="w-4 h-4 text-indigo-600" />
                    </div>
                    <div class="mt-2 text-lg font-semibold text-slate-900">
                        {{ systemHealth.pendingJobs }} Pending
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        Driver: {{ systemHealth.queueDriver }} · Failed: {{ systemHealth.failedJobs }}
                    </p>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wider text-slate-500">Real-Time Layer</span>
                        <Radio class="w-4 h-4 text-indigo-600" />
                    </div>
                    <div class="mt-2 text-lg font-semibold text-slate-900 uppercase">
                        {{ systemHealth.broadcastDriver }}
                    </div>
                    <button
                        type="button"
                        :disabled="pinging"
                        class="mt-1 text-xs font-medium text-indigo-600 hover:text-indigo-700"
                        @click="sendPing"
                    >
                        {{ pinging ? 'Dispatching ping...' : 'Dispatch Reverb test ping →' }}
                    </button>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wider text-slate-500">Active Users</span>
                        <Users class="w-4 h-4 text-indigo-600" />
                    </div>
                    <div class="mt-2 text-lg font-semibold text-slate-900">
                        {{ systemHealth.activeUsers }}
                    </div>
                    <p class="mt-1 text-xs text-slate-500">RBAC-protected workspace</p>
                </div>
            </div>

            <div
                v-if="lastPing"
                class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-700"
            >
                <span class="font-semibold">Live Reverb Event Received:</span>
                {{ lastPing.message }} (by {{ lastPing.triggeredBy }} at {{ lastPing.timestamp }})
            </div>

            <!-- Modules Overview -->
            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500 mb-3">
                    Platform Modules
                </h2>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <div
                        v-for="mod in modules"
                        :key="mod.key"
                        class="rounded-xl bg-white border border-slate-200 p-5 flex flex-col justify-between"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-base font-semibold text-slate-900">{{ mod.name }}</h3>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-300">
                                    {{ mod.status }}
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-slate-500 leading-relaxed">
                                {{ mod.description }}
                            </p>
                        </div>
                        <Link
                            :href="mod.href"
                            class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-700"
                        >
                            <span>Open module</span>
                            <ArrowRight class="w-4 h-4" />
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Recent System Activity -->
            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Recent System Activity</h2>
                    <Link href="/settings/logs" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                        View all logs
                    </Link>
                </div>
                <div v-if="recentActivity.length === 0" class="p-6 text-sm text-slate-500">
                    No activity recorded yet.
                </div>
                <ul v-else class="divide-y divide-slate-200">
                    <li v-for="item in recentActivity" :key="item.id" class="px-5 py-3.5 flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-sm text-slate-800 truncate">{{ item.summary }}</p>
                            <p class="text-xs text-slate-500">
                                {{ item.module }} · {{ item.action }} · by {{ item.actor }}
                            </p>
                        </div>
                        <span class="text-xs text-slate-400 shrink-0">{{ item.created_at }}</span>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
