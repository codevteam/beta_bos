import { messages as fa } from './fa';
import { messages as en } from './en';

export type Locale = 'fa' | 'en';

const locales: Record<Locale, Record<string, (params?: Record<string, unknown>) => string>> = {
    fa,
    en,
};

let currentLocale: Locale = 'fa';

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
    return translate(key, params);
}
