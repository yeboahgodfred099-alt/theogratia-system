<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface ContactRow {
    id: number;
    name: string;
    identifier: string;
    table: string;
    last_interaction_at: string | null;
}

defineProps<{
    activeChannel: string;
    contacts: ContactRow[];
}>();

const channels = ['whatsapp', 'telegram', 'facebook', 'instagram', 'email'];

function selectChannel(ch: string) {
    router.get('/lead-automation/contacts', { channel: ch });
}
</script>

<template>
    <Head title="Channel Contacts" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 1 · Channel-Separated Contacts</h1>
        </template>

        <div class="space-y-4">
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

            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 text-xs text-slate-500">
                    Querying isolated table: <code class="text-indigo-700">{{ activeChannel }}_contacts</code>
                </div>
                <div v-if="contacts.length === 0" class="p-6 text-sm text-slate-500">
                    No contacts stored in {{ activeChannel }}_contacts yet.
                </div>
                <table v-else class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Contact</th>
                            <th class="px-5 py-3">Channel Identifier</th>
                            <th class="px-5 py-3">Last Interaction</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="c in contacts" :key="c.id">
                            <td class="px-5 py-3 text-slate-900 font-medium">{{ c.name }}</td>
                            <td class="px-5 py-3 text-xs font-mono text-slate-700">{{ c.identifier }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ c.last_interaction_at ?? '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
