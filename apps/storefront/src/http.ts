import axios, { AxiosError } from 'axios';

const baseURL = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '');
const authBaseURL = (import.meta.env.VITE_AUTH_BASE_URL || '').replace(/\/$/, '');

export const api = axios.create({
    baseURL,
    withCredentials: false,
});

export const webAuth = axios.create({
    baseURL: authBaseURL,
    withCredentials: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
});

const getStorefrontTenantHost = (): string => {
    if (typeof window !== 'undefined') {
        return window.location.hostname;
    }

    return import.meta.env.VITE_TENANT_HOST || 'demo.beta-bos.test';
};

const storefrontTenantHost = getStorefrontTenantHost();
webAuth.interceptors.request.use((config) => {
    config.headers['X-Tenant-Host'] = storefrontTenantHost;
    return config;
});

export async function fetchCsrf(): Promise<void> {
    await webAuth.get('/sanctum/csrf-cookie');
}

export function isUnauthorized(error: unknown): boolean {
    return error instanceof AxiosError && error.response?.status === 401;
}

export function isValidationError(error: unknown): error is AxiosError<{ message?: string; errors?: Record<string, string[]> }> {
    return error instanceof AxiosError && error.response?.status === 422;
}

export function validationErrors(error: unknown): Record<string, string> {
    if (isValidationError(error)) {
        const errors: Record<string, string> = {};
        for (const [field, messages] of Object.entries(error.response?.data?.errors ?? {})) {
            errors[field] = Array.isArray(messages) ? messages[0] : String(messages);
        }
        return errors;
    }
    return {};
}

export function serverErrorMessage(error: unknown): string {
    if (error instanceof AxiosError) {
        const data = error.response?.data as { message?: string } | undefined;
        if (data?.message) {
            return data.message;
        }
        if (error.response?.status === 401) {
            return 'auth.unauthorized';
        }
        if (error.response?.status === 403) {
            return 'auth.access_denied';
        }
        if (error.response?.status === 429) {
            return 'rate_limited';
        }
    }
    return 'common.error';
}

export async function storefrontLogin(email: string, password: string): Promise<void> {
    await fetchCsrf();
    await webAuth.post('/api/v1/storefront/auth/login', { email, password });
}

export async function storefrontLogout(): Promise<void> {
    await webAuth.post('/api/v1/storefront/auth/logout');
}

export function setApiKeyAuth(key: string): void {
    api.defaults.headers.common['Authorization'] = `Bearer ${key}`;
}

export function clearApiKeyAuth(): void {
    delete api.defaults.headers.common['Authorization'];
}