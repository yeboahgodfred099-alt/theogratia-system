<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface EventRow {
    id: number;
    status: string;
    error_message: string | null;
    created_at: string | null;
}

interface DeliveryRow {
    id: number;
    status: string;
    external_message_id: string | null;
    error_message: string | null;
    occurred_at: string | null;
}

defineProps<{
    activeChannel: string;
    events: EventRow[];
    deliveries: DeliveryRow[];
}>();

const channels = ['whatsapp', 'telegram', 'facebook', 'instagram', 'email'];

function selectChannel(ch: string) {
    router.get('/lead-automation/logs', { channel: ch });
}
</script>

<template>
    <Head title="Automation Logs" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 1 · Channel Automation Logs</h1>
        </template>

        <div class="space-y-5">
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="ch in channels"
                    :key="ch"
                    type="button"
                    :class="[
                        'px-3.5 py-1.5 rounded-lg text-xs font-medium border capitalize',
                        activeChannel === ch
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                    ]"
                    @click="selectChannel(ch)"
                >
                    {{ ch }}
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-200 text-sm font-semibold text-slate-900">
                        Webhook / Sync Events ({{ activeChannel }})
                    </div>
                    <div v-if="events.length === 0" class="p-5 text-xs text-slate-500">No events logged yet.</div>
                    <ul v-else class="divide-y divide-slate-200 text-xs">
                        <li v-for="ev in events" :key="ev.id" class="p-4 space-y-1">
                            <div class="flex justify-between">
                                <span class="font-medium text-slate-900">Event #{{ ev.id }}</span>
                                <span class="text-indigo-700">{{ ev.status }}</span>
                            </div>
                            <div v-if="ev.error_message" class="text-rose-700">{{ ev.error_message }}</div>
                            <div class="text-slate-400">{{ ev.created_at }}</div>
                        </li>
                    </ul>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-200 text-sm font-semibold text-slate-900">
                        Delivery Logs ({{ activeChannel }})
                    </div>
                    <div v-if="deliveries.length === 0" class="p-5 text-xs text-slate-500">No deliveries logged yet.</div>
                    <ul v-else class="divide-y divide-slate-200 text-xs">
                        <li v-for="del in deliveries" :key="del.id" class="p-4 space-y-1">
                            <div class="flex justify-between">
                                <span class="font-medium text-slate-900">{{ del.external_message_id ?? `Log #${del.id}` }}</span>
                                <span :class="del.status === 'failed' ? 'text-rose-700' : 'text-emerald-700'">{{ del.status }}</span>
                            </div>
                            <div v-if="del.error_message" class="text-rose-700">{{ del.error_message }}</div>
                            <div class="text-slate-400">{{ del.occurred_at }}</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
