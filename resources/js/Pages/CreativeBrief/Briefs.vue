<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';

interface BriefRow {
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
    assets_count: number;
    revisions_count: number;
}

interface ApprovedProjectOption {
    id: number;
    reference_number: string;
    project_title: string;
    client_name: string;
    project_category?: string;
    description: string;
    deadline: string | null;
    project_tag?: string;
    tag_label?: string;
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

interface TemplateOption {
    id: number;
    name: string;
    service_type: string;
    description: string | null;
}

const props = defineProps<{
    briefs: BriefRow[];
    approvedProjects: ApprovedProjectOption[];
    projectsAwaitingBrief: AwaitingProject[];
    templates: TemplateOption[];
    preselectedProjectId: number | null;
    activeStatus: string;
    search: string;
    statuses: string[];
    teamMembers: { id: number; name: string }[];
}>();

const { can } = usePermissions();
const canCreate = computed(() => can('creative_brief.create'));

const showForm = ref(Boolean(props.preselectedProjectId));
const searchText = ref(props.search);

const preselectedProject = props.approvedProjects.find((p) => p.id === props.preselectedProjectId) ?? props.approvedProjects[0];

const form = useForm({
    project_request_id: preselectedProject?.id ?? ('' as number | ''),
    template_id: props.templates[0]?.id ?? ('' as number | ''),
    project_name: preselectedProject?.project_title ?? '',
    description: preselectedProject?.description ?? '',
    final_delivery_deadline: preselectedProject?.deadline ?? '',
    creative_lead_id: null as number | null,
});

function onProjectSelect() {
    const p = props.approvedProjects.find((item) => item.id === Number(form.project_request_id));
    if (p) {
        form.project_name = p.project_title;
        form.description = p.description;
        form.final_delivery_deadline = p.deadline ?? '';
    }
}

function filterStatus(status: string) {
    router.get('/creative-brief/briefs', {
        ...(status ? { status } : {}),
        ...(searchText.value ? { q: searchText.value } : {}),
    }, { preserveState: true });
}

function assignRequirementsForProject(projectId: number) {
    form.project_request_id = projectId;
    onProjectSelect();
    showForm.value = true;
}

function submitBrief() {
    form.post('/creative-brief/briefs', {
        onSuccess: () => {
            showForm.value = false;
        },
    });
}
</script>

<template>
    <Head title="Creative Briefs" />

    <AppLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4 w-full">
                <h1 class="text-base font-semibold text-slate-900">Module 3 · Part B — Project-Specific Creative Briefs</h1>
                <button
                    v-if="canCreate"
                    type="button"
                    class="px-3.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white"
                    @click="showForm = !showForm"
                >
                    {{ showForm ? 'Close Form' : '+ Create Brief for Approved Project' }}
                </button>
            </div>
        </template>

