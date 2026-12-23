import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/types';

export function usePermissions() {
    const page = usePage<SharedPageProps>();

    const user = computed(() => page.props.auth.user);
    const permissions = computed(() => user.value?.permissions ?? []);

    function can(permission?: string): boolean {
        if (!permission) return true;
        if (!user.value) return false;
        if (user.value.is_admin) return true;
        return permissions.value.includes(permission);
    }

    function canAny(required: string[]): boolean {
        if (required.length === 0) return true;
        return required.some((perm) => can(perm));
    }

    return { user, permissions, can, canAny };
}
