<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { CheckCircle2, Clock } from '@lucide/vue';

const props = defineProps<{
    project: {
        id: number;
        reference_number: string;
        enquiry_channel: string | null;
        enquiry_conversation_id: number | null;
        client_name: string;
        company: string | null;
        email: string;
        phone: string | null;
        project_title: string;
        project_category: string;
        description: string;
        objectives: string | null;
        proposed_scope: string | null;
        scope_of_work: string | null;
        expected_deliverables: string | null;
        budget: string | null;
        commercial_terms: string | null;
        deadline: string | null;
        priority: string;
        additional_requirements: string | null;
        custom_fields: Record<string, string>;
        requires_creative_work: boolean;
        status: string;
        project_tag: string;
        tag_label: string;
        is_approved_project: boolean;
        internal_approved: boolean;
        internal_approved_at: string | null;
        internal_approval_notes: string | null;
        internal_approver_name: string | null;
        missing_info_notes: string | null;
        missing_fields: string[];
        assigned_to: number | null;
        assignee_name: string | null;
        attachments: { id: number; original_filename: string; file_size: number }[];
        histories: { id: number; from_status: string | null; to_status: string; notes: string | null; actor: string; created_at: string }[];
        creative_briefs: { id: number; reference_number: string; project_name: string; template_name: string | null; status: string; is_complete: boolean; completion_percentage: number }[];
    };
    statuses: string[];
    teamMembers: { id: number; name: string }[];
}>();

const { can } = usePermissions();
const canManage = computed(() => can('project_intake.manage'));
const canApprove = computed(() => can('project_intake.approve'));
const canCreateBrief = computed(() => can('creative_brief.create'));

const internalForm = useForm({
    internal_approved: true,
    notes: '',
});

const statusForm = useForm({
    status: props.project.status,
    assigned_to: props.project.assigned_to,
    missing_info_notes: props.project.missing_info_notes ?? '',
    notes: '',
});

function submitInternalApproval(approved: boolean) {
    internalForm.internal_approved = approved;
    internalForm.post(`/project-intake/requests/${props.project.id}/internal-approval`, {
        preserveScroll: true,
    });
}

function updateStatus() {
    statusForm.patch(`/project-intake/requests/${props.project.id}/status`, {
        preserveScroll: true,
        onSuccess: () => statusForm.reset('notes'),
    });
}
</script>

