import axios, { AxiosError } from 'axios';

const baseURL = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '');
const authBaseURL = (import.meta.env.VITE_AUTH_BASE_URL || '').replace(/\/$/, '');

let csrfToken: string | null = null;

function captureCsrfFromResponse(response: { headers: { 'set-cookie'?: string[] } }): void {
    const setCookie = response.headers['set-cookie'];
    if (Array.isArray(setCookie)) {
        for (const cookie of setCookie) {
            const match = cookie.match(/^XSRF-TOKEN=([^;]+)/);
            if (match) {
                csrfToken = decodeURIComponent(match[1]);
                break;
            }
        }
    }
}

const getStorefrontTenantHost = (): string => {
    if (typeof window !== 'undefined') {
        return window.location.hostname;
    }

    return import.meta.env.VITE_TENANT_HOST || 'demo.beta-bos.test';
};

export const api = axios.create({
    baseURL,
    withCredentials: true,
});

export const webAuth = axios.create({
    baseURL: authBaseURL || '',
    withCredentials: true,
});

const storefrontTenantHost = getStorefrontTenantHost();

api.interceptors.response.use((response) => {
    captureCsrfFromResponse(response);
    return response;
});

webAuth.interceptors.response.use((response) => {
    captureCsrfFromResponse(response);
    return response;
});

api.interceptors.request.use((config) => {
    config.headers['X-Tenant-Host'] = storefrontTenantHost;
    if (csrfToken && ['post', 'put', 'patch', 'delete'].includes(config.method || 'get')) {
        config.headers['X-XSRF-TOKEN'] = csrfToken;
    }
    return config;
});

webAuth.interceptors.request.use((config) => {
    config.headers['X-Tenant-Host'] = storefrontTenantHost;
    if (csrfToken && ['post', 'put', 'patch', 'delete'].includes(config.method || 'get')) {
        config.headers['X-XSRF-TOKEN'] = csrfToken;
    }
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

const BACKEND_ERROR_MAP: Record<string, string> = {
    'Invalid credentials.': 'auth.invalid_credentials',
    'The given data was invalid.': 'validation.generic',
};

function translateBackendMessage(message: string): string {
    return BACKEND_ERROR_MAP[message] ?? message;
}

export function validationErrors(error: unknown): Record<string, string> {
    if (isValidationError(error)) {
        const errors: Record<string, string> = {};
        for (const [field, messages] of Object.entries(error.response?.data?.errors ?? {})) {
            const message = Array.isArray(messages) ? messages[0] : String(messages);
            errors[field] = translateBackendMessage(message);
        }
        return errors;
    }
    return {};
}

export function serverErrorMessage(error: unknown): string {
    if (error instanceof AxiosError) {
        const data = error.response?.data as { message?: string } | undefined;
        if (data?.message) {
            return translateBackendMessage(data.message);
        }
        if (error.response?.status === 401) {
            return 'error.unauthorized';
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

export async function storefrontRegister(payload: {
    first_name: string;
    last_name: string;
    email: string;
    password: string;
}): Promise<void> {
    await fetchCsrf();
    await webAuth.post('/api/v1/storefront/auth/register', payload);
}

export async function storefrontLogout(): Promise<void> {
    await fetchCsrf();
    await webAuth.post('/api/v1/storefront/auth/logout');
}
