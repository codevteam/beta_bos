export interface User {
    id: number;
    name: string;
    email: string;
    mobile?: string | null;
}

export interface Tenant {
    id: number;
    slug: string;
    name: string;
    status: string;
    created_at?: string;
    updated_at?: string;
}

export interface TenantPayload {
    slug: string;
    name: string;
    owner_email: string;
    store_name: string;
    timezone?: string;
    locale?: string;
}
