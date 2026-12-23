<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Bot,
    ChevronDown,
    FolderKanban,
    LayoutDashboard,
    LogOut,
    Menu,
    MessageSquare,
    Palette,
    Plug,
    Radio,
    Settings,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { SharedPageProps } from '@/types';
import { usePermissions } from '@/composables/usePermissions';

interface NavChild {
    label: string;
    href: string;
    permission?: string;
}

interface NavGroup {
    key: string;
    label: string;
    icon: Component;
    permission?: string;
    href?: string;
    children?: NavChild[];
}

const page = usePage<SharedPageProps>();
const { user, can } = usePermissions();

const sidebarOpen = ref(false);
const reverbStatus = ref<'connected' | 'connecting' | 'unavailable'>('connecting');
const openGroups = ref<Record<string, boolean>>({
    lead_automation: true,
    project_intake: false,
    creative_brief: false,
    ai_management: false,
    settings: true,
});

const navGroups: NavGroup[] = [
    {
        key: 'dashboard',
        label: 'Main Dashboard',
        icon: LayoutDashboard,
        href: '/dashboard',
        permission: 'dashboard.view',
    },
    {
        key: 'lead_automation',
        label: 'Lead & Enquiry',
        icon: MessageSquare,
        permission: 'leads.view',
        children: [
            { label: 'Overview', href: '/lead-automation' },
            { label: 'WhatsApp', href: '/lead-automation/whatsapp' },
            { label: 'Telegram', href: '/lead-automation/telegram' },
            { label: 'Facebook Messenger', href: '/lead-automation/facebook' },
            { label: 'Instagram', href: '/lead-automation/instagram' },
            { label: 'Email', href: '/lead-automation/email' },
            { label: 'Conversations', href: '/lead-automation/conversations' },
            { label: 'Contacts', href: '/lead-automation/contacts' },
            { label: 'Automation Logs', href: '/lead-automation/logs' },
        ],
    },
    {
        key: 'project_intake',
        label: 'Project Intake',
        icon: FolderKanban,
        permission: 'project_intake.view',
        children: [
            { label: 'Overview', href: '/project-intake' },
            { label: 'Project Requests', href: '/project-intake/requests' },
        ],
    },
    {
        key: 'creative_brief',
        label: 'Creative Brief',
        icon: Palette,
        permission: 'creative_brief.view',
        children: [
            { label: 'Overview', href: '/creative-brief' },
            { label: 'Brief Templates', href: '/creative-brief/templates', permission: 'creative_brief.manage_templates' },
            { label: 'All Briefs', href: '/creative-brief/briefs' },
            { label: 'Creative Assets', href: '/creative-brief/assets' },
        ],
    },
    {
        key: 'ai_management',
        label: 'AI Management',
        icon: Bot,
        permission: 'ai.view',
        children: [
            { label: 'Global AI Settings', href: '/ai-management/global' },
            { label: 'Agent Management', href: '/ai-management/agents' },
            { label: 'Agent Testing', href: '/ai-management/testing' },
            { label: 'Knowledge Base', href: '/ai-management/knowledge' },
        ],
    },
    {
        key: 'integrations',
        label: 'Integrations',
        icon: Plug,
        href: '/settings/integrations',
        permission: 'integrations.view',
    },
    {
        key: 'settings',
        label: 'Settings',
        icon: Settings,
        children: [
            { label: 'User Management', href: '/settings/users', permission: 'users.manage' },
            { label: 'Roles & Permissions', href: '/settings/roles', permission: 'roles.manage' },
            { label: 'General Settings', href: '/settings/general', permission: 'settings.manage' },
            { label: 'System Logs', href: '/settings/logs', permission: 'monitoring.view' },
        ],
    },
];

const visibleNavGroups = computed(() =>
    navGroups
        .filter((group) => can(group.permission))
        .map((group) => ({
            ...group,
            children: group.children?.filter((child) => can(child.permission)),
        }))
        .filter((group) => !group.children || group.children.length > 0),
);

function toggleGroup(key: string) {
    openGroups.value[key] = !openGroups.value[key];
}

function isActive(href: string): boolean {
    const current = page.url.split('?')[0];
    return current === href;
}

function logout() {
    router.post('/logout');
}

onMounted(() => {
    const echo = window.Echo as unknown as { connector?: { pusher?: { connection?: { state?: string; bind?: (e: string, cb: (s: { current: string }) => void) => void } } } } | undefined;
    const conn = echo?.connector?.pusher?.connection;

    if (!conn) {
        reverbStatus.value = 'unavailable';
        return;
    }

    if (conn.state === 'connected') {
        reverbStatus.value = 'connected';
    }

    conn.bind?.('state_change', (states: { current: string }) => {
        if (states.current === 'connected') {
            reverbStatus.value = 'connected';
        } else if (states.current === 'connecting' || states.current === 'initialized') {
            reverbStatus.value = 'connecting';
        } else {
            reverbStatus.value = 'unavailable';
        }
    });
});

