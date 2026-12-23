<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface PermissionItem {
    id: number;
    name: string;
    display_name: string;
    module: string;
}

interface RoleItem {
    id: number;
    name: string;
    display_name: string;
    description: string | null;
    is_system: boolean;
    users_count: number;
    permission_ids: number[];
}

const props = defineProps<{
    roles: RoleItem[];
    permissions: PermissionItem[];
}>();

const selectedRole = ref<RoleItem | null>(props.roles[1] ?? props.roles[0] ?? null);

const form = useForm({
    display_name: selectedRole.value?.display_name ?? '',
    description: selectedRole.value?.description ?? '',
    permission_ids: selectedRole.value ? [...selectedRole.value.permission_ids] : ([] as number[]),
});

function selectRole(role: RoleItem) {
    selectedRole.value = role;
    form.display_name = role.display_name;
    form.description = role.description ?? '';
    form.permission_ids = [...role.permission_ids];
}

const groupedPermissions = computed(() => {
    const groups: Record<string, PermissionItem[]> = {};
    for (const perm of props.permissions) {
        if (!groups[perm.module]) groups[perm.module] = [];
        groups[perm.module].push(perm);
    }
    return groups;
});

function saveRole() {
    if (!selectedRole.value) return;
    form.put(`/settings/roles/${selectedRole.value.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Roles & Permissions" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Settings · Roles & Permissions</h1>
        </template>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="space-y-2">
                <button
                    v-for="role in roles"
                    :key="role.id"
                    type="button"
                    :class="[
                        'w-full text-left rounded-xl border p-4 transition-colors',
                        selectedRole?.id === role.id
                            ? 'bg-indigo-600/15 border-indigo-200'
                            : 'bg-white border-slate-200 hover:border-slate-300',
                    ]"
                    @click="selectRole(role)"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-900">{{ role.display_name }}</span>
                        <span class="text-xs text-slate-500">{{ role.users_count }} users</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ role.description }}</p>
                </button>
            </div>

            <div v-if="selectedRole" class="lg:col-span-2 rounded-xl bg-white border border-slate-200 p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ selectedRole.display_name }}</h2>
                        <p class="text-xs text-slate-500">Role key: {{ selectedRole.name }}</p>
                    </div>
                    <span
                        v-if="selectedRole.name === 'admin'"
                        class="px-2.5 py-1 rounded-full text-xs bg-amber-50 text-amber-700 border border-amber-200"
                    >
                        Full Access Locked
                    </span>
                </div>

                <form class="space-y-5" @submit.prevent="saveRole">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Display Name</label>
                            <input
                                v-model="form.display_name"
                                type="text"
                                :disabled="selectedRole.name === 'admin'"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 disabled:opacity-60"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
                            <input
                                v-model="form.description"
                                type="text"
                                :disabled="selectedRole.name === 'admin'"
                                class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 disabled:opacity-60"
                            />
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div
                            v-for="(perms, moduleName) in groupedPermissions"
                            :key="moduleName"
                            class="rounded-lg bg-slate-50 border border-slate-200 p-4"
                        >
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">
                                {{ moduleName.replace('_', ' ') }}
                            </h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <label
                                    v-for="perm in perms"
                                    :key="perm.id"
                                    class="flex items-start gap-2 text-xs text-slate-700"
                                >
                                    <input
                                        v-model="form.permission_ids"
                                        type="checkbox"
                                        :value="perm.id"
                                        :disabled="selectedRole.name === 'admin'"
                                        class="mt-0.5 rounded border-slate-300 bg-white text-indigo-600"
                                    />
                                    <span>
                                        <span class="font-medium text-slate-900 block">{{ perm.display_name }}</span>
                                        <span class="text-slate-400">{{ perm.name }}</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <button
                        v-if="selectedRole.name !== 'admin'"
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 px-5 py-2 text-sm font-semibold text-white transition-colors"
                    >
                        Save Role Permissions
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
