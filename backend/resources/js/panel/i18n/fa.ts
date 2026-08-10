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
    'order.not_found': () => 'سفارش پیدا نشد.',
    'order.cancel.not_allowed': () => 'این سفارش در وضعیت فعلی قابل لغو نیست.',
    'order.status.pending_payment': () => 'در انتظار پرداخت',
    'order.status.paid': () => 'پرداخت‌شده',
    'order.status.shipped': () => 'ارسال‌شده',
    'order.status.delivered': () => 'تحویل‌شده',
    'order.status.cancelled': () => 'لغوشده',
    'order.status.draft': () => 'پیش‌نویس',
    'order.status.returned': () => 'مرجوع‌شده',
    'payment.status.pending': () => 'در انتظار',
    'payment.status.succeeded': () => 'موفق',
    'payment.status.failed': () => 'ناموفق',
    'payment.status.refunded': () => 'مستردشده',
    'orders.title': () => 'سفارش‌ها',
    'orders.empty': () => 'سفارشی ثبت نشده است.',
    'orders.loading': () => 'در حال بارگذاری...',
    'orders.customer': () => 'مشتری',
    'orders.status': () => 'وضعیت',
    'orders.total': () => 'مبلغ کل',
    'orders.date': () => 'تاریخ',
    'orders.actions': () => 'عملیات',
    'orders.view': () => 'مشاهده',
    'orders.back': () => 'بازگشت به فهرست سفارش‌ها',
    'orders.detail': () => 'جزئیات سفارش',
    'orders.items': () => 'اقلام سفارش',
    'orders.sku': () => 'شناسه',
    'orders.name': () => 'نام',
    'orders.price': () => 'قیمت',
    'orders.quantity': () => 'تعداد',
    'orders.line_total': () => 'جمع',
    'orders.payment': () => 'پرداخت',
    'orders.cancel': () => 'لغو سفارش',
    'orders.cancel_confirm': () => 'آیا از لغو این سفارش مطمئن هستید؟',
    'orders.cancelled': () => 'سفارش لغو شد.',
    'orders.customer_email': () => 'ایمیل مشتری',
    'orders.shipping_fee': () => 'هزینه ارسال',
    'orders.shipping_address': () => 'آدرس ارسال',
    'orders.total_amount': () => 'مبلغ نهایی',
    'orders.currency': () => 'واحد پول',
    'orders.error.load': () => 'خطا در بارگذاری سفارش‌ها.',
    'orders.error.load_detail': () => 'خطا در بارگذاری سفارش.',
    'orders.error.cancel': () => 'خطا در لغو سفارش.',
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
