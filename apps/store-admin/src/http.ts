import axios, { AxiosError } from 'axios';

const baseURL = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '');
const authBaseURL = (import.meta.env.VITE_AUTH_BASE_URL || '').replace(/\/$/, '');

export const api = axios.create({
    baseURL,
    withCredentials: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
});

export const webAuth = axios.create({
    baseURL: authBaseURL,
    withCredentials: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
});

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

function getAppHost(): string {
    return (import.meta.env.VITE_APP_HOST || 'panel.beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
}

function assertStoreAdminHost(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const expected = getAppHost();
    const actual = window.location.hostname;
    if (actual !== expected && !actual.endsWith('.' + expected)) {
        const message = `This app must be served from ${ expected }`;
        console.error(message);
        document.body.innerHTML = `<pre style="padding:2rem;color:#dc2626;font-family:monospace;">${message}</pre>`;
        throw new Error(message);
    }
}

assertStoreAdminHost();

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
