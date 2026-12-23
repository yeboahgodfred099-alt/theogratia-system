<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { ArrowRight, Bot, MessageSquare } from '@lucide/vue';

interface ChannelStat {
    channel: string;
    name: string;
    href: string;
    queue: string;
    integration_status: string;
    agent_enabled: boolean;
    contacts: number;
    conversations: number;
    messages: number;
    failed: number;
}

defineProps<{
    channels: ChannelStat[];
}>();
</script>

<template>
    <Head title="Lead & Enquiry Overview" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 1 · Lead & Enquiry Automation</h1>
        </template>

        <div class="space-y-6">
            <div class="rounded-xl bg-white border border-slate-200 p-4 text-xs text-slate-700">
                Each communication channel operates with its own isolated database tables (`*_contacts`, `*_conversations`, `*_messages`), dedicated queue worker (`whatsapp`, `telegram`, `facebook`, `instagram`, `email`), and independent AI agent configuration.
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div
                    v-for="ch in channels"
                    :key="ch.channel"
                    class="rounded-xl bg-white border border-slate-200 p-5 flex flex-col justify-between space-y-4"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <MessageSquare class="w-4 h-4 text-indigo-600" />
                                <h2 class="text-base font-semibold text-slate-900">{{ ch.name }}</h2>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-300">
                                {{ ch.integration_status.replace('_', ' ') }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 text-xs">
                            <div class="rounded-lg bg-white border border-slate-200 p-2.5">
                                <div class="text-slate-500">Contacts</div>
                                <div class="text-base font-semibold text-slate-900">{{ ch.contacts }}</div>
                            </div>
                            <div class="rounded-lg bg-white border border-slate-200 p-2.5">
                                <div class="text-slate-500">Conversations</div>
                                <div class="text-base font-semibold text-slate-900">{{ ch.conversations }}</div>
                            </div>
                            <div class="rounded-lg bg-white border border-slate-200 p-2.5">
                                <div class="text-slate-500">Messages</div>
                                <div class="text-base font-semibold text-slate-900">{{ ch.messages }}</div>
                            </div>
                            <div class="rounded-lg bg-white border border-slate-200 p-2.5">
                                <div class="text-slate-500">Failed</div>
                                <div :class="['text-base font-semibold', ch.failed > 0 ? 'text-rose-600' : 'text-emerald-600']">
                                    {{ ch.failed }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-200 text-xs">
                        <span class="inline-flex items-center gap-1.5 text-slate-500">
                            <Bot class="w-3.5 h-3.5" />
                            <span>Queue: <code class="text-slate-800">{{ ch.queue }}</code> · AI {{ ch.agent_enabled ? 'On' : 'Off' }}</span>
                        </span>
                        <Link :href="ch.href" class="inline-flex items-center gap-1 font-medium text-indigo-600 hover:text-indigo-700">
                            <span>Open</span>
                            <ArrowRight class="w-3.5 h-3.5" />
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
