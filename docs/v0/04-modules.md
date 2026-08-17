# نقشه ماژول‌ها

| ماژول | هدف | فاز | وابستگی |
|---|---|---|---|
| Identity & Access | کاربر، نقش و دسترسی | MVP | — |
| Tenant & Store Settings | فروشگاه، دامنه و تنظیمات | MVP | Identity |
| Catalog | دسته، محصول، تنوع و رسانه | MVP | Tenant |
| Storefront | نمایش فروشگاه و صفحات محتوا | MVP | Catalog |
| Cart & Checkout | سبد و ثبت سفارش | MVP | Catalog, Customer |
| Order | وضعیت و عملیات سفارش | MVP | Checkout |
| Payment | شروع و تأیید پرداخت | MVP | Order |
| Shipping | روش/هزینه ارسال | MVP | Order |
| Notification | پیام‌های تراکنشی | MVP | Order, Payment |
| Customer | مشتری و آدرس‌ها | MVP | Checkout |
| SEO & CMS | صفحات ثابت و SEO پایه | MVP | Storefront |
| Inventory | موجودی پیشرفته و هشدار | فاز 2 | Catalog, Order |
| Analytics | گزارش پایه فروش و عملیات | فاز 2 | Order |
| AI Content | متن محصول و انتشار کانال‌ها | فاز 3 | Catalog |
| Theme SDK | توسعه قالب کنترل‌شده | فاز 4 | Storefront |
| Plugin & Webhook | اتصال‌های توسعه‌پذیر | فاز 4 | Events |
| Marketplace | نمایش اختیاری محصولات | فاز 5 | Catalog, Consent |
| CRM/Loyalty/Wallet | رشد مشتری و تعامل | پس از اثبات | Customer, Order |

## قاعده طراحی

هر ماژول مالک دامنه داده و قراردادهای خود است؛ اما در MVP می‌تواند در یک برنامه یکپارچه (modular monolith) پیاده‌سازی شود. جداسازی سرویس‌ها فقط با نیاز واقعی مقیاس یا استقلال استقرار انجام می‌شود.
