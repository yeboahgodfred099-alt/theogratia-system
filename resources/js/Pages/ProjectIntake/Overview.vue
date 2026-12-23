<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { Trash2 } from '@lucide/vue';

interface RecentRequest {
    id: number;
    reference_number: string;
    enquiry_channel: string | null;
    project_title: string;
    client_name: string;
    company: string | null;
    priority: string;
    status: string;
    project_tag: string;
    tag_label: string;
    internal_approved: boolean;
    requires_creative_work: boolean;
    deadline: string | null;
    assignee: string | null;
    missing_fields: string[];
}

interface CustomField {
    id: number;
    field_key: string;
    label: string;
    field_type: string;
    is_required: boolean;
}

defineProps<{
    stats: {
        total: number;
        enquiry_review: number;
        awaiting_internal_approval: number;
        needs_creative_brief: number;
        approved: number;
        information_required: number;
    };
    recentRequests: RecentRequest[];
    configurableFields: CustomField[];
}>();

const { can } = usePermissions();
const canManage = computed(() => can('project_intake.manage'));

const fieldForm = useForm({
    label: '',
    field_type: 'text',
    is_required: false,
    options_csv: '',
});

function addField() {
    fieldForm.post('/project-intake/fields', {
        preserveScroll: true,
        onSuccess: () => fieldForm.reset(),
    });
}

function removeField(id: number) {
    router.delete(`/project-intake/fields/${id}`, { preserveScroll: true });
}

function tagClass(tag: string): string {
    switch (tag) {
        case 'ready_for_production':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'brief_in_progress':
            return 'bg-indigo-50 text-indigo-700 border-indigo-200';
        case 'needs_creative_brief':
            return 'bg-sky-50 text-sky-700 border-sky-200';
        case 'rejected':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        default:
            return 'bg-amber-50 text-amber-700 border-amber-200';
    }
}

onMounted(() => {
    window.Echo?.private('module.project-intake').listen('.project-intake.updated', () => {
        router.reload({ only: ['stats', 'recentRequests'] });
    });
});

onUnmounted(() => {
    window.Echo?.leave('module.project-intake');
});
</script>

<template>
    <Head title="Project Intake Overview" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 2 · Project Intake &amp; Approval Overview</h1>
        </template>

        <div class="space-y-6">
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Total Intakes</div>
                    <div class="text-2xl font-semibold text-slate-900 mt-1">{{ stats.total }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Enquiry Review</div>
                    <div class="text-2xl font-semibold text-sky-700 mt-1">{{ stats.enquiry_review }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Internal Approval</div>
                    <div class="text-2xl font-semibold text-indigo-700 mt-1">{{ stats.awaiting_internal_approval }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Needs Brief</div>
                    <div class="text-2xl font-semibold text-sky-700 mt-1">{{ stats.needs_creative_brief }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Approved Projects</div>
                    <div class="text-2xl font-semibold text-emerald-700 mt-1">{{ stats.approved }}</div>
                </div>
                <div class="rounded-xl bg-white border border-slate-200 p-4">
                    <div class="text-xs text-slate-500">Info Required</div>
                    <div class="text-2xl font-semibold text-rose-700 mt-1">{{ stats.information_required }}</div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                <div class="xl:col-span-2 rounded-xl bg-white border border-slate-200 overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-900">Recent Project Intakes</h2>
                        <Link href="/project-intake/requests" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                            Manage all projects →
                        </Link>
                    </div>
                    <div v-if="recentRequests.length === 0" class="p-6 text-sm text-slate-500">
                        No project intakes created yet.
                    </div>
                    <div v-else class="divide-y divide-slate-200">
                        <Link
                            v-for="req in recentRequests"
                            :key="req.id"
                            :href="`/project-intake/requests/${req.id}`"
                            class="block px-5 py-3.5 hover:bg-slate-100 transition-colors"
                        >
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <span class="text-xs font-mono text-indigo-700">{{ req.reference_number }}</span>
                                    <span class="text-sm font-semibold text-slate-900 ml-2">{{ req.project_title }}</span>
                                    <span v-if="req.enquiry_channel" class="ml-2 px-1.5 py-0.5 rounded text-[10px] uppercase bg-slate-100 text-slate-700">
                                        {{ req.enquiry_channel }}
                                    </span>
                                </div>
                                <span :class="['px-2.5 py-0.5 rounded-full text-[11px] font-medium border', tagClass(req.project_tag)]">
                                    {{ req.tag_label }}
                                </span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                                <span>{{ req.client_name }}<template v-if="req.company"> · {{ req.company }}</template></span>
                                <span :class="req.internal_approved ? 'text-emerald-700' : 'text-slate-400'">
                                    Internal Approved: {{ req.internal_approved ? 'Yes' : 'Pending' }}
                                </span>
                            </div>
                        </Link>
                    </div>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4 h-fit">
                    <h2 class="text-sm font-semibold text-slate-900">Configurable Intake Fields</h2>
                    <div v-if="configurableFields.length === 0" class="text-xs text-slate-500">
                        No custom intake fields defined yet.
                    </div>
                    <ul v-else class="space-y-2 text-xs">
                        <li
                            v-for="field in configurableFields"
                            :key="field.id"
                            class="flex items-center justify-between rounded-lg bg-white border border-slate-200 px-3 py-2"
                        >
                            <div>
                                <span class="font-medium text-slate-900">{{ field.label }}</span>
                                <span class="text-slate-400 ml-2">({{ field.field_type }}{{ field.is_required ? ', required' : '' }})</span>
                            </div>
                            <button v-if="canManage" type="button" class="text-slate-400 hover:text-rose-600" @click="removeField(field.id)">
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </li>
                    </ul>

                    <form v-if="canManage" class="space-y-3 pt-3 border-t border-slate-200" @submit.prevent="addField">
                        <div class="text-xs font-semibold text-slate-700">Add Custom Intake Field</div>
                        <input
                            v-model="fieldForm.label"
                            type="text"
                            required
                            placeholder="Field label"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-1.5 text-xs text-slate-900"
                        />
                        <div class="grid grid-cols-2 gap-2">
                            <select v-model="fieldForm.field_type" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900">
                                <option value="text">Text</option>
                                <option value="textarea">Textarea</option>
                                <option value="select">Select</option>
                                <option value="number">Number</option>
                                <option value="date">Date</option>
                            </select>
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input v-model="fieldForm.is_required" type="checkbox" class="rounded border-slate-300 bg-white text-indigo-600" />
                                <span>Required</span>
                            </label>
                        </div>
                        <input
                            v-if="fieldForm.field_type === 'select'"
                            v-model="fieldForm.options_csv"
                            type="text"
                            placeholder="Comma-separated options"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-1.5 text-xs text-slate-900"
                        />
                        <button type="submit" class="w-full py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white">
                            Add Field
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
