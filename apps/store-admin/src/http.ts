import axios, { AxiosError } from 'axios';

// T-527-Remediation: browser must never use absolute URLs (127.0.0.1:8000,
// api.beta-bos.test). API base is always relative so the same-origin browser
// request goes through the Caddy/gateway fronting the tenant host.
const apiBaseURL = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '');

// Auth base must be same-origin relative too. Never derive an origin from an
// absolute API URL — that would leak the backend host into the browser.
let authBaseURL = (import.meta.env.VITE_AUTH_BASE_URL || '').replace(/\/$/, '');

if (!authBaseURL) {
    // Relative auth base: same origin as the page. No absolute URL, no
    // 127.0.0.1, no api.beta-bos.test.
    authBaseURL = '';
}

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
const TENANT_SLUG_STORAGE_KEY = 'tenant_slug';

// T-527-Remediation: store-admin no longer keeps the API key in localStorage
// or in request headers. Bootstrap and auth go through session + CSRF only.
// The gateway credential lives exclusively in the runtime signer process.
export function getStoredApiKey(): string | null {
    return null;
}

export function setStoredApiKey(_key: string): void {
    // No-op: API key is never stored client-side.
}

export function getStoredTenantSlug(): string | null {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem(TENANT_SLUG_STORAGE_KEY);
}

export function setStoredTenantSlug(slug: string): void {
    if (typeof window === 'undefined') {
        return;
    }

    localStorage.setItem(TENANT_SLUG_STORAGE_KEY, slug);
    api.defaults.headers.common['X-Store-Slug'] = slug;
    webAuth.defaults.headers.common['X-Store-Slug'] = slug;
}

export function clearStoredTenantSlug(): void {
    if (typeof window === 'undefined') {
        return;
    }

    localStorage.removeItem(TENANT_SLUG_STORAGE_KEY);
    delete api.defaults.headers.common['X-Store-Slug'];
    delete webAuth.defaults.headers.common['X-Store-Slug'];
}

export function clearStoredApiKey(): void {
    if (typeof window === 'undefined') {
        return;
    }

    localStorage.removeItem(STORE_API_KEY_STORAGE_KEY);
    delete api.defaults.headers.common['X-Store-Api-Key'];
    delete webAuth.defaults.headers.common['X-Store-Api-Key'];
}

export async function clearAppAuth(): void {
    clearStoredApiKey();
    clearStoredTenantSlug();
}

export const api = axios.create({
    baseURL: apiBaseURL,
    withCredentials: true,
});

export const webAuth = axios.create({
    baseURL: authBaseURL,
    withCredentials: true,
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
});

api.interceptors.request.use((config) => {
    if (csrfToken && ['post', 'put', 'patch', 'delete'].includes(config.method || 'get')) {
        config.headers['X-XSRF-TOKEN'] = csrfToken;
    }
    return config;
});

webAuth.interceptors.request.use((config) => {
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
    const data = (error instanceof AxiosError ? error.response?.data : undefined) as { code?: string; message?: string } | undefined;
    if (data?.message) {
        return translateBackendMessage(data.message);
    }
    if (error instanceof AxiosError) {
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