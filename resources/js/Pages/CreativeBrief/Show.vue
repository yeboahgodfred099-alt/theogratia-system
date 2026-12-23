<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/composables/usePermissions';
import { AlertCircle, CheckCircle2 } from '@lucide/vue';

interface TemplateField {
    id: number;
    section: string;
    field_key: string;
    label: string;
    field_type: string;
    options: string[] | null;
    is_required: boolean;
    placeholder: string | null;
}

interface TemplateAsset {
    id: number;
    asset_key: string;
    label: string;
    asset_category: string;
    is_required: boolean;
    description: string | null;
}

interface BriefAsset {
    id: number;
    template_asset_id: number | null;
    asset_key: string | null;
    asset_category: string;
    title: string | null;
    url: string | null;
    original_filename: string | null;
    has_file: boolean;
}

const props = defineProps<{
    brief: {
        id: number;
        reference_number: string;
        project_request: { id: number; reference_number: string; project_title: string } | null;
        template: {
            id: number;
            name: string;
            service_type: string;
            fields: TemplateField[];
            required_assets: TemplateAsset[];
        } | null;
        project_name: string;
        client_name: string;
        description: string;
        objectives: string | null;
        final_delivery_deadline: string | null;
        important_notes: string | null;
        restrictions: string | null;
        field_values: Record<string, string>;
        status: string;
        clarification_notes: string | null;
        creative_lead_id: number | null;
        creative_lead_name: string | null;
        approver_name: string | null;
        approved_at: string | null;
        assets: BriefAsset[];
        revisions: { id: number; version: number; change_summary: string; clarification_notes: string | null; actor: string; created_at: string }[];
    };
    completeness: {
        is_complete: boolean;
        percentage: number;
        mandatory_total: number;
        mandatory_satisfied: number;
        missing_mandatory_fields: { key: string; label: string }[];
        missing_mandatory_assets: { key: string; label: string }[];
        optional_pending: { key: string; label: string }[];
    };
    statuses: string[];
    assetCategories: string[];
    teamMembers: { id: number; name: string }[];
}>();

const { can } = usePermissions();
const canEdit = computed(() => can('creative_brief.create'));
const canManage = computed(() => can('creative_brief.manage'));
const canApprove = computed(() => can('creative_brief.approve'));

const form = useForm({
    project_name: props.brief.project_name,
    description: props.brief.description,
    objectives: props.brief.objectives ?? '',
    final_delivery_deadline: props.brief.final_delivery_deadline ?? '',
    important_notes: props.brief.important_notes ?? '',
    restrictions: props.brief.restrictions ?? '',
    creative_lead_id: props.brief.creative_lead_id,
    field_values: { ...(props.brief.field_values ?? {}) } as Record<string, string>,
});

const statusForm = useForm({
    status: props.brief.status,
    creative_lead_id: props.brief.creative_lead_id,
    clarification_notes: props.brief.clarification_notes ?? '',
});

const slotFiles = reactive<Record<number, File | null>>({});

const linkForm = useForm({
    asset_category: 'inspiration_link',
    title: '',
    url: '',
});

const groupedFields = computed(() => {
    const groups: Record<string, TemplateField[]> = {};
    for (const f of props.brief.template?.fields ?? []) {
        if (!groups[f.section]) groups[f.section] = [];
        groups[f.section].push(f);
    }
    return groups;
});

function slotUploadedAsset(slot: TemplateAsset): BriefAsset | undefined {
    return props.brief.assets.find(
        (a) => (a.template_asset_id === slot.id || a.asset_key === slot.asset_key) && a.has_file,
    );
}

function saveBrief() {
    form.put(`/creative-brief/briefs/${props.brief.id}`, { preserveScroll: true });
}

function uploadSlotAsset(slot: TemplateAsset) {
    const file = slotFiles[slot.id];
    if (!file) return;

    useForm({
        template_asset_id: slot.id,
        asset_key: slot.asset_key,
        asset_category: slot.asset_category,
        title: slot.label,
        file,
    }).post(`/creative-brief/briefs/${props.brief.id}/assets`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            slotFiles[slot.id] = null;
        },
    });
}

function addInspirationLink() {
    linkForm.post(`/creative-brief/briefs/${props.brief.id}/assets`, {
        preserveScroll: true,
        onSuccess: () => linkForm.reset('title', 'url'),
    });
}

