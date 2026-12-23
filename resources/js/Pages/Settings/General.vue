<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps<{
    environment: {
        appName: string;
        appEnv: string;
        databaseConnection: string;
        queueConnection: string;
        broadcastConnection: string;
        filesystemDisk: string;
        reverbHost: string | null;
        reverbPort: string | number | null;
        reverbScheme: string | null;
    };
}>();
</script>

<template>
    <Head title="General Settings" />

    <AppLayout>
        <template #header>
            <h1 class="text-base font-semibold text-slate-900">Settings · General</h1>
        </template>

        <div class="max-w-3xl rounded-xl bg-white border border-slate-200 p-6">
            <h2 class="text-sm font-semibold text-slate-900 mb-4">Runtime Infrastructure Overview</h2>
            <dl class="divide-y divide-slate-200 text-sm">
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Application Name</dt>
                    <dd class="font-medium text-slate-900">{{ environment.appName }}</dd>
                </div>
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Environment</dt>
                    <dd class="font-medium text-slate-900">{{ environment.appEnv }}</dd>
                </div>
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Database Driver</dt>
                    <dd class="font-medium text-slate-900">{{ environment.databaseConnection }}</dd>
                </div>
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Queue Driver</dt>
                    <dd class="font-medium text-slate-900">{{ environment.queueConnection }}</dd>
                </div>
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Broadcast Driver</dt>
                    <dd class="font-medium text-slate-900">{{ environment.broadcastConnection }}</dd>
                </div>
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Private Storage Disk</dt>
                    <dd class="font-medium text-slate-900">{{ environment.filesystemDisk }}</dd>
                </div>
                <div class="py-3 flex justify-between">
                    <dt class="text-slate-500">Reverb Endpoint</dt>
                    <dd class="font-medium text-slate-900">
                        {{ environment.reverbScheme }}://{{ environment.reverbHost }}:{{ environment.reverbPort }}
                    </dd>
                </div>
            </dl>
        </div>
    </AppLayout>
</template>
