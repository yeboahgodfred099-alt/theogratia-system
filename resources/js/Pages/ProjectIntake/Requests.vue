<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';

interface ProjectRow {
    id: number;
    reference_number: string;
    enquiry_channel: string | null;
    client_name: string;
    company: string | null;
    email: string;
    project_title: string;
    project_category: string;
    priority: string;
    status: string;
    project_tag: string;
    tag_label: string;
    internal_approved: boolean;
    deadline: string | null;
    creative_briefs_count: number;
    assignee: string | null;
}

interface EnquiryOption {
    key: string;
    channel: string;
    conversation_id: number;
    client_name: string;
    company: string | null;
    email: string;
    phone: string;
    snippet: string;
}

interface CustomField {
    id: number;
    field_key: string;
    label: string;
    field_type: string;
    is_required: boolean;
    options: string[] | null;
}

const props = defineProps<{
    requests: ProjectRow[];
    recentEnquiries: EnquiryOption[];
    activeStatus: string;
    activeTag?: string;
    search: string;
    statuses: string[];
    tags: Record<string, string>;
    priorities: string[];
    customFields: CustomField[];
    teamMembers: { id: number; name: string }[];
}>();

const { can } = usePermissions();
const canCreate = computed(() => can('project_intake.create'));

const showForm = ref(false);
const searchText = ref(props.search);
const selectedEnquiryKey = ref('');

const form = useForm({
    enquiry_channel: '',
    enquiry_conversation_id: null as number | null,
    client_name: '',
    company: '',
    email: '',
    phone: '',
    project_title: '',
    project_category: 'Video Production',
    description: '',
    objectives: '',
    proposed_scope: '',
    expected_deliverables: '',
    commercial_terms: '',
    budget: '',
    deadline: '',
    priority: 'medium',
    requires_creative_work: true,
    assigned_to: null as number | null,
    custom_fields: {} as Record<string, string>,
    attachments: [] as File[],
});

function applyEnquiryPrefill() {
    const match = props.recentEnquiries.find((e) => e.key === selectedEnquiryKey.value);
    if (!match) {
        form.enquiry_channel = '';
        form.enquiry_conversation_id = null;
        return;
    }

    form.enquiry_channel = match.channel;
    form.enquiry_conversation_id = match.conversation_id;
    form.client_name = match.client_name || form.client_name;
    if (match.company) form.company = match.company;
    if (match.email) form.email = match.email;
    if (match.phone) form.phone = match.phone;
    if (match.snippet && !form.description) form.description = match.snippet;
}

function filterTag(tag: string) {
    router.get('/project-intake/requests', {
        ...(tag ? { tag } : {}),
        ...(searchText.value ? { q: searchText.value } : {}),
    }, { preserveState: true });
}

function handleFiles(event: Event) {
    const target = event.target as HTMLInputElement;
    form.attachments = target.files ? Array.from(target.files) : [];
}

function submitRequest() {
    form.post('/project-intake/requests', {
        forceFormData: true,
        onSuccess: () => {
            showForm.value = false;
            selectedEnquiryKey.value = '';
            form.reset();
        },
    });
}
</script>

<template>
    <Head title="Project Intake & Approvals" />

    <AppLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4 w-full">
                <h1 class="text-base font-semibold text-slate-900">Module 2 · Enquiry Review &amp; Projects</h1>
                <button
                    v-if="canCreate"
                    type="button"
                    class="px-3.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white"
                    @click="showForm = !showForm"
                >
                    {{ showForm ? 'Close Form' : '+ New Project' }}
                </button>
            </div>
        </template>

        <div class="space-y-6">
            <form
                v-if="showForm"
                class="rounded-xl bg-white border border-slate-200 p-6 space-y-4"
                @submit.prevent="submitRequest"
            >
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Open Enquiry Review / Project Intake</h2>
                        <p class="text-xs text-slate-500">Link an existing Module 1 customer enquiry to reuse contact details before obtaining internal approval.</p>
                    </div>
                </div>

                <!-- Link Module 1 Enquiry -->
                <div class="rounded-lg bg-white border border-slate-200 p-3.5">
                    <label class="block text-xs font-medium text-indigo-700 mb-1.5">
                        Link Existing Module 1 Enquiry (Optional — auto-fills client info)
                    </label>
                    <select
                        v-model="selectedEnquiryKey"
                        class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-xs text-slate-900"
                        @change="applyEnquiryPrefill"
                    >
                        <option value="">-- Enter client details manually --</option>
                        <option v-for="enq in recentEnquiries" :key="enq.key" :value="enq.key">
                            [{{ enq.channel.toUpperCase() }} #{{ enq.conversation_id }}] {{ enq.client_name }} — {{ enq.snippet.slice(0, 70) }}
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <input v-model="form.client_name" type="text" required placeholder="Client Name *" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <input v-model="form.company" type="text" placeholder="Company / Organization" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <input v-model="form.email" type="email" required placeholder="Email Address *" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <input v-model="form.phone" type="text" placeholder="Phone Number" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <input v-model="form.project_title" type="text" required placeholder="Project Title (e.g. 5 Promotional Videos) *" class="sm:col-span-2 rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <input v-model="form.project_category" type="text" required placeholder="Service / Category *" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <select v-model="form.priority" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900">
                        <option v-for="p in priorities" :key="p" :value="p">Priority: {{ p }}</option>
                    </select>
                </div>

                <textarea v-model="form.description" rows="3" required placeholder="Customer Request & Context *" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <textarea v-model="form.proposed_scope" rows="2" placeholder="Proposed Scope of Work" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <textarea v-model="form.expected_deliverables" rows="2" placeholder="Expected Deliverables" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <textarea v-model="form.commercial_terms" rows="2" placeholder="Commercial Terms / Pricing Agreement" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 items-center">
                    <input v-model="form.budget" type="text" placeholder="Budget" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <input v-model="form.deadline" type="date" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                    <select v-model="form.assigned_to" class="rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900">
                        <option :value="null">Assign Project Owner</option>
                        <option v-for="m in teamMembers" :key="m.id" :value="m.id">{{ m.name }}</option>
                    </select>
                    <label class="flex items-center gap-2 text-xs text-slate-700">
                        <input v-model="form.requires_creative_work" type="checkbox" class="rounded border-slate-300 bg-white text-indigo-600" />
                        <span>Requires Creative Brief(s)</span>
                    </label>
                </div>

                <div v-if="customFields.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-200">
                    <div v-for="field in customFields" :key="field.id">
                        <label class="block text-xs text-slate-700 mb-1">
                            {{ field.label }} <span v-if="field.is_required" class="text-rose-600">*</span>
                        </label>
                        <select
                            v-if="field.field_type === 'select'"
                            v-model="form.custom_fields[field.field_key]"
                            :required="field.is_required"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        >
                            <option v-for="opt in field.options ?? []" :key="opt" :value="opt">{{ opt }}</option>
                        </select>
                        <input
                            v-else
                            v-model="form.custom_fields[field.field_key]"
                            :type="field.field_type === 'number' || field.field_type === 'date' ? field.field_type : 'text'"
                            :required="field.is_required"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs text-slate-700 mb-1">Supporting Intake Files (private disk)</label>
                    <input type="file" multiple class="text-xs text-slate-700" @change="handleFiles" />
                </div>

                <div class="flex justify-end">
                    <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white">
                        Open for Enquiry Review
                    </button>
                </div>
            </form>

            <!-- Filters -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        type="button"
                        :class="[
                            'px-2.5 py-1 rounded-lg text-xs font-medium border',
                            !activeTag
                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                        ]"
                        @click="filterTag('')"
                    >
                        All
                    </button>
                    <button
                        v-for="(label, key) in tags"
                        :key="key"
                        type="button"
                        :class="[
                            'px-2.5 py-1 rounded-lg text-xs font-medium border',
                            activeTag === key
                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                : 'bg-white text-slate-500 border-slate-200 hover:text-slate-900',
                        ]"
                        @click="filterTag(String(key))"
                    >
                        {{ label }}
                    </button>
                </div>
                <form @submit.prevent="filterTag(activeTag ?? '')">
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Search ref or title..."
                        class="rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs text-slate-900"
                    />
                </form>
            </div>

            <!-- Table -->
            <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div v-if="requests.length === 0" class="p-6 text-sm text-slate-500">
                    No project records match the selected filters.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Reference</th>
                                <th class="px-5 py-3">Project / Client</th>
                                <th class="px-5 py-3">Internal Approval</th>
                                <th class="px-5 py-3">Project Tag</th>
                                <th class="px-5 py-3 text-right">Details</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="r in requests" :key="r.id" class="hover:bg-slate-100">
                                <td class="px-5 py-3.5 font-mono text-xs text-indigo-700">
                                    {{ r.reference_number }}
                                    <span v-if="r.enquiry_channel" class="block text-[10px] text-slate-400 uppercase">{{ r.enquiry_channel }}</span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="font-medium text-slate-900">{{ r.project_title }}</div>
                                    <div class="text-xs text-slate-500">{{ r.client_name }} · {{ r.project_category }} · {{ r.creative_briefs_count }} brief(s)</div>
                                </td>
                                <td class="px-5 py-3.5 text-xs">
                                    <span :class="r.internal_approved ? 'text-emerald-700 font-medium' : 'text-slate-500'">
                                        {{ r.internal_approved ? 'Approved' : 'Pending' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span
                                        :class="[
                                            'px-2.5 py-0.5 rounded-full text-xs font-medium border',
                                            r.project_tag === 'ready_for_production'
                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                : r.project_tag === 'brief_in_progress'
                                                    ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                                    : r.project_tag === 'needs_creative_brief'
                                                        ? 'bg-sky-50 text-sky-700 border-sky-200'
                                                        : r.project_tag === 'rejected'
                                                            ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                            : 'bg-amber-50 text-amber-700 border-amber-200',
                                        ]"
                                    >
                                        {{ r.tag_label }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <Link :href="`/project-intake/requests/${r.id}`" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                                        Open →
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
