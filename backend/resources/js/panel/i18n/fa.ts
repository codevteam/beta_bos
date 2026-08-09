export const translations: Record<string, (params?: Record<string, unknown>) => string> = {
    'validation.required': () => 'وارد کردن این فیلد الزامی است.',
    'validation.email': () => 'آدرس ایمیل معتبر نیست.',
    'validation.string': () => 'این فیلد باید متن باشد.',
    'validation.numeric': () => 'این فیلد باید عدد باشد.',
    'validation.min': (params) => `حداقل ${String(params?.min ?? 0)} باید باشد.`,
    'validation.max': (params) => `حداکثر ${String(params?.max ?? 0)} باید باشد.`,
    'validation.in': () => 'مقدار انتخاب شده معتبر نیست.',
    'validation.unique': () => 'این مقدار قبلاً ثبت شده است.',
    'validation.exists': () => 'منبع انتخابی وجود ندارد.',
    'validation.regex': () => 'قالب فیلد معتبر نیست.',
    'password.min_length': (params) => `رمز عبور باید حداقل ${String(params?.min ?? 8)} کاراکتر باشد.`,
    'password.uppercase': () => 'رمز عبور باید حداقل یک حرف بزرگ داشته باشد.',
    'password.lowercase': () => 'رمز عبور باید حداقل یک حرف کوچک داشته باشد.',
    'password.number': () => 'رمز عبور باید حداقل یک عدد داشته باشد.',
    'password.special': () => 'رمز عبور باید حداقل یک کارکتر خاص داشته باشد.',
    'password.confirmed': () => 'تکرار رمز عبور مطابقت ندارد.',
    'auth.invalid_credentials': () => 'اطلاعات ورود نادرست است.',
    'auth.unauthorized': () => 'لطفاً ابتدا وارد شوید.',
    'auth.access_denied': () => 'شما دسترسی لازم برای این عملیات را ندارید.',
    'product.not_found': () => 'محصول پیدا نشد.',
    'product.inactive': () => 'این محصول فعال نیست.',
    'product.out_of_stock': () => 'موجودی محصول تمام شده است.',
    'media.not_found': () => 'رسانه پیدا نشد.',
    'server.error': () => 'خطایی رخ داده است. لطفاً دوباره تلاش کنید.',
    'rate_limited': () => 'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً چند لحظه صبر کنید.',
};

export function translate(code: string, params?: Record<string, unknown>): string {
    const fn = translations[code];
    if (fn) {
        return fn(params);
    }
    if (code.startsWith('validation.')) {
        return 'خطای اعتبارسنجی.';
    }
    if (code.startsWith('password.')) {
        return 'خطای اعتبارسنجی رمز عبور.';
    }
    return 'خطایی رخ داده است.';
}
