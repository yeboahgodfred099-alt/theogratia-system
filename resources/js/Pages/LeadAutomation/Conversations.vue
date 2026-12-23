<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Bot, MessageSquare } from '@lucide/vue';

interface ConversationRow {
    key: string;
    id: number;
    channel: string;
    channel_label: string;
    contact_name: string;
    identifier: string;
    status: string;
    ai_auto_reply: boolean;
    last_message_at: string | null;
    href: string;
}

defineProps<{
    activeChannel: string;
    conversations: ConversationRow[];
}>();

const channels = [
    { key: 'all', label: 'All Channels' },
    { key: 'whatsapp', label: 'WhatsApp' },
    { key: 'telegram', label: 'Telegram' },
    { key: 'facebook', label: 'Facebook Messenger' },
    { key: 'instagram', label: 'Instagram' },
    { key: 'email', label: 'Email' },
];

function selectChannel(ch: string) {
    router.get('/lead-automation/conversations', ch === 'all' ? {} : { channel: ch });
}

function formatTimestamp(iso: string | null): string {
    if (!iso) return '—';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '—';
    return date.toLocaleString([], {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}
</script>

<template>
    <Head title="Conversations" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 1 · All Channel Conversations</h1>
        </template>

        <div class="space-y-4">
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="ch in channels"
                    :key="ch.key"
                    type="button"
                    :class="[
                        'px-3.5 py-1.5 rounded-lg text-xs font-medium border',
                        activeChannel === ch.key
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                    ]"
                    @click="selectChannel(ch.key)"
                >
                    {{ ch.label }}
                </button>
            </div>

            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div v-if="conversations.length === 0" class="p-8 text-center text-sm text-slate-500">
                    No conversations found for this channel filter yet.
                </div>
                <table v-else class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Channel</th>
                            <th class="px-5 py-3">Contact</th>
                            <th class="px-5 py-3">Identifier</th>
                            <th class="px-5 py-3">AI Auto-Reply</th>
                            <th class="px-5 py-3">Last Activity</th>
                            <th class="px-5 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="conv in conversations" :key="conv.key" class="hover:bg-slate-50">
                            <td class="px-5 py-3">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200">
                                    <MessageSquare class="w-3 h-3" />
                                    <span>{{ conv.channel_label }}</span>
                                </span>
                            </td>
                            <td class="px-5 py-3 font-medium text-slate-900">{{ conv.contact_name }}</td>
                            <td class="px-5 py-3 text-xs font-mono text-slate-700">{{ conv.identifier }}</td>
                            <td class="px-5 py-3">
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium border',
                                        conv.ai_auto_reply
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : 'bg-slate-100 text-slate-600 border-slate-200',
                                    ]"
                                >
                                    <Bot class="w-3 h-3" />
                                    <span>{{ conv.ai_auto_reply ? 'On' : 'Paused' }}</span>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ formatTimestamp(conv.last_message_at) }}</td>
                            <td class="px-5 py-3 text-right">
                                <Link
                                    :href="conv.href"
                                    class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white"
                                >
                                    Open Chat
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
