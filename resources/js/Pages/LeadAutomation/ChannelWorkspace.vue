<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { Bot, RefreshCw, Search, Send } from '@lucide/vue';

interface ConversationRow {
    id: number;
    status: string;
    subject?: string;
    ai_auto_reply: boolean;
    last_message_at: string | null;
    contact: {
        id: number;
        display_name: string;
        identifier: string;
    };
}

interface MessageRow {
    id: number;
    direction: 'inbound' | 'outbound';
    message_type: string;
    subject?: string | null;
    message_content: string | null;
    ai_generated: boolean;
    ai_model: string | null;
    delivery_status: string;
    processing_status: string;
    error_message: string | null;
    created_at: string;
}

const props = defineProps<{
    channel: 'whatsapp' | 'telegram' | 'facebook' | 'instagram' | 'email';
    channelTitle: string;
    channelSubtitle: string;
    search: string;
    stats: {
        contacts: number;
        conversations: number;
        messages: number;
        failed_messages: number;
        webhook_events: number;
    };
    conversations: ConversationRow[];
    activeConversation: ConversationRow | null;
    messages: MessageRow[];
}>();

const { can } = usePermissions();
const canReply = computed(() => can('leads.reply'));
const canManage = computed(() => can('leads.manage'));

const searchQuery = ref(props.search);

const replyForm = useForm({
    message: '',
});

function applySearch() {
    router.get(`/lead-automation/${props.channel}`, searchQuery.value ? { q: searchQuery.value } : {}, {
        preserveState: true,
    });
}

function selectConversation(id: number) {
    router.get(`/lead-automation/${props.channel}`, {
        ...(searchQuery.value ? { q: searchQuery.value } : {}),
        conversation: id,
    }, { preserveState: true });
}

function sendReply() {
    if (!props.activeConversation || !canReply.value) return;
    replyForm.post(`/lead-automation/${props.channel}/conversations/${props.activeConversation.id}/reply`, {
        preserveScroll: true,
        onSuccess: () => replyForm.reset(),
    });
}

function toggleAi() {
    if (!props.activeConversation || !canManage.value) return;
    router.post(`/lead-automation/${props.channel}/conversations/${props.activeConversation.id}/toggle-ai`, {}, { preserveScroll: true });
}

function retryMessage(messageId: number) {
    if (!canManage.value) return;
    router.post(`/lead-automation/${props.channel}/messages/${messageId}/retry`, {}, { preserveScroll: true });
}

function syncEmail() {
    router.post('/lead-automation/email/sync', {}, { preserveScroll: true });
}

