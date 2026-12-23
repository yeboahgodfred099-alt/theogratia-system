<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface AssetRow {
    id: number;
    asset_category: string;
    title: string | null;
    url: string | null;
    original_filename: string | null;
    file_size: number;
    brief: { id: number; reference_number: string; project_name: string } | null;
    created_at: string;
}

defineProps<{
    assets: AssetRow[];
}>();
</script>

<template>
    <Head title="Creative Assets" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 3 · Creative Assets Library</h1>
        </template>

        <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
            <div v-if="assets.length === 0" class="p-6 text-sm text-slate-500">
                No creative assets stored yet.
            </div>
            <table v-else class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Asset</th>
                        <th class="px-5 py-3">Category</th>
                        <th class="px-5 py-3">Creative Brief</th>
                        <th class="px-5 py-3 text-right">Access</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="a in assets" :key="a.id">
                        <td class="px-5 py-3 text-slate-900 font-medium">{{ a.title ?? a.original_filename }}</td>
                        <td class="px-5 py-3 text-xs text-slate-700">{{ a.asset_category.replace('_', ' ') }}</td>
                        <td class="px-5 py-3 text-xs">
                            <Link v-if="a.brief" :href="`/creative-brief/briefs/${a.brief.id}`" class="text-indigo-600 hover:text-indigo-700">
                                {{ a.brief.reference_number }} · {{ a.brief.project_name }}
                            </Link>
                        </td>
                        <td class="px-5 py-3 text-right text-xs">
                            <a v-if="a.url" :href="a.url" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:text-indigo-700">Open URL</a>
                            <a v-else :href="`/creative-brief/assets/${a.id}/download`" class="text-indigo-600 hover:text-indigo-700">Download</a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
