# قرارداد معماری Beta BOS

این سند منبع حقیقت معماری اجرای فعلی پروژه است. هر تغییر بعدی باید با این قرارداد
هم‌سو باشد یا با تصمیم جدید در `docs/18-decisions.md` ثبت شود.

## هدف ساختار

پروژه به‌صورت monorepo اجرا می‌شود و چهار workspace جدا دارد:

1. `backend` برای API، tenant resolution، auth، فایل، audit و business logic.
2. `apps/platform-admin` برای مدیریت کل.
3. `apps/store-admin` برای مدیریت فروشگاه.
4. `apps/storefront` برای مشتری و نمایش عمومی.

## قوانین اصلی

- backend فقط API ارائه می‌کند.
- UIها فقط از API مصرف می‌کنند.
- Blade یا page shell موقت نباید منبع حقیقت محصول باشد.
- deployment می‌تواند same-domain باشد، اما contract باید API-only باقی بماند.
- هر app build و release مستقل دارد، اما همگی داخل یک monorepo نگه‌داری می‌شوند.
- workspaceها باید از هم جدا باشند؛ استفادهٔ مشترک از `backend/resources/js/panel`
  برای همهٔ appها مجاز نیست.

## احراز هویت

سه مسیر auth جدا لازم است:

- Platform admin auth
- Store admin auth
- Customer auth

قواعد:

- tenant فقط از Host و middleware / resolver می‌آید.
- `tenant_id` از body/query/route پذیرفته نمی‌شود.
- platform admin نباید با store/customer اشتباه شود.
- store admin فقط tenant خود را می‌بیند.
- customer فقط read-only public data یا مسیر customer-auth را مصرف می‌کند.

## API key فروشگاه

هر فروشگاه پس از ثبت باید یک credential مخصوص app دریافت کند.

- credential در جدول `api_keys` به‌صورت hash ذخیره می‌شود و فقط یک بار نمایش داده می‌شود.
- credential ۶۴ کاراکتر تولید می‌شود (`bin2hex(random_bytes(32))`).
- credential از طریق هدر `X-Store-Api-Key` ارسال می‌شود.
- credential باید scoped باشد.
- credential باید قابل revoke و rotation باشد.
- frontend هر app فقط credential محدودشده را در localStorage یا فایل `.api_key` نگه می‌دارد.
- secret واقعی backend-only باقی می‌ماند.
- ثبت‌نام (`/api/v1/store/register`) فقط `api_key` برمی‌گرداند و session/create نمی‌کند.
- صفحه setup جدا برای `store-admin` و `storefront` پیاده‌سازی شده است.
- endpointهای عمومی storefront (`/public/*`) بدون `api_key` قابل دسترسی هستند.
- endpointهای store-admin، customer و media private/downed باید `X-Store-Api-Key` داشته باشند.

## ترجمه و محلی‌سازی

همهٔ appها باید localizable باشند.

- هیچ متن فارسی hardcoded در فرم، label، placeholder، button یا validation hint مجاز نیست.
- frontend باید از translation key و language bundle استفاده کند.
- backend فقط `code`، `params` و `request_id` تولید می‌کند.
- متن نهایی در frontend ترجمه می‌شود.
- admin می‌تواند `en` پیش‌فرض داشته باشد.
- storefront باید locale-aware باشد.

## فرم و validation

- validation باید هم در Vue و هم در Laravel وجود داشته باشد.
- Vue برای UX و Laravel برای enforcement.
- هیچ UI نباید فقط به backend validation تکیه کند.

## فایل و رسانه

- upload/list/reorder/detach/delete/public delivery/signed delivery فقط از API.
- UI نباید storage key یا path خام را نمایش دهد.
- API باید URL یا signed URL قابل نمایش دوباره برگرداند.
- media privacy policy فقط از backend می‌آید.

## تعهد برای backlog بعدی

پیش از افزودن feature جدید، باید مشخص شود:

- به کدام app تعلق دارد.
- کدام auth flow را مصرف می‌کند.
- کدام translation bundle را نیاز دارد.
- کدام API endpoint یا contract را مصرف می‌کند.