function formatTimestamp(iso: string | null | undefined): string {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleString([], {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

onMounted(() => {
    window.Echo?.private(`channel.${props.channel}`).listen(`.${props.channel}.updated`, () => {
        router.reload({ only: ['conversations', 'activeConversation', 'messages', 'stats'] });
    });
});

onUnmounted(() => {
    window.Echo?.leave(`channel.${props.channel}`);
});
</script>

<template>
    <Head :title="channelTitle" />

    <AppLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-base font-semibold text-slate-900">{{ channelTitle }}</h1>
                    <p class="text-[11px] text-slate-500">{{ channelSubtitle }}</p>
                </div>
            </div>
        </template>

        <div class="space-y-4">
            <!-- Channel Stats -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                <div class="rounded-xl bg-white border border-slate-200 px-4 py-3">
                    <div class="text-[11px] text-slate-500">Contacts</div>
                    <div class="text-lg font-semibold text-slate-900">{{ stats.contacts }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 px-4 py-3">
                    <div class="text-[11px] text-slate-500">Conversations</div>
                    <div class="text-lg font-semibold text-slate-900">{{ stats.conversations }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 px-4 py-3">
                    <div class="text-[11px] text-slate-500">Messages</div>
                    <div class="text-lg font-semibold text-slate-900">{{ stats.messages }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 px-4 py-3">
                    <div class="text-[11px] text-slate-500">Failed Deliveries</div>
                    <div :class="['text-lg font-semibold', stats.failed_messages > 0 ? 'text-rose-600' : 'text-emerald-600']">
                        {{ stats.failed_messages }}
                    </div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 px-4 py-3 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] text-slate-500">Ingested Events</div>
                        <div class="text-lg font-semibold text-slate-900">{{ stats.webhook_events }}</div>
                    </div>
                    <button
                        v-if="channel === 'email' && canManage"
                        type="button"
                        class="p-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-indigo-700"
                        title="Sync Email Inbox"
                        @click="syncEmail"
                    >
                        <RefreshCw class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <!-- Split Conversation Workspace -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 min-h-[540px]">
                <!-- Left: Channel Conversations -->
                <div class="rounded-xl bg-white border border-slate-200 flex flex-col overflow-hidden">
                    <form class="p-3 border-b border-slate-200 flex gap-2" @submit.prevent="applySearch">
                        <div class="relative flex-1">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5" />
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Search channel contacts..."
                                class="w-full rounded-lg bg-white border border-slate-300 pl-8 pr-3 py-1.5 text-xs text-slate-900"
                            />
                        </div>
                    </form>

                    <div v-if="conversations.length === 0" class="p-6 text-xs text-slate-500">
                        No {{ channel }} conversations recorded yet.
                    </div>

                    <div v-else class="divide-y divide-slate-200 overflow-y-auto flex-1">
                        <button
                            v-for="conv in conversations"
                            :key="conv.id"
                            type="button"
                            :class="[
                                'w-full text-left px-4 py-3 transition-colors',
                                activeConversation?.id === conv.id ? 'bg-indigo-600/15' : 'hover:bg-slate-100',
                            ]"
                            @click="selectConversation(conv.id)"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-slate-900 truncate">{{ conv.contact.display_name }}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">
                                    {{ conv.ai_auto_reply ? 'AI On' : 'Manual' }}
                                </span>
                            </div>
                            <div class="text-xs text-slate-500 truncate">{{ conv.subject || conv.contact.identifier }}</div>
                        </button>
                    </div>
                </div>

                <!-- Right: Conversation Thread -->
                <div class="lg:col-span-2 rounded-xl bg-white border border-slate-200 flex flex-col overflow-hidden">
                    <div v-if="!activeConversation" class="flex-1 flex items-center justify-center p-8 text-sm text-slate-400">
                        Select a {{ channel }} conversation to view its isolated message history.
                    </div>

                    <template v-else>
                        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-4">
                            <div>
                                <div class="text-sm font-semibold text-slate-900">{{ activeConversation.contact.display_name }}</div>
                                <div class="text-xs text-slate-500">{{ activeConversation.subject || activeConversation.contact.identifier }}</div>
                            </div>
                            <button
                                v-if="canManage"
                                type="button"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border',
                                    activeConversation.ai_auto_reply
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : 'bg-slate-100 text-slate-700 border-slate-300',
                                ]"
                                @click="toggleAi"
                            >
                                <Bot class="w-3.5 h-3.5" />
                                <span>{{ activeConversation.ai_auto_reply ? 'AI Auto-Reply: On' : 'AI Auto-Reply: Paused' }}</span>
                            </button>
                        </div>

                        <div class="flex-1 overflow-y-auto p-5 space-y-3 bg-slate-50">
                            <div
                                v-for="msg in messages"
                                :key="msg.id"
                                :class="[
                                    'rounded-xl px-4 py-3 max-w-[80%] text-sm space-y-1',
                                    msg.direction === 'outbound'
                                        ? 'ml-auto bg-indigo-50 border border-indigo-200 text-slate-900'
                                        : 'bg-white border border-slate-200 text-slate-800',
                                ]"
                            >
                                <div v-if="msg.subject" class="text-xs font-semibold text-indigo-700">{{ msg.subject }}</div>
                                <div class="whitespace-pre-wrap">{{ msg.message_content }}</div>
                                <div class="flex items-center justify-between gap-3 text-[10px] text-slate-500 pt-1">
                                    <span>
                                        {{ msg.ai_generated ? `AI (${msg.ai_model})` : (msg.direction === 'inbound' ? 'Customer' : 'Manual') }}
                                        · {{ msg.delivery_status }}
                                        <template v-if="formatTimestamp(msg.created_at)">
                                            · {{ formatTimestamp(msg.created_at) }}
                                        </template>
                                    </span>
                                    <button
                                        v-if="msg.delivery_status === 'failed' && canManage"
                                        type="button"
                                        class="text-rose-700 hover:text-rose-700 underline"
                                        @click="retryMessage(msg.id)"
                                    >
                                        Retry
                                    </button>
                                </div>
                                <div v-if="msg.error_message" class="text-[11px] text-rose-700">{{ msg.error_message }}</div>
                            </div>
                        </div>

                        <form v-if="canReply" class="p-3 border-t border-slate-200 flex gap-2" @submit.prevent="sendReply">
                            <input
                                v-model="replyForm.message"
                                type="text"
                                required
                                placeholder="Send a manual reply on this channel..."
                                class="flex-1 rounded-lg bg-white border border-slate-300 px-3.5 py-2 text-sm text-slate-900"
                            />
                            <button
                                type="submit"
                                :disabled="replyForm.processing"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-sm font-semibold text-white"
                            >
                                <Send class="w-4 h-4" />
                                <span>Send</span>
                            </button>
                        </form>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
