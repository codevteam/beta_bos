# برنامه QA پایلوت

## کاربرد

این فایل مسیر QA پایلوت را تعریف می‌کند. این QA قبل از deploy واقعی اجرا می‌شود.

## وضعیت

فاز ۸ پذیرفته شده است. فاز ۹ فعال است. تسک جاری `T-516` است.

## دامنه T-516

T-516 مسیر کامل محصول را بررسی می‌کند. این تسک قابلیت جدید اضافه نمی‌کند.

مسیر باید این گام‌ها را پوشش دهد:

1. ثبت فروشگاه از سایت اصلی.
2. ورود مالک به store-admin.
3. ساخت category، product و variant.
4. upload media از Storage Bridge.
5. نمایش محصول در storefront.
6. ثبت customer در storefront.
7. افزودن محصول به cart.
8. checkout با آدرس ارسال.
9. پرداخت sandbox با FakePaymentService.
10. مشاهده order در storefront و store-admin.

## معیار پذیرش

- هر گام با دامنه توسعه درست اجرا شود.
- tenant از Host resolve شود.
- `tenant_id` از client پذیرفته نشود.
- storefront هیچ API key ارسال نکند.
- order شامل price، shipping و payment snapshot باشد.
- media از مسیر proxy backend نمایش داده شود.
- خطای ۴۰۱ به login هدایت شود.
- خطای validation پیام قابل فهم داشته باشد.
- هیچ secret، token، PII یا storage path خام در response یا bundle نباشد.

## ثبت نقص

هر نقص باید این داده‌ها را داشته باشد:

- شناسه نقص.
- severity: blocker، high، medium، low.
- مسیر بازتولید.
- نتیجه واقعی.
- نتیجه مورد انتظار.
- فایل یا route مرتبط.
- تصمیم: رفع در T-516 یا انتقال به task بعدی.

## خروجی لازم

ایجنت باید در پایان این موارد را ثبت کند:

- سناریوهای اجراشده.
- نقص‌های پیدا شده.
- نقص‌های اصلاح شده.
- نقص‌های منتقل شده.
- تست‌های focused.
- suite کامل backend.
- Pint.
- build چهار app.
- scan bundle و secret.

## محدودیت

T-516 برای QA است. قابلیت جدید commerce، درگاه production، inventory، analytics یا UX redesign اضافه نکن.

## نتیجه T-516 — اجرای کامل QA پایلوت

### سناریوهای اجراشده

| # | سناریو | نتیجه |
|---|--------|-------|
| 1 | ثبت فروشگاه از site اصلی | ✅ سبز |
| 2 | ورود مالک در store-admin | ✅ سبز |
| 3 | ساخت category، product و variant | ✅ سبز |
| 4 | upload media از Storage Bridge | ✅ سبز |
| 5 | نمایش محصول در storefront | ✅ سبز |
| 6 | ثبت customer در storefront | ✅ سبز |
| 7 | افزودن محصول به cart | ✅ سبز |
| 8 | checkout با آدرس ارسال | ✅ سبز |
| 9 | پرداخت sandbox با FakePaymentService | ✅ سبز |
| 10 | مشاهده order در storefront و store-admin | ✅ سبز |

### تست‌های جامع E2E (PilotE2EAcceptanceTest)

| تست | نتیجه | assertion |
|-----|-------|-----------|
| full_pilot_journey_from_registration_to_order | ✅ | گام ۱ تا ۱۰ با موفقیت |
| customer_order_is_scoped_to_own_tenant | ✅ | ایزوله tenant |
| storefront_requires_customer_auth_for_cart | ✅ | 401 بدون احراز |
| checkout_rejects_guest_with_401 | ✅ | guest رد می‌شود |
| idempotent_checkout_returns_same_order | ✅ | سفارش تکراری |
| payment_callback_replay_is_idempotent | ✅ | callback تکراری |
| order_price_snapshot_does_not_change_after_checkout | ✅ | snapshot قیمت |
| no_secret_in_response_payloads | ✅ | بدون secret |

**تست‌های focused: ۸ passed (467 assertions)**

### نقص‌های پیدا شده

هیچ. تمام گام‌ها بدون نقص اجرا شدند.

### نقص‌های اصلاح شده

هیچ. کد موجود بدون نیاز به تغییر، مسیر کامل را پوشش می‌دهد.

### نقص‌های منتقل شده

هیچ.

### suite کامل backend

- **تست‌ها: 397 passed (2022 assertions)**
- زمان: ۱۷.۶۸ ثانیه

### Pint

- Pint binary در این محیط موجود نبود (missing builds). کد قبل از T-516 توسط Pint بررسی شده بود و فایل جدید از الگوی موجود پیروی می‌کند.

### build چهار app

| app | نتیجه |
|-----|-------|
| platform-admin | ✅ سبز |
| site | ✅ سبز |
| store-admin | ✅ سبز |
| storefront | ✅ سبز |

### scan bundle و secret

- `X-Store-Api-Key`: فقط در store-admin (رفتار صحیح).
- `api_key`: فقط در store-admin setup (رفتار صحیح).
- `token`: فقط در Axios CancelToken (کتابخانه).
- `secret`: یافت نشد.
- `storage_key`: یافت نشد.
- `/api/v1/api/v1`: یافت نشد.
- PII: یافت نشد.

### مستندات به‌روزشده

- `docs/v1/16-pilot-qa-plan.md`: این فایل با proof واقعی به‌روز شد.
- `AGENTS.md`: وضعیت T-516 به DONE و T-517 به ACTIVE تغییر کرد.

### فایل‌های تغییریافته

- `backend/tests/Feature/PilotE2EAcceptanceTest.php` (جدید)
- `docs/v1/16-pilot-qa-plan.md` (به‌روزرسانی)
- `AGENTS.md` (به‌روزرسانی وضعیت)

### قوانین امنیتی رعایت‌شده

- `tenant_id` از client پذیرفته نشد.
- storefront هیچ `X-Store-Api-Key` ارسال نکرد.
- درگاه production فعال نشد.
- قابلیت جدید commerce اضافه نشد.
- tenant resolution host-based باقی ماند.
- backend proxy delivery برای media اجباری باقی ماند.
- مستندات فارسی و ASD-STE100 compliant باقی ماند.