onUnmounted(() => {
    // Listeners clean up automatically on page teardown
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900 flex">
        <!-- Mobile Backdrop -->
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"
            @click="sidebarOpen = false"
        />

        <!-- Sidebar -->
        <aside
            :class="[
                'fixed inset-y-0 left-0 z-40 w-72 bg-white border-r border-slate-200 flex flex-col transition-transform duration-200 lg:static lg:translate-x-0',
                sidebarOpen ? 'translate-x-0' : '-translate-x-full',
            ]"
        >
            <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between">
                <Link href="/dashboard" class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-600 flex items-center justify-center font-bold text-white shadow-sm">
                        T
                    </div>
                    <div>
                        <div class="text-sm font-semibold tracking-tight text-slate-900">
                            Theogratia
                        </div>
                        <div class="text-[11px] text-slate-500">
                            AI Business Automation
                        </div>
                    </div>
                </Link>
                <button
                    type="button"
                    class="lg:hidden text-slate-500 hover:text-slate-900"
                    @click="sidebarOpen = false"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
                <template v-for="group in visibleNavGroups" :key="group.key">
                    <Link
                        v-if="group.href"
                        :href="group.href"
                        :class="[
                            'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors',
                            isActive(group.href)
                                ? 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                                : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900',
                        ]"
                    >
                        <component :is="group.icon" class="w-4 h-4 shrink-0" />
                        <span>{{ group.label }}</span>
                    </Link>

                    <div v-else class="space-y-1">
                        <button
                            type="button"
                            class="w-full flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-100 hover:text-slate-900 transition-colors"
                            @click="toggleGroup(group.key)"
                        >
                            <span class="flex items-center gap-3">
                                <component :is="group.icon" class="w-4 h-4 shrink-0" />
                                <span>{{ group.label }}</span>
                            </span>
                            <ChevronDown
                                :class="[
                                    'w-4 h-4 text-slate-400 transition-transform',
                                    openGroups[group.key] ? 'rotate-180' : '',
                                ]"
                            />
                        </button>

                        <div v-if="openGroups[group.key]" class="pl-7 space-y-0.5">
                            <Link
                                v-for="child in group.children"
                                :key="child.href"
                                :href="child.href"
                                :class="[
                                    'block px-3 py-1.5 rounded-md text-xs font-medium transition-colors',
                                    isActive(child.href)
                                        ? 'bg-indigo-50 text-indigo-700 font-semibold'
                                        : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100',
                                ]"
                            >
                                {{ child.label }}
                            </Link>
                        </div>
                    </div>
                </template>
            </nav>

            <div class="p-4 border-t border-slate-200 bg-slate-50/70">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-900 truncate">
                            {{ user?.name }}
                        </p>
                        <p class="text-xs text-slate-500 truncate">
                            {{ user?.roles.map((r) => r.display_name).join(', ') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        title="Sign out"
                        class="p-2 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-slate-200/70 transition-colors"
                        @click="logout"
                    >
                        <LogOut class="w-4 h-4" />
                    </button>
                </div>
            </div>
        </aside>

        <!-- Main Column -->
        <div class="flex-1 flex flex-col min-w-0">
            <header class="h-16 bg-white/90 backdrop-blur border-b border-slate-200 px-4 sm:px-6 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        class="lg:hidden p-2 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100"
                        @click="sidebarOpen = true"
                    >
                        <Menu class="w-5 h-5" />
                    </button>
                    <slot name="header">
                        <h1 class="text-base font-semibold text-slate-900">Control Center</h1>
                    </slot>
                </div>

                <div class="flex items-center gap-3">
                    <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium border"
                        :class="{
                            'bg-emerald-50 text-emerald-700 border-emerald-200': reverbStatus === 'connected',
                            'bg-amber-50 text-amber-700 border-amber-200': reverbStatus === 'connecting',
                            'bg-slate-100 text-slate-600 border-slate-200': reverbStatus === 'unavailable',
                        }"
                    >
                        <Radio class="w-3.5 h-3.5" />
                        <span>
                            Reverb:
                            {{
                                reverbStatus === 'connected'
                                    ? 'Live'
                                    : reverbStatus === 'connecting'
                                        ? 'Connecting'
                                        : 'Offline'
                            }}
                        </span>
                    </span>
                    <span class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                        <Activity class="w-3.5 h-3.5 text-indigo-600" />
                        <span>Queue: {{ page.props.app.queueDriver }}</span>
                    </span>
                </div>
            </header>

            <!-- Flash Messages -->
            <div v-if="page.props.flash.success || page.props.flash.error || page.props.flash.info" class="px-4 sm:px-6 pt-4 space-y-2">
                <div
                    v-if="page.props.flash.success"
                    class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ page.props.flash.success }}
                </div>
                <div
                    v-if="page.props.flash.error"
                    class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
                >
                    {{ page.props.flash.error }}
                </div>
                <div
                    v-if="page.props.flash.info"
                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800"
                >
                    {{ page.props.flash.info }}
                </div>
            </div>

            <main class="flex-1 p-4 sm:p-6">
                <slot />
            </main>
        </div>
    </div>
</template>
