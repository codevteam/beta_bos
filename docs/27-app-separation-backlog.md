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

### Phase 6 — Media lifecycle

#### کارهای ایجنت

1. upload flow را به API واقعی وصل کن.
2. list / preview / public delivery / signed delivery را کامل کن.
3. مطمئن شو UI هیچ storage path خامی render نمی‌کند.
4. برای mediaهای private URL امضاشده برگردان.
5. برای upload دوباره‌نمایش‌پذیری بعد از refresh را اثبات کن.

#### acceptance testها

- upload success
- upload invalid/oversize
- preview URL presence
- public media visibility
- private media signed delivery

#### خروجی مورد انتظار

- media بعد از upload دوباره قابل مشاهده باشد.
- preview فقط با URL مصرفی API انجام شود.
- storage path در frontend نمایش داده نشود.

#### وضعیت تکمیل

- `ProductMediaController::serializeMedia` حالا `preview_url` برای mediaهای public برمی‌گرداند و برای mediaهای private `null`.
- `PublicStorefrontController::serializeProduct` نیز `preview_url` برای mediaهای public برمی‌گرداند.
- store-admin و storefront UI از `preview_url` برای نمایش media استفاده می‌کنند و storage path خام نمایش نمی‌دهند.
- `ProductMediaApiTest` با ۲۳ تست و ۶۷ assertion شامل acceptance testهای preview URL و signed delivery است.
- Suite کامل: ۲۴۸ تست پاس / ۷۸۳ assertion، Pint سبز.

### Phase 7 — Page errors collection

#### کارهای ایجنت

1. خطاهای route mismatch، auth mismatch، API mismatch و media mismatch را جدا ثبت کن.
2. برای هر app smoke test داشته باش.
3. mapping خطا به app درست را ثابت کن.
4. خطاهای 404/401/403/validation را پوشش بده.

#### acceptance testها

- smoke test برای هر app
- 404/401/403/validation handling
- tenant isolation
- field mismatch

#### خروجی مورد انتظار

- هر خطا به app درست نسبت داده شود.
- صفحه‌های خطا از contract app جدا پیروی کنند.

#### وضعیت تکمیل

- هر سه app (platform-admin، store-admin، storefront) `ErrorView.vue` دارند که 404/401/403/500 را نمایش می‌دهد.
- روترهای هر سه app به جای redirect برای route نامعلوم، صفحه خطای مناسب نمایش می‌دهند.
- `PageErrorSmokeTest` با ۸ تست پاس / ۱۰ assertion اضافه شد و 404/401/403/422/private media mismatch را پوشش می‌دهد.
- Suite کامل: ۲۴۸ تست پاس / ۷۸۳ assertion، Pint سبز.

## وضعیت فعلی

- Phase 3 auth separation کامل است.
- Phase 4 localization contract کامل است.
- Phase 5 validation دوطرفه کامل است.
- Phase 6 کامل است.
- Phase 7 کامل است.

## پیام برای ایجنت کد نویس

ابتدا Phase 6 را کامل کن: media lifecycle را به API واقعی وصل کن، preview و signed delivery را نهایی کن و acceptance testهایش را سبز نگه دار. بعد از آن مستقیماً سراغ Phase 7 برو و page-errors collection را با smoke testهای هر سه app تکمیل کن. بعد از هر فاز، docs و backlog را با وضعیت واقعی هم‌راستا کن و قبل از تحویل، `artisan test` و `pint --test` را اجرا کن.
