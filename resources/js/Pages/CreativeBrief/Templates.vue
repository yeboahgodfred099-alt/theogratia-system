<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Trash2 } from '@lucide/vue';

interface TemplateField {
    id: number;
    section: string;
    field_key: string;
    label: string;
    field_type: string;
    options: string[] | null;
    is_required: boolean;
}

interface TemplateAsset {
    id: number;
    asset_key: string;
    label: string;
    asset_category: string;
    is_required: boolean;
    description: string | null;
}

interface TemplateItem {
    id: number;
    name: string;
    slug: string;
    service_type: string;
    description: string | null;
    is_active: boolean;
    briefs_count: number;
    fields: TemplateField[];
    required_assets: TemplateAsset[];
}

const props = defineProps<{
    templates: TemplateItem[];
    sections: Record<string, string>;
    assetCategories: string[];
}>();

const selectedId = ref<number>(props.templates[0]?.id ?? 0);

const activeTemplate = () =>
    props.templates.find((t) => t.id === selectedId.value) ?? props.templates[0];

const createTemplateForm = useForm({
    name: '',
    service_type: '',
    description: '',
});

const fieldForm = useForm({
    section: 'creative_info',
    label: '',
    field_type: 'text',
    is_required: true,
    options_csv: '',
});

const assetForm = useForm({
    label: '',
    asset_category: 'reference_image',
    is_required: true,
    description: '',
});

function createTemplate() {
    createTemplateForm.post('/creative-brief/templates', {
        preserveScroll: true,
        onSuccess: () => createTemplateForm.reset(),
    });
}

function addField() {
    const tpl = activeTemplate();
    if (!tpl) return;
    fieldForm.post(`/creative-brief/templates/${tpl.id}/fields`, {
        preserveScroll: true,
        onSuccess: () => fieldForm.reset('label', 'options_csv'),
    });
}

function removeField(id: number) {
    router.delete(`/creative-brief/templates/fields/${id}`, { preserveScroll: true });
}

function addAsset() {
    const tpl = activeTemplate();
    if (!tpl) return;
    assetForm.post(`/creative-brief/templates/${tpl.id}/assets`, {
        preserveScroll: true,
        onSuccess: () => assetForm.reset('label', 'description'),
    });
}

function removeAsset(id: number) {
    router.delete(`/creative-brief/templates/assets/${id}`, { preserveScroll: true });
}

