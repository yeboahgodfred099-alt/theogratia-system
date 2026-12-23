<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

interface RoleOption {
    id: number;
    name: string;
    display_name: string;
    description: string | null;
}

interface UserRow {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    last_login_at: string | null;
    roles: { id: number; name: string; display_name: string }[];
}

const props = defineProps<{
    users: UserRow[];
    roles: RoleOption[];
}>();

const editingId = ref<number | null>(null);

const form = useForm({
    name: '',
    email: '',
    password: '',
    role_ids: [] as number[],
    is_active: true,
});

function startCreate() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    if (props.roles.length > 0) {
        form.role_ids = [props.roles[0].id];
    }
}

function startEdit(user: UserRow) {
    editingId.value = user.id;
    form.clearErrors();
    form.name = user.name;
    form.email = user.email;
    form.password = '';
    form.role_ids = user.roles.map((r) => r.id);
    form.is_active = user.is_active;
}

function submit() {
    if (editingId.value) {
        form.put(`/settings/users/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    } else {
        form.post('/settings/users', {
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    }
}
</script>

<template>
    <Head title="User Management" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Settings · User Management</h1>
        </template>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 rounded-xl bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Platform Users</h2>
                    <button
                        v-if="editingId"
                        type="button"
                        class="text-xs font-medium text-indigo-600 hover:text-indigo-700"
                        @click="startCreate"
                    >
                        + Create new user
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Name</th>
                                <th class="px-5 py-3">Roles</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="u in users" :key="u.id" class="hover:bg-slate-100">
                                <td class="px-5 py-3.5">
                                    <div class="font-medium text-slate-900">{{ u.name }}</div>
                                    <div class="text-xs text-slate-500">{{ u.email }}</div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="r in u.roles"
                                            :key="r.id"
                                            class="px-2 py-0.5 rounded-full text-xs bg-indigo-50 text-indigo-700 border border-indigo-200"
                                        >
                                            {{ r.display_name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-xs font-medium',
                                            u.is_active
                                                ? 'bg-emerald-50 text-emerald-700'
                                                : 'bg-rose-50 text-rose-700',
                                        ]"
                                    >
                                        {{ u.is_active ? 'Active' : 'Disabled' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <button
                                        type="button"
                                        class="text-xs font-medium text-indigo-600 hover:text-indigo-700"
                                        @click="startEdit(u)"
                                    >
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl bg-white border border-slate-200 p-5 h-fit">
                <h2 class="text-sm font-semibold text-slate-900 mb-4">
                    {{ editingId ? 'Edit User' : 'Add User' }}
                </h2>
                <form class="space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Full Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Email</label>
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">{{ form.errors.email }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                            Password {{ editingId ? '(leave blank to keep)' : '' }}
                        </label>
                        <input
                            v-model="form.password"
                            type="password"
                            :required="!editingId"
                            class="w-full rounded-lg bg-white border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.password" class="mt-1 text-xs text-rose-600">{{ form.errors.password }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1.5">Assigned Roles</label>
                        <div class="space-y-1.5">
                            <label
                                v-for="role in roles"
                                :key="role.id"
                                class="flex items-center gap-2 text-xs text-slate-700"
                            >
                                <input
                                    v-model="form.role_ids"
                                    type="checkbox"
                                    :value="role.id"
                                    class="rounded border-slate-300 bg-white text-indigo-600"
                                />
                                <span>{{ role.display_name }}</span>
                            </label>
                        </div>
                        <p v-if="form.errors.role_ids" class="mt-1 text-xs text-rose-600">{{ form.errors.role_ids }}</p>
                    </div>

                    <label class="flex items-center gap-2 text-xs text-slate-700">
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="rounded border-slate-300 bg-white text-indigo-600"
                        />
                        <span>Account active</span>
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 px-4 py-2 text-sm font-semibold text-white transition-colors"
                    >
                        {{ editingId ? 'Save Changes' : 'Create User' }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
