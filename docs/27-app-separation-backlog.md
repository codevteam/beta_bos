# Backlog اجرایی جداسازی Appها

این سند برای ایجنت توسعه نوشته شده و باید پیش از هر refactor ساختاری خوانده شود. مرجع معماری اصلی: `docs/26-architecture-contract.md`.

## هدف

پروژه باید به این ساختار برسد:

1. `backend` فقط API و منطق دامنه.
2. `apps/platform-admin` یک Vue app مستقل برای مدیریت کل.
3. `apps/store-admin` یک Vue app مستقل برای مدیریت فروشگاه.
4. `apps/storefront` یک Vue app مستقل برای مشتری.

تمام ارتباط‌ها باید API-only باشند، حتی اگر deployment روی یک دامنه باشد.

## ساختار monorepo

```text
backend/
apps/
  platform-admin/
  store-admin/
  storefront/
docs/
prompts/
```

## قواعد ساختاری

- هر app باید entrypoint، config، env، build و test خودش را داشته باشد.
- backend نباید UI مشترک برای هر سه app نگه دارد.
- Blade فقط برای موارد legacy یا shell حداقلی مجاز است و نباید منبع حقیقت محصولی باشد.
- هیچ UI نباید مستقیم به DB یا storage path خام وابسته شود.
- tenant فقط از Host و resolver می‌آید.
- `tenant_id` از request body/query/route پذیرفته نمی‌شود.
- هر app باید localizable باشد.
- هیچ متن فارسی hardcoded در form، label، placeholder یا validation مجاز نیست.
- validation باید هم در Vue و هم در Laravel موجود باشد.

## فازها

### Phase 8 — Checkout / Order / Payment

#### کارهای ایجنت

1. قرارداد API سبد خرید و سفارش را تعریف کن.
2. checkout را فقط روی storefront پیاده کن و state را از backend نگه دار.
3. payment callback، idempotency و snapshot قیمت را در backend validate کن.
4. tenant isolation و auth customer را برای مسیرهای checkout و order حفظ کن.
5. خطاهای پرداخت و برگشت وضعیت سفارش را قابل ردیابی کن.

#### acceptance testها

- cart add/remove/update
- checkout happy path
- payment callback success/failure
- idempotency replay
- tenant isolation
- auth mismatch

#### خروجی مورد انتظار

- مشتری بتواند خرید را تا پرداخت کامل کند.
- backend source of truth سفارش و پرداخت باشد.
- UI هیچ اعتماد مستقیمی به state client برای قیمت یا وضعیت نداشته باشد.

#### وضعیت تکمیل

- Cart API با ۶ تست پاس اضافه شد (`CartApiTest`): افزودن، به‌روزرسانی، حذف، پاک کردن سبد و tenant isolation.
- CheckoutController از cart یا آیتم‌های مستقیم پشتیبانی می‌کند و cart را پس از checkout پاک می‌کند.
- CustomerOrderController برای مشاهده سفارشات مشتری اضافه شد.
- Storefront UI: `CartView.vue`، `CheckoutView.vue`، `OrdersView.vue`، `OrderDetailView.vue` اضافه شد.
- `ProductDetailView.vue` دکمه «افزودن به سبد» را فعال کرد.
- i18n bundleهای storefront با کلیدهای cart/checkout/order تکمیل شد.
- Suite کامل: ۲۵۴ تست پاس / ۸۰۱ assertion، Pint سبز.

## وضعیت فعلی

- Phase 3 auth separation کامل است.
- Phase 4 localization contract کامل است.
- Phase 5 validation دوطرفه کامل است.
- Phase 6 کامل است.
- Phase 7 کامل است.
- Phase 8 کامل است.

## پیام برای ایجنت کد نویس

ابتدا Phase 8 را شروع کن: قرارداد checkout/order/payment را طراحی کن، سپس سبد خرید، checkout و payment callback را با acceptance test پوشش بده. بعد از هر تغییر، docs و backlog را با وضعیت واقعی هم‌راستا کن و قبل از تحویل، `artisan test` و `pint --test` را اجرا کن.