function toggleTemplate(id: number) {
    router.post(`/creative-brief/templates/${id}/toggle`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Creative Brief Templates" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Module 3 · Part A — Creative Brief Templates &amp; Requirements</h1>
        </template>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Left: Template List + New Template Form -->
            <div class="space-y-4">
                <div class="space-y-2">
                    <button
                        v-for="tpl in templates"
                        :key="tpl.id"
                        type="button"
                        :class="[
                            'w-full text-left rounded-xl border p-4 transition-colors',
                            activeTemplate()?.id === tpl.id
                                ? 'bg-indigo-600/15 border-indigo-200'
                                : 'bg-white border-slate-200 hover:border-slate-300',
                        ]"
                        @click="selectedId = tpl.id"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-slate-900">{{ tpl.name }}</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px]', tpl.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500']">
                                {{ tpl.is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </div>
                        <div class="mt-1 text-xs text-slate-500">
                            {{ tpl.service_type }} · {{ tpl.fields.length }} fields · {{ tpl.required_assets.length }} asset slots
                        </div>
                    </button>
                </div>

                <form class="rounded-xl bg-white border border-slate-200 p-5 space-y-3" @submit.prevent="createTemplate">
                    <h2 class="text-sm font-semibold text-slate-900">Create New Service Template</h2>
                    <input v-model="createTemplateForm.name" type="text" required placeholder="Template Name (e.g. Brand Motion Brief)" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-xs text-slate-900" />
                    <input v-model="createTemplateForm.service_type" type="text" required placeholder="Service Type (e.g. Motion Graphics)" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-xs text-slate-900" />
                    <textarea v-model="createTemplateForm.description" rows="2" placeholder="Description" class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-xs text-slate-900" />
                    <button type="submit" :disabled="createTemplateForm.processing" class="w-full py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white">
                        + Create Template
                    </button>
                </form>
            </div>

            <!-- Right: Template Fields & Required Assets Editor -->
            <div v-if="activeTemplate()" class="xl:col-span-2 space-y-6">
                <div class="rounded-xl bg-white border border-slate-200 p-5 flex items-center justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ activeTemplate()!.name }}</h2>
                        <p class="text-xs text-slate-500">{{ activeTemplate()!.description }}</p>
                    </div>
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-medium text-slate-900"
                        @click="toggleTemplate(activeTemplate()!.id)"
                    >
                        {{ activeTemplate()!.is_active ? 'Deactivate' : 'Activate' }}
                    </button>
                </div>

                <!-- Information / Specification Fields -->
                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4">
                    <h3 class="text-sm font-semibold text-slate-900">Template Information &amp; Specification Fields</h3>
                    <div v-if="activeTemplate()!.fields.length === 0" class="text-xs text-slate-500">
                        No fields defined yet.
                    </div>
                    <div v-else class="divide-y divide-slate-200 text-xs">
                        <div
                            v-for="field in activeTemplate()!.fields"
                            :key="field.id"
                            class="py-2.5 flex items-center justify-between gap-3"
                        >
                            <div>
                                <span class="font-medium text-slate-900">{{ field.label }}</span>
                                <span class="text-slate-500 ml-2">[{{ sections[field.section] ?? field.section }} · {{ field.field_type }}]</span>
                                <span
                                    :class="[
                                        'ml-2 px-1.5 py-0.5 rounded text-[10px]',
                                        field.is_required ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-500',
                                    ]"
                                >
                                    {{ field.is_required ? 'Mandatory' : 'Optional' }}
                                </span>
                            </div>
                            <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeField(field.id)">
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>

                    <form class="grid grid-cols-1 sm:grid-cols-4 gap-2.5 pt-3 border-t border-slate-200" @submit.prevent="addField">
                        <select v-model="fieldForm.section" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900">
                            <option v-for="(label, key) in sections" :key="key" :value="key">{{ label }}</option>
                        </select>
                        <input v-model="fieldForm.label" type="text" required placeholder="Field Label *" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900" />
                        <select v-model="fieldForm.field_type" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900">
                            <option value="text">Text</option>
                            <option value="textarea">Textarea</option>
                            <option value="number">Number</option>
                            <option value="date">Date</option>
                            <option value="select">Select</option>
                        </select>
                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input v-model="fieldForm.is_required" type="checkbox" class="rounded border-slate-300 bg-white text-indigo-600" />
                            <span>Mandatory</span>
                        </label>
                        <input
                            v-if="fieldForm.field_type === 'select'"
                            v-model="fieldForm.options_csv"
                            type="text"
                            placeholder="Comma-separated options"
                            class="sm:col-span-3 rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900"
                        />
                        <button type="submit" class="sm:col-span-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white">
                            + Add Requirement Field
                        </button>
                    </form>
                </div>

                <!-- Required Assets -->
                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4">
                    <h3 class="text-sm font-semibold text-slate-900">Required &amp; Optional Client Asset Slots</h3>
                    <div v-if="activeTemplate()!.required_assets.length === 0" class="text-xs text-slate-500">
                        No asset requirements defined yet.
                    </div>
                    <div v-else class="divide-y divide-slate-200 text-xs">
                        <div
                            v-for="asset in activeTemplate()!.required_assets"
                            :key="asset.id"
                            class="py-2.5 flex items-center justify-between gap-3"
                        >
                            <div>
                                <span class="font-medium text-slate-900">{{ asset.label }}</span>
                                <span class="text-slate-500 ml-2">[{{ asset.asset_category.replaceAll('_', ' ') }}]</span>
                                <span
                                    :class="[
                                        'ml-2 px-1.5 py-0.5 rounded text-[10px]',
                                        asset.is_required ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-500',
                                    ]"
                                >
                                    {{ asset.is_required ? 'Mandatory File' : 'Optional File' }}
                                </span>
                            </div>
                            <button type="button" class="text-slate-400 hover:text-rose-600" @click="removeAsset(asset.id)">
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>

                    <form class="grid grid-cols-1 sm:grid-cols-4 gap-2.5 pt-3 border-t border-slate-200" @submit.prevent="addAsset">
                        <input v-model="assetForm.label" type="text" required placeholder="Asset Name (e.g. Company Logo)" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900" />
                        <select v-model="assetForm.asset_category" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900">
                            <option v-for="cat in assetCategories" :key="cat" :value="cat">{{ cat.replaceAll('_', ' ') }}</option>
                        </select>
                        <input v-model="assetForm.description" type="text" placeholder="Guidance (optional)" class="rounded-lg bg-white border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900" />
                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input v-model="assetForm.is_required" type="checkbox" class="rounded border-slate-300 bg-white text-indigo-600" />
                            <span>Mandatory Upload</span>
                        </label>
                        <button type="submit" class="sm:col-span-4 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-900">
                            + Add Asset Requirement
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
