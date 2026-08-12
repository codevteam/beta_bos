export const messages: Record<string, (params?: Record<string, unknown>) => string> = {
    'app.title': () => 'فروشگاه',
    'app.brand': () => 'فروشگاه آنلاین',

    'nav.home': () => 'خانه',
    'nav.products': () => 'محصولات',
    'nav.categories': () => 'دسته‌بندی‌ها',
    'nav.cart': () => 'سبد خرید',

    'home.hero.title': () => 'به فروشگاه ما خوش آمدید',
    'home.hero.subtitle': () => 'پردازش سفارش با کیفیت و سرعت بالا',
    'home.featured': () => 'محصولات ویژه',
    'home.view_all': () => 'مشاهده همه',

    'product.list.title': () => 'محصولات',
    'product.list.empty': () => 'محصولی یافت نشد.',
    'product.detail.add_to_cart': () => 'افزودن به سبد',
    'product.detail.description': () => 'توضیحات',
    'product.detail.variants': () => 'تنوع‌ها',
    'product.detail.sku': () => 'شناسه',
    'product.detail.price': () => 'قیمت',
    'product.detail.stock': () => 'موجودی',
    'product.detail.select_variant': () => 'انتخاب تنوع',

    'category.list.title': () => 'دسته‌بندی‌ها',
    'category.list.empty': () => 'دسته‌بندی وجود ندارد.',

    'common.loading': () => 'در حال بارگذاری...',
    'common.error': () => 'خطایی رخ داده است. لطفاً دوباره تلاش کنید.',
    'common.not_found': () => 'یافت نشد.',

    'status.active': () => 'فعال',
    'status.draft': () => 'پیش‌نویس',
    'status.archived': () => 'آرشیو',
    'status.in_stock': () => 'موجود',
    'status.out_of_stock': () => 'ناموجود',
    'status.visibility.public': () => 'عمومی',
    'status.visibility.private': () => 'خصوصی',
    'currency.toman': () => 'تومان',

    'footer.rights': () => 'تمام حقوق محفوظ است.',
    'common.previous': () => 'قبلی',
    'common.next': () => 'بعدی',
    'common.page': () => 'صفحه',
    'common.of': () => 'از',

    'auth.login.title': () => 'ورود',
    'auth.login.submit': () => 'ورود',
    'auth.login.loading': () => 'در حال ورود...',
    'auth.invalid_credentials': () => 'ایمیل یا رمز عبور نامعتبر است.',
    'fields.email': () => 'ایمیل',
    'fields.password': () => 'رمز عبور',
};