export interface AuthRole {
    id: number;
    name: string;
    display_name: string;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    is_admin: boolean;
    roles: AuthRole[];
    permissions: string[];
}

export interface SharedPageProps {
    app: {
        name: string;
        broadcastDriver: string;
        queueDriver: string;
    };
    auth: {
        user: AuthUser | null;
    };
    flash: {
        success: string | null;
        error: string | null;
        info: string | null;
    };
    [key: string]: unknown;
}
