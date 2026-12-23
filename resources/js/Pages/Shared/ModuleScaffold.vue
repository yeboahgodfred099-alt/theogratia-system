<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps<{
    title: string;
    module: string;
    phase: string;
    description: string;
    path: string;
}>();
</script>

<template>
    <Head :title="title" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">{{ module }} · {{ title }}</h1>
        </template>

        <div class="max-w-3xl rounded-xl bg-white border border-slate-200 p-6 space-y-4">
            <div class="flex items-center justify-between gap-4">
                <h2 class="text-lg font-semibold text-slate-900">{{ title }}</h2>
                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200">
                    Scheduled: {{ phase }}
                </span>
            </div>
            <p class="text-sm text-slate-700 leading-relaxed">
                {{ description }}
            </p>
            <div class="rounded-lg bg-white border border-slate-200 px-4 py-3 text-xs text-slate-500">
                Route <code class="text-indigo-700">/{{ path }}</code> is active and RBAC-protected in Phase 1. Full module models, migrations, queues, and interactive workflows will be implemented in {{ phase }}.
            </div>
        </div>
    </AppLayout>
</template>
