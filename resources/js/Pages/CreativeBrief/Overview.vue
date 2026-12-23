<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface BriefSummary {
    id: number;
    reference_number: string;
    project_name: string;
    client_name: string;
    template_name: string | null;
    status: string;
    is_complete: boolean;
    completion_percentage: number;
    final_delivery_deadline: string | null;
    creative_lead: string | null;
    project_reference: string | null;
}

interface AwaitingProject {
    id: number;
    reference_number: string;
    project_title: string;
    client_name: string;
    project_category: string;
    deadline: string | null;
    project_tag: string;
    tag_label: string;
}

defineProps<{
    stats: {
        total: number;
        awaiting_requirements: number;
        draft: number;
        submitted_for_review: number;
        changes_requested: number;
        ready_for_production: number;
        templates_count: number;
    };
    recentBriefs: BriefSummary[];
    projectsAwaitingBrief: AwaitingProject[];
}>();

onMounted(() => {
    window.Echo?.private('module.creative-brief').listen('.creative-brief.updated', () => {
        router.reload({ only: ['stats', 'recentBriefs'] });
    });
});

onUnmounted(() => {
    window.Echo?.leave('module.creative-brief');
});
</script>

<template>
    <Head title="Creative Brief Overview" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 3 · Creative Brief Overview</h1>
        </template>

        <div class="space-y-6">
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-7 gap-3">
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Needs Requirements</div>
                    <div class="text-2xl font-semibold text-sky-700 mt-1">{{ stats.awaiting_requirements }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Active Templates</div>
                    <div class="text-2xl font-semibold text-indigo-700 mt-1">{{ stats.templates_count }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Total Briefs</div>
                    <div class="text-2xl font-semibold text-slate-900 mt-1">{{ stats.total }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Drafts</div>
                    <div class="text-2xl font-semibold text-slate-800 mt-1">{{ stats.draft }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Awaiting Lead Review</div>
                    <div class="text-2xl font-semibold text-sky-700 mt-1">{{ stats.submitted_for_review }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Changes Requested</div>
                    <div class="text-2xl font-semibold text-amber-700 mt-1">{{ stats.changes_requested }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Ready for Production</div>
                    <div class="text-2xl font-semibold text-emerald-700 mt-1">{{ stats.ready_for_production }}</div>
                </div>
            </div>

            <div v-if="projectsAwaitingBrief.length > 0" class="rounded-xl bg-white border border-sky-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-sky-100 bg-sky-50/50 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Projects Waiting for Creative Requirements</h2>
                        <p class="text-xs text-slate-500">Internally approved Module 2 projects ready to have a Creative Brief Template assigned.</p>
                    </div>
                    <Link href="/creative-brief/briefs" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                        Open Queue →
                    </Link>
                </div>
                <div class="divide-y divide-slate-200">
                    <div
                        v-for="p in projectsAwaitingBrief"
                        :key="p.id"
                        class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3"
                    >
                        <div>
                            <span class="text-xs font-mono text-indigo-700">{{ p.reference_number }}</span>
                            <span class="text-sm font-semibold text-slate-900 ml-2">{{ p.project_title }}</span>
                            <span class="ml-2 px-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-50 text-sky-700 border border-sky-200">
                                {{ p.tag_label }}
                            </span>
                            <div class="text-xs text-slate-500 mt-0.5">
                                Client: {{ p.client_name }} · {{ p.project_category }}
                                <template v-if="p.deadline"> · Deadline: {{ p.deadline }}</template>
                            </div>
                        </div>
                        <Link
                            :href="`/creative-brief/briefs?project_id=${p.id}`"
                            class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white"
                        >
                            Assign Requirements →
                        </Link>
                    </div>
                </div>
            </div>

            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Recent Project-Specific Creative Briefs</h2>
                    <div class="flex gap-4 text-xs font-medium">
                        <Link href="/creative-brief/templates" class="text-slate-700 hover:text-slate-900">
                            Manage Templates
                        </Link>
                        <Link href="/creative-brief/briefs" class="text-indigo-600 hover:text-indigo-700">
                            Manage all briefs →
                        </Link>
                    </div>
                </div>
                <div v-if="recentBriefs.length === 0" class="p-6 text-sm text-slate-500">
                    No creative briefs created yet. Open an approved Module 2 Project and select a template to begin.
                </div>
                <div v-else class="divide-y divide-slate-200">
                    <Link
                        v-for="b in recentBriefs"
                        :key="b.id"
                        :href="`/creative-brief/briefs/${b.id}`"
                        class="block px-5 py-3.5 hover:bg-slate-100 transition-colors"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <span class="text-xs font-mono text-indigo-700">{{ b.reference_number }}</span>
                                <span class="text-sm font-semibold text-slate-900 ml-2">{{ b.project_name }}</span>
                                <span v-if="b.project_reference" class="ml-2 text-[11px] text-slate-500">
                                    ({{ b.project_reference }})
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span :class="['text-xs font-medium', b.is_complete ? 'text-emerald-700' : 'text-amber-700']">
                                    {{ b.completion_percentage }}% Complete
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] bg-slate-100 text-slate-800 border border-slate-300">
                                    {{ b.status.replaceAll('_', ' ') }}
                                </span>
                            </div>
                        </div>
                        <div class="mt-1 text-xs text-slate-500">
                            Client: {{ b.client_name }}
                            <template v-if="b.template_name"> · Template: {{ b.template_name }}</template>
                            <template v-if="b.creative_lead"> · Lead: {{ b.creative_lead }}</template>
                        </div>
                    </Link>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
