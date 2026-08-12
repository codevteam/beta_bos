import { getLocale, t } from './i18n';

const intlLocale: Record<string, string> = {
    fa: 'fa-IR',
    en: 'en-US',
};

export function formatPrice(priceInRial: number): string {
    const locale = intlLocale[getLocale()] ?? 'en-US';
    const amount = (priceInRial / 10).toLocaleString(locale);

    return `${amount} ${t('currency.toman')}`;
}
