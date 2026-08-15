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

const tenantHost = import.meta.env.VITE_TENANT_HOST || 'demo.beta-bos.test';
webAuth.interceptors.request.use((config) => {
    config.headers['X-Tenant-Host'] = tenantHost;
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