<template>
    <Head :title="project.reference_number" />

    <AppLayout>
        <template #header>
            <div class="flex items-center justify-between gap-3 w-full">
                <div class="flex items-center gap-3">
                    <Link href="/project-intake/requests" class="text-xs text-slate-500 hover:text-slate-900">← Projects</Link>
                    <h1 class="text-base font-semibold text-slate-900">{{ project.reference_number }} · {{ project.project_title }}</h1>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200">
                    {{ project.tag_label }}
                </span>
            </div>
        </template>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-6">
                <div
                    v-if="project.enquiry_channel"
                    class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-700 flex items-center justify-between"
                >
                    <span>
                        Linked to Module 1 Enquiry:
                        <strong class="uppercase">{{ project.enquiry_channel }}</strong> Conversation #{{ project.enquiry_conversation_id }}
                    </span>
                    <Link
                        :href="`/lead-automation/${project.enquiry_channel}?conversation=${project.enquiry_conversation_id}`"
                        class="underline font-medium"
                    >
                        View Original Conversation →
                    </Link>
                </div>

                <div v-if="project.missing_fields.length > 0" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-700">
                    <strong>Missing Recommended Details:</strong> {{ project.missing_fields.join(', ') }}
                </div>

                <!-- Project Record Details -->
                <div class="rounded-xl bg-white border border-slate-200 p-6 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-4">
                        <div>
                            <div class="text-xs text-slate-500">{{ project.client_name }} · {{ project.company ?? 'Independent' }}</div>
                            <div class="text-xs text-slate-400">{{ project.email }} {{ project.phone ? `· ${project.phone}` : '' }}</div>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200">
                            {{ project.status.replaceAll('_', ' ') }}
                        </span>
                    </div>

                    <div class="space-y-3 text-sm">
                        <div>
                            <div class="text-xs font-semibold uppercase text-slate-500">Enquiry &amp; Project Description</div>
                            <p class="mt-1 text-slate-800 whitespace-pre-wrap">{{ project.description }}</p>
                        </div>
                        <div v-if="project.proposed_scope || project.scope_of_work">
                            <div class="text-xs font-semibold uppercase text-slate-500">Proposed / Agreed Scope</div>
                            <p class="mt-1 text-slate-700 whitespace-pre-wrap">{{ project.proposed_scope || project.scope_of_work }}</p>
                        </div>
                        <div v-if="project.expected_deliverables">
                            <div class="text-xs font-semibold uppercase text-slate-500">Expected Deliverables</div>
                            <p class="mt-1 text-slate-700 whitespace-pre-wrap">{{ project.expected_deliverables }}</p>
                        </div>
                        <div v-if="project.commercial_terms">
                            <div class="text-xs font-semibold uppercase text-slate-500">Commercial Terms</div>
                            <p class="mt-1 text-slate-700 whitespace-pre-wrap">{{ project.commercial_terms }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-slate-200 text-xs">
                        <div><span class="text-slate-500 block">Service Category</span><span class="text-slate-900">{{ project.project_category }}</span></div>
                        <div><span class="text-slate-500 block">Project Owner</span><span class="text-slate-900">{{ project.assignee_name ?? 'Unassigned' }}</span></div>
                        <div><span class="text-slate-500 block">Deadline</span><span class="text-slate-900">{{ project.deadline ?? '—' }}</span></div>
                        <div><span class="text-slate-500 block">Approved Project</span><span :class="project.is_approved_project ? 'text-emerald-700 font-semibold' : 'text-slate-500'">{{ project.is_approved_project ? 'Yes' : 'Not Yet' }}</span></div>
                    </div>
                </div>

                <!-- Module 3 Linked Creative Briefs -->
                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Module 3 · Creative Briefs for This Project</h2>
                            <p class="text-xs text-slate-500">A project can have multiple creative briefs using different templates.</p>
                        </div>
                        <Link
                            v-if="project.is_approved_project && canCreateBrief"
                            :href="`/creative-brief/briefs?project_id=${project.id}`"
                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-semibold text-white"
                        >
                            + Create Creative Brief
                        </Link>
                    </div>

                    <div v-if="!project.is_approved_project" class="text-xs text-amber-700">
                        Record Internal Approval before creating Creative Briefs for this project.
                    </div>
                    <div v-else-if="project.creative_briefs.length === 0" class="text-xs text-slate-500">
                        No creative briefs created for this approved project yet.
                    </div>
                    <ul v-else class="space-y-2 text-xs">
                        <li
                            v-for="b in project.creative_briefs"
                            :key="b.id"
                            class="flex items-center justify-between rounded-lg bg-white border border-slate-200 px-3.5 py-2.5"
                        >
                            <div>
                                <span class="font-mono text-indigo-700">{{ b.reference_number }}</span>
                                <span class="text-slate-900 font-medium ml-2">{{ b.project_name }}</span>
                                <span v-if="b.template_name" class="text-slate-500 ml-2">({{ b.template_name }})</span>
                            </div>
                            <div class="flex items-center gap-3">
                                <span :class="b.is_complete ? 'text-emerald-700' : 'text-amber-700'">
                                    {{ b.completion_percentage }}% complete
                                </span>
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800">{{ b.status.replaceAll('_', ' ') }}</span>
                                <Link :href="`/creative-brief/briefs/${b.id}`" class="text-indigo-600 hover:text-indigo-700 font-medium">Open →</Link>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Attachments -->
                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <h2 class="text-sm font-semibold text-slate-900 mb-3">Supporting Attachments</h2>
                    <div v-if="project.attachments.length === 0" class="text-xs text-slate-500">No attachments uploaded.</div>
                    <ul v-else class="space-y-2 text-xs">
                        <li v-for="att in project.attachments" :key="att.id" class="flex items-center justify-between bg-white border border-slate-200 rounded-lg px-3.5 py-2">
                            <span class="text-slate-800">{{ att.original_filename }}</span>
                            <a :href="`/project-intake/attachments/${att.id}`" class="text-indigo-600 hover:text-indigo-700 font-medium">
                                Download
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Right Column: Internal Approval & Organisation -->
            <div class="space-y-6">
                <!-- Internal Decision-Maker Approval -->
                <div v-if="canApprove" class="rounded-xl bg-white border border-slate-200 p-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-900">Internal Approval (Decision-Maker)</h2>
                        <CheckCircle2 v-if="project.internal_approved" class="w-4 h-4 text-emerald-600" />
                        <Clock v-else class="w-4 h-4 text-slate-500" />
                    </div>
                    <input v-model="internalForm.notes" type="text" placeholder="Approval / rejection note" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-1.5 text-xs text-slate-900" />
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            :disabled="internalForm.processing"
                            class="py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-xs font-semibold text-white"
                            @click="submitInternalApproval(true)"
                        >
                            Approve Project
                        </button>
                        <button
                            type="button"
                            :disabled="internalForm.processing"
                            class="py-2 rounded-lg bg-rose-600/20 hover:bg-rose-600/30 border border-rose-200 text-xs font-semibold text-rose-700"
                            @click="submitInternalApproval(false)"
                        >
                            Reject
                        </button>
                    </div>
                    <p v-if="project.internal_approver_name" class="text-[11px] text-emerald-700">
                        Decision by {{ project.internal_approver_name }} at {{ project.internal_approved_at }}
                    </p>
                </div>

                <!-- Project Owner -->
                <form v-if="canManage" class="rounded-xl bg-white border border-slate-200 p-5 space-y-3" @submit.prevent="updateStatus">
                    <h2 class="text-sm font-semibold text-slate-900">Project Owner</h2>
                    <select v-model="statusForm.assigned_to" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900">
                        <option :value="null">Unassigned</option>
                        <option v-for="m in teamMembers" :key="m.id" :value="m.id">{{ m.name }}</option>
                    </select>
                    <input v-model="statusForm.notes" type="text" placeholder="Optional note" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-xs text-slate-900" />
                    <button type="submit" :disabled="statusForm.processing" class="w-full py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white">
                        Save Owner
                    </button>
                </form>

                <!-- Status History -->
                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-slate-900">Approval &amp; Status History</h2>
                    <ul class="space-y-3 text-xs">
                        <li v-for="h in project.histories" :key="h.id" class="border-l-2 border-indigo-200 pl-3">
                            <div class="font-medium text-slate-900">{{ h.from_status ? `${h.from_status} → ` : '' }}{{ h.to_status }}</div>
                            <div v-if="h.notes" class="text-slate-700">{{ h.notes }}</div>
                            <div class="text-slate-400">{{ h.actor }} · {{ h.created_at }}</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
