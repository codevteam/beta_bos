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

const STORE_API_KEY_STORAGE_KEY = 'store_api_key';

export function getStoredApiKey(): string | null {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem(STORE_API_KEY_STORAGE_KEY);
}

export function setStoredApiKey(key: string): void {
    if (typeof window === 'undefined') {
        return;
    }

    localStorage.setItem(STORE_API_KEY_STORAGE_KEY, key);
}

export function clearStoredApiKey(): void {
    if (typeof window === 'undefined') {
        return;
    }

    localStorage.removeItem(STORE_API_KEY_STORAGE_KEY);
    delete api.defaults.headers.common['X-Store-Api-Key'];
    delete webAuth.defaults.headers.common['X-Store-Api-Key'];
}

export const api = axios.create({
    baseURL,
    withCredentials: true,
});

export const webAuth = axios.create({
    baseURL: authBaseURL,
    withCredentials: true,
});

const tenantHost = window.location.hostname;

api.interceptors.response.use((response) => {
    captureCsrfFromResponse(response);
    return response;
});

webAuth.interceptors.response.use((response) => {
    captureCsrfFromResponse(response);
    return response;
});

api.interceptors.request.use((config) => {
    config.headers['X-Tenant-Host'] = tenantHost;
    if (csrfToken && ['post', 'put', 'patch', 'delete'].includes(config.method || 'get')) {
        config.headers['X-XSRF-TOKEN'] = csrfToken;
    }
    return config;
});

webAuth.interceptors.request.use((config) => {
    config.headers['X-Tenant-Host'] = tenantHost;
    if (csrfToken && ['post', 'put', 'patch', 'delete'].includes(config.method || 'get')) {
        config.headers['X-XSRF-TOKEN'] = csrfToken;
    }
    return config;
});

const storedApiKey = getStoredApiKey();
if (storedApiKey !== null) {
    api.defaults.headers.common['X-Store-Api-Key'] = storedApiKey;
    webAuth.defaults.headers.common['X-Store-Api-Key'] = storedApiKey;
}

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
    'Invalid or expired reset token.': 'auth.invalid_reset_token',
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
        const data = error.response?.data as { code?: string; message?: string } | undefined;
        if (data?.message) {
            return translateBackendMessage(data.message);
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
    return 'server.error';
}