function transitionStatus(nextStatus: string) {
    statusForm.status = nextStatus;
    statusForm.patch(`/creative-brief/briefs/${props.brief.id}/status`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="brief.reference_number" />

    <AppLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4 w-full">
                <div class="flex items-center gap-3">
                    <Link href="/creative-brief/briefs" class="text-xs text-slate-500 hover:text-slate-900">← Briefs</Link>
                    <h1 class="text-base font-semibold text-slate-900">{{ brief.reference_number }} · {{ brief.project_name }}</h1>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span :class="['px-2.5 py-1 rounded-full font-medium border', completeness.is_complete ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200']">
                        Completeness: {{ completeness.percentage }}%
                    </span>
                    <span class="px-2.5 py-1 rounded-full font-medium bg-slate-100 text-slate-800 border border-slate-300">
                        {{ brief.status.replaceAll('_', ' ') }}
                    </span>
                </div>
            </div>
        </template>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-6">
                <div v-if="brief.project_request" class="rounded-xl border border-indigo-200 bg-indigo-50 p-3.5 text-xs text-indigo-700 flex items-center justify-between">
                    <span>
                        Project: <strong>{{ brief.project_request.reference_number }}</strong> ({{ brief.project_request.project_title }})
                        · Template: <strong>{{ brief.template?.name }}</strong>
                    </span>
                    <Link :href="`/project-intake/requests/${brief.project_request.id}`" class="underline">View Project</Link>
                </div>

                <!-- Automatic Completeness Validation Banner -->
                <div
                    :class="[
                        'rounded-xl border p-4 space-y-2 text-xs',
                        completeness.is_complete
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            : 'border-amber-200 bg-amber-50 text-amber-700',
                    ]"
                >
                    <div class="flex items-center justify-between font-semibold">
                        <span class="flex items-center gap-2">
                            <CheckCircle2 v-if="completeness.is_complete" class="w-4 h-4 text-emerald-600" />
                            <AlertCircle v-else class="w-4 h-4 text-amber-600" />
                            <span>
                                {{ completeness.is_complete
                                    ? 'All mandatory template fields & file uploads are satisfied.'
                                    : `Incomplete: ${completeness.mandatory_satisfied} of ${completeness.mandatory_total} mandatory requirements satisfied.` }}
                            </span>
                        </span>
                    </div>
                    <div v-if="completeness.missing_mandatory_fields.length > 0">
                        <strong>Missing Mandatory Fields:</strong>
                        {{ completeness.missing_mandatory_fields.map((f) => f.label).join(', ') }}
                    </div>
                    <div v-if="completeness.missing_mandatory_assets.length > 0">
                        <strong>Missing Mandatory File Uploads:</strong>
                        {{ completeness.missing_mandatory_assets.map((a) => a.label).join(', ') }}
                    </div>
                </div>

                <!-- Template-Driven Brief Completion Form -->
                <form class="rounded-xl bg-white border border-slate-200 p-6 space-y-5" @submit.prevent="saveBrief">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs text-slate-700 mb-1">Brief Title</label>
                            <input v-model="form.project_name" type="text" required :disabled="!canEdit" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                        </div>
                        <div>
                            <label class="block text-xs text-slate-700 mb-1">Final Delivery Deadline</label>
                            <input v-model="form.final_delivery_deadline" type="date" :disabled="!canEdit" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900" />
                        </div>
                    </div>

                    <div v-for="(fields, sectionKey) in groupedFields" :key="sectionKey" class="space-y-3 pt-3 border-t border-slate-200">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-indigo-700">
                            {{ sectionKey.replaceAll('_', ' ') }}
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div v-for="field in fields" :key="field.id" :class="field.field_type === 'textarea' ? 'sm:col-span-2' : ''">
                                <label class="block text-xs font-medium text-slate-700 mb-1">
                                    {{ field.label }}
                                    <span v-if="field.is_required" class="text-rose-600">*</span>
                                    <span v-else class="text-slate-400 text-[10px]">(optional)</span>
                                </label>
                                <textarea
                                    v-if="field.field_type === 'textarea'"
                                    v-model="form.field_values[field.field_key]"
                                    rows="2"
                                    :disabled="!canEdit"
                                    class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                />
                                <select
                                    v-else-if="field.field_type === 'select'"
                                    v-model="form.field_values[field.field_key]"
                                    :disabled="!canEdit"
                                    class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                >
                                    <option value="">Select...</option>
                                    <option v-for="opt in field.options ?? []" :key="opt" :value="opt">{{ opt }}</option>
                                </select>
                                <input
                                    v-else
                                    v-model="form.field_values[field.field_key]"
                                    :type="field.field_type === 'number' || field.field_type === 'date' ? field.field_type : 'text'"
                                    :disabled="!canEdit"
                                    class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                />
                            </div>
                        </div>
                    </div>

                    <div v-if="canEdit" class="flex justify-end pt-3 border-t border-slate-200">
                        <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold text-white">
                            Save Brief Progress
                        </button>
                    </div>
                </form>

                <!-- Required & Optional Asset Upload Slots -->
                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4">
                    <h2 class="text-sm font-semibold text-slate-900">Required &amp; Supporting Client Assets</h2>
                    <div class="space-y-3">
                        <div
                            v-for="slot in brief.template?.required_assets ?? []"
                            :key="slot.id"
                            class="rounded-lg bg-white border border-slate-200 p-3.5 flex flex-wrap items-center justify-between gap-3"
                        >
                            <div>
                                <div class="text-xs font-semibold text-slate-900">
                                    {{ slot.label }}
                                    <span :class="slot.is_required ? 'text-rose-600' : 'text-slate-400'">
                                        {{ slot.is_required ? ' (Mandatory Upload)' : ' (Optional)' }}
                                    </span>
                                </div>
                                <div v-if="slot.description" class="text-[11px] text-slate-500">{{ slot.description }}</div>
                                <div v-if="slotUploadedAsset(slot)" class="mt-1 text-xs text-emerald-700">
                                    Uploaded: {{ slotUploadedAsset(slot)!.original_filename }}
                                    (<a :href="`/creative-brief/assets/${slotUploadedAsset(slot)!.id}/download`" class="underline">Download</a>)
                                </div>
                                <div v-else class="mt-1 text-xs text-amber-700">No file uploaded yet</div>
                            </div>

                            <div v-if="canEdit" class="flex items-center gap-2">
                                <input
                                    type="file"
                                    class="text-xs text-slate-700 max-w-52"
                                    @change="(e) => slotFiles[slot.id] = (e.target as HTMLInputElement).files?.[0] ?? null"
                                />
                                <button
                                    type="button"
                                    :disabled="!slotFiles[slot.id]"
                                    class="px-3 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 disabled:opacity-40 text-xs font-semibold text-white"
                                    @click="uploadSlotAsset(slot)"
                                >
                                    Upload
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Optional Inspiration Links -->
                    <form v-if="canEdit" class="grid grid-cols-1 sm:grid-cols-4 gap-2 pt-3 border-t border-slate-200" @submit.prevent="addInspirationLink">
                        <input v-model="linkForm.title" type="text" placeholder="Reference Link Title" class="rounded-lg bg-white border border-slate-300 px-3 py-1.5 text-xs text-slate-900" />
                        <input v-model="linkForm.url" type="url" required placeholder="https://inspiration-link..." class="sm:col-span-2 rounded-lg bg-white border border-slate-300 px-3 py-1.5 text-xs text-slate-900" />
                        <button type="submit" class="py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-900">
                            Add Reference Link
                        </button>
                    </form>
                </div>
            </div>

            <!-- Right: Completeness vs Creative Lead Approval + Revisions -->
            <div class="space-y-6">
                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4">
                    <h2 class="text-sm font-semibold text-slate-900">Submission &amp; Creative Lead Approval</h2>
                    <p class="text-xs text-slate-500">
                        Completeness and Creative Lead approval are separate: all mandatory requirements must be complete before submitting or approving as Ready for Production.
                    </p>

                    <div v-if="canEdit" class="pt-1">
                        <button
                            type="button"
                            :disabled="!completeness.is_complete || statusForm.processing"
                            class="w-full py-2 rounded-lg bg-sky-600 hover:bg-sky-500 disabled:opacity-40 text-xs font-semibold text-white"
                            @click="transitionStatus('submitted_for_review')"
                        >
                            Submit for Creative Lead Review
                        </button>
                    </div>

                    <div v-if="canManage" class="space-y-3 pt-3 border-t border-slate-200">
                        <textarea
                            v-model="statusForm.clarification_notes"
                            rows="3"
                            placeholder="Review notes / requested changes / missing context..."
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-xs text-slate-900"
                        />
                        <div class="grid grid-cols-1 gap-2">
                            <button
                                v-if="canApprove"
                                type="button"
                                :disabled="!completeness.is_complete || statusForm.processing"
                                class="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-40 text-xs font-semibold text-white"
                                @click="transitionStatus('ready_for_production')"
                            >
                                Approve as Ready for Production
                            </button>
                            <button
                                type="button"
                                :disabled="statusForm.processing"
                                class="w-full py-2 rounded-lg bg-amber-600/20 hover:bg-amber-600/30 border border-amber-200 text-xs font-semibold text-amber-700"
                                @click="transitionStatus('changes_requested')"
                            >
                                Request Changes / Clarification
                            </button>
                        </div>
                        <p v-if="statusForm.errors.status" class="text-xs text-rose-600">{{ statusForm.errors.status }}</p>
                        <p v-if="brief.approver_name" class="text-[11px] text-emerald-700">
                            Approved by {{ brief.approver_name }} at {{ brief.approved_at }}
                        </p>
                    </div>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-slate-900">Revision History</h2>
                    <ul class="space-y-3 text-xs">
                        <li v-for="rev in brief.revisions" :key="rev.id" class="border-l-2 border-indigo-200 pl-3">
                            <div class="font-medium text-slate-900">v{{ rev.version }} · {{ rev.change_summary }}</div>
                            <div v-if="rev.clarification_notes" class="text-amber-700">{{ rev.clarification_notes }}</div>
                            <div class="text-slate-400">{{ rev.actor }} · {{ rev.created_at }}</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
