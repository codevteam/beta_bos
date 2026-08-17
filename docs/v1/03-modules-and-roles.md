# ماژول‌ها و نقش‌ها

## کاربرد

این فایل مرز دامنه‌های محصول، نقش‌های کاربر و بسته‌بندی قابلیت‌ها را تعریف می‌کند.

## ماژول‌های اصلی

| ماژول | مسئولیت | فاز هدف |
|---|---|---|
| Identity & Access | کاربر، نقش و مجوز | پایه |
| Tenant & Store Settings | فروشگاه، دامنه و تنظیمات | پایه |
| Catalog | دسته، محصول، variant و publish | پایه |
| Media | upload، اتصال، ترتیب و delivery | پایه |
| Storefront | نمایش عمومی فروشگاه | فعال |
| Customer | مشتری و آدرس | commerce |
| Cart & Checkout | سبد و ثبت checkout | commerce |
| Order | state و عملیات سفارش | commerce |
| Payment | شروع و تأیید پرداخت | commerce |
| Shipping | روش و هزینه ارسال | commerce |
| Notification | اعلان تراکنشی و وضعیت ارسال | onboarding/commerce |
| SEO & CMS | صفحه و SEO پایه | storefront |
| Inventory | موجودی پیشرفته و هشدار | رشد |
| Analytics | گزارش پایه | رشد |
| AI Content | تولید محتوای کنترل‌شده | رشد |
| Theme SDK | قالب توسعه‌پذیر | اکوسیستم |
| Plugin & Webhook | اتصال‌های بیرونی | اکوسیستم |
| Marketplace | انتشار اختیاری محصول | شبکه |

هر ماژول مالک داده و قرارداد خود را دارد. در MVP modular monolith مجاز است. جداسازی سرویس فقط با نیاز واقعی انجام می‌شود.

## نقش‌ها

- Platform Admin: مدیریت کل پلتفرم.
- Store Owner: bootstrap، recovery و دسترسی کامل فروشگاه.
- Store Manager: عملیات فروشگاه، catalog و تأیید staff.
- Store Staff: اجرای وظیفه با مجوز محدود.
- Customer: مشاهده storefront، پروفایل و سفارش خود.
- Developer: دسترسی تشخیصی محدود در صورت تصویب آینده.

## قواعد دسترسی

- platform user در سطح کل سامانه یکتا است.
- staff و customer در tenant خود یکتا هستند.
- یک شخص می‌تواند در چند tenant نقش متفاوت داشته باشد.
- customer به مسیر مدیریت دسترسی ندارد.
- نقش به‌تنهایی کافی نیست؛ tenant policy و auth flow نیز باید بررسی شود.

