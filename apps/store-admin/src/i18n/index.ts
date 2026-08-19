import { messages as fa } from './fa';
import { messages as en } from './en';

export type Locale = 'fa' | 'en';

const locales: Record<Locale, Record<string, (params?: Record<string, unknown>) => string>> = {
    fa,
    en,
};

let currentLocale: Locale = 'fa';
const ERROR_CODE_PATTERN = /^[a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+$/i;
const UNSAFE_ERROR_VALUE_PATTERN = /(?:[A-Za-z]:)?[\\/]|\b(?:api[_ -]?key|token|secret|password)\s*[:=]|\b[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}\b|[{}<>]/i;

export function setLocale(locale: Locale): void {
    currentLocale = locale;
}

export function getLocale(): Locale {
    return currentLocale;
}

export function translate(key: string, params?: Record<string, unknown>): string {
    const bundle = locales[currentLocale];
    const fn = bundle[key];
    if (typeof fn === 'function') {
        return fn(params);
    }
    const fallback = locales.en[key];
    if (typeof fallback === 'function') {
        return fallback(params);
    }
    return key;
}

export function t(key: string, params?: Record<string, unknown>): string {
    const translated = translate(key, params);
    if (translated !== key) {
        return translated;
    }

    const value = key.trim();
    if (!value || ERROR_CODE_PATTERN.test(value) || UNSAFE_ERROR_VALUE_PATTERN.test(value)) {
        return translate('server.error');
    }

    return value;
}