        <div class="space-y-6">
            <form
                v-if="showForm"
                class="rounded-xl bg-white border border-slate-200 p-6 space-y-4"
                @submit.prevent="submitBrief"
            >
                <h2 class="text-sm font-semibold text-slate-900">Create Brief from Approved Project &amp; Template</h2>
                <div v-if="approvedProjects.length === 0" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-700">
                    No approved Module 2 projects available yet. A project must have Internal Approval before a Creative Brief can be created.
                </div>
                <template v-else>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs text-slate-700 mb-1">Approved Project (Module 2) *</label>
                            <select
                                v-model="form.project_request_id"
                                required
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                @change="onProjectSelect"
                            >
                                <option v-for="p in approvedProjects" :key="p.id" :value="p.id">
                                    {{ p.reference_number }} — {{ p.project_title }} ({{ p.client_name }})
                                </option>
                            </select>
                            <p v-if="form.errors.project_request_id" class="mt-1 text-xs text-rose-600">{{ form.errors.project_request_id }}</p>
                        </div>
                        <div>
                            <label class="block text-xs text-slate-700 mb-1">Creative Brief Template (Part A) *</label>
                            <select
                                v-model="form.template_id"
                                required
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            >
                                <option v-for="t in templates" :key="t.id" :value="t.id">
                                    {{ t.name }} ({{ t.service_type }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <input v-model="form.project_name" type="text" required placeholder="Brief Title *" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                        <input v-model="form.final_delivery_deadline" type="date" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                        <select v-model="form.creative_lead_id" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900">
                            <option :value="null">Assign Creative Lead (Optional)</option>
                            <option v-for="m in teamMembers" :key="m.id" :value="m.id">{{ m.name }}</option>
                        </select>
                    </div>

                    <textarea v-model="form.description" rows="2" placeholder="Brief Summary / Scope Context" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />

                    <div class="flex justify-end">
                        <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white">
                            Load Template &amp; Initialize Brief
                        </button>
                    </div>
                </template>
            </form>

            <!-- Approved Projects Waiting for Requirements -->
            <div v-if="projectsAwaitingBrief.length > 0" class="rounded-xl bg-white border border-sky-200 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-sky-100 bg-sky-50/50 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Projects Waiting for Creative Requirements</h2>
                        <p class="text-xs text-slate-500">Assign a Creative Brief Template to move these projects to Brief In Progress.</p>
                    </div>
                </div>
                <div class="divide-y divide-slate-200">
                    <div
                        v-for="p in projectsAwaitingBrief"
                        :key="p.id"
                        class="px-5 py-3 flex flex-wrap items-center justify-between gap-3"
                    >
                        <div>
                            <span class="font-mono text-xs text-indigo-700">{{ p.reference_number }}</span>
                            <span class="text-sm font-medium text-slate-900 ml-2">{{ p.project_title }}</span>
                            <span class="ml-2 px-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-50 text-sky-700 border border-sky-200">
                                {{ p.tag_label }}
                            </span>
                            <div class="text-xs text-slate-500 mt-0.5">
                                {{ p.client_name }} · {{ p.project_category }}
                                <template v-if="p.deadline"> · Deadline: {{ p.deadline }}</template>
                            </div>
                        </div>
                        <button
                            v-if="canCreate"
                            type="button"
                            class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white"
                            @click="assignRequirementsForProject(p.id)"
                        >
                            Assign Requirements
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="st in ['', ...statuses]"
                        :key="st || 'all'"
                        type="button"
                        :class="[
                            'px-2.5 py-1 rounded-lg text-xs font-medium border capitalize',
                            activeStatus === st
                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                        ]"
                        @click="filterStatus(st)"
                    >
                        {{ st ? st.replaceAll('_', ' ') : 'All' }}
                    </button>
                </div>
                <form @submit.prevent="filterStatus(activeStatus)">
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Search brief ref or name..."
                        class="rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs text-slate-900"
                    />
                </form>
            </div>

            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div v-if="briefs.length === 0" class="p-6 text-sm text-slate-500">
                    No creative briefs found.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Reference</th>
                                <th class="px-5 py-3">Project / Template</th>
                                <th class="px-5 py-3">Completeness</th>
                                <th class="px-5 py-3">Lead Approval Status</th>
                                <th class="px-5 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="b in briefs" :key="b.id" class="hover:bg-slate-100">
                                <td class="px-5 py-3.5 font-mono text-xs text-indigo-700">
                                    {{ b.reference_number }}
                                    <span v-if="b.project_reference" class="block text-[10px] text-slate-400">{{ b.project_reference }}</span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="font-medium text-slate-900">{{ b.project_name }}</div>
                                    <div class="text-xs text-slate-500">{{ b.client_name }} · {{ b.template_name ?? 'No template' }}</div>
                                </td>
                                <td class="px-5 py-3.5 text-xs">
                                    <span :class="b.is_complete ? 'text-emerald-700 font-semibold' : 'text-amber-700'">
                                        {{ b.completion_percentage }}% ({{ b.is_complete ? 'All Mandatory Met' : 'Incomplete' }})
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="px-2 py-0.5 rounded-full text-xs bg-slate-100 text-slate-800 border border-slate-300">
                                        {{ b.status.replaceAll('_', ' ') }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <Link :href="`/creative-brief/briefs/${b.id}`" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                                        Complete / Review →
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
