# payment-gate-gate.md

## commit state (T-513G)

- کل مسیر callback پرداخت در دو commit متوالی خودکفاست: `Align payment attempt
  idempotency model` و `Finalize payment callback remediation`.
- شامل: قرارداد `PaymentInitiationResult`، رفتار callback URL در `CheckoutController`،
  `ProcessPaymentCallback`، middleware `signed` روی مسیر callback، error rendering در
  `bootstrap/app.php`، production callback، تست‌های callback، migrationهای موردنیاز
  (order_state_history، shipping_method، payment_attempts) و اسناد T-513.
- فایل‌های نامرتبط (media، onboarding، storage bridge و...) در commit نیستند و در
  working tree دست‌نخورده می‌مانند.

## objective

قبل از فعال‌سازی فاز ۸ commerce، درگاه پرداخت، sandbox، قرارداد callback و سیاست ارسال
را انتخاب و مستند کن. این گیت فقط انتخاب و مستندسازی است؛ production فعال نمی‌شود.
پس از T-513، بازنگری (remediation) سه حوزهٔ callback انجام شد: retry واقعی،
اجرای اجباری signed URL موقت و هندل ایمن payload نامعتبر. سپس T-513D پردازش
callback را atomic و idempotent کرد. T-513E مدل PaymentAttempt را با Option A
هم‌راستا کرد: attemptها تاریخچهٔ کامل هستند و duplicate delivery با کلید قطعی
callback_key (به‌جای unique روی payment_id) مسدود می‌شود.

## current implementation

- `backend/app/Services/FakePaymentService.php`: sandbox فعلی با HMAC-SHA256.
- `backend/app/Http/Controllers/Api/V1/Customer/CheckoutController.php`: checkout با idempotency و snapshot قیمت.
- `backend/app/Http/Controllers/Api/V1/Customer/PaymentCallbackController.php`: validation هم‌زمان edge با قرارداد خطا.
- `backend/app/Jobs/ProcessPaymentCallback.php`: job مخصوص retry پرداخت با ۵ تلاش و backoff صریح.
- `backend/app/Jobs/SendTransactionalNotification.php`: job جدا برای اعلان؛ retry اعلان از retry پرداخت جدا است.
- `backend/tests/Feature/CheckoutOrderPaymentTest.php`: تست‌های checkout، callback و isolation.
- `backend/tests/Feature/PaymentCallbackContractTest.php`: تست‌های signed URL و payload نامعتبر (T-513B/C).
- `backend/tests/Feature/PaymentCallbackRetryTest.php`: تست‌های retry job (T-513A).
- `backend/tests/Feature/PaymentCallbackIdempotencyTest.php`: تست‌های idempotency اتمیک (T-513D/E).
- `backend/database/migrations/2026_08_18_000002_align_payment_attempt_idempotency.php`: مدل Option A با `callback_key` (T-513E).

## sandbox policy

- از `FakePaymentService` با HMAC-SHA256 استفاده می‌شود.
- callback URL از `URL::temporarySignedRoute` تولید می‌شود و فقط URL موقت پذیرفته می‌شود.
- amount و currency در callback با مقدار order snapshot مقایسه می‌شود.
- signature نامعتبر یا mismatch باعث 403 می‌شود.
- replay callback idempotent است.
- stock در checkout lock می‌شود (`lockForUpdate`) و oversell prevented می‌شود.

## callback contract

| field | rule |
|---|---|
| method | POST |
| url auth | Laravel signed route موقت (`signed` middleware)؛ expired، modified و بدون `expires` رد می‌شود |
| payload auth | `X-Signature` header با HMAC-SHA256؛ قبل از dispatch هم‌زمان بررسی می‌شود |
| tenant | `tenant.resolve` middleware از Host؛ `tenant_id` از client پذیرفته نمی‌شود |
| api key | `api.key` middleware؛ کلید فقط به tenant همان Host محدود است |
| idempotency | payment داخل transaction با `lockForUpdate` خوانده و status دوباره بررسی می‌شود؛ replay و callback هم‌زمان فقط یک بار پردازش می‌شود |
| duplicate guard | `payment_attempts.callback_key` (SHA-256 payload) با unique index؛ تحویل تکراری همان callback قطعاً رد می‌شود؛ attemptهای متفاوت (failure/retry) مجازند |
| amount | int، با `order.total_amount` تطبیق می‌شود |
| currency | string، با `order.currency` تطبیق می‌شود |
| rollback | در صورت failure، payment pending می‌ماند و order status تغییر نمی‌کند |
| retry | job `ProcessPaymentCallback` با ۵ تلاش و backoff `[60, 120, 300, 600, 900]` |
| notification retry | job جدا `SendTransactionalNotification` با backoff خودش؛ روی retry پرداخت حساب نمی‌شود |

## error contract (callback)

پاسخ خطای callback فقط `code`، `message`، `request_id` و `params` دارد. هیچ
payload خام، secret، token، PII یا stack trace در پاسخ نیست.

| case | status | code | params |
|---|---|---|---|
| payload یا signature خالی | 422 | `VALIDATION_ERROR` | `payload`، `signature` |
| JSON نامعتبر یا non-object | 422 | `VALIDATION_ERROR` | `payload: invalid_json` |
| فیلد الزامی missing | 422 | `VALIDATION_ERROR` | نام فیلد: `required` |
| type نامعتبر | 422 | `VALIDATION_ERROR` | نام فیلد: `invalid` |
| payment ناشناخته | 422 | `VALIDATION_ERROR` | `provider_payment_id: not_found` |
| URL expired/tampered/بدون expires | 403 | `SIGNATURE_INVALID` | `signature` یا `expires` |
| HMAC نامعتبر | 403 | `PAYMENT_CALLBACK_ERROR` | `signature: invalid` |
| amount/currency mismatch | 403 | `PAYMENT_CALLBACK_ERROR` | `amount` یا `currency` |

## retry policy (T-513A)

- job اختصاصی `ProcessPaymentCallback` با `tries = 5` و backoff صریح `[60, 120, 300, 600, 900]`.
- job tenant context را از `provider_payment_id` روی payment برقرار می‌کند؛ در worker
  واقعی بدون request هم scope tenant درست می‌ماند.
- failure گذرا (مثلاً خطای provider) توسط worker با backoff دوباره اجرا می‌شود.
- failure دائمی (HMAC، amount/currency mismatch، payload نامعتبر) fail-fast است و
  بودجهٔ retry گذرا را مصرف نمی‌کند.
- در طول retry، payment pending و order `pending_payment` می‌ماند. بعد از آخرین
  تلاش هم همین state حفظ می‌شود.
- اعلان `payment.succeeded` در همان transaction ثبت و بعد از commit به‌عنوان job
  جدا dispatch می‌شود. failure اعلان هرگز payment را fail نمی‌کند و retry آن روی
  شمارندهٔ retry پرداخت حساب نمی‌شود.

## atomic idempotency (T-513D) و مدل PaymentAttempt (T-513E)

- پردازش callback در `FakePaymentService::handleCallback` به این ترتیب اجرا می‌شود:
  HMAC → decode → فیلدهای الزامی → محاسبهٔ `callback_key` → `DB::transaction` →
  `lockForUpdate` روی payment → بررسی دوبارهٔ `isFinal` → بررسی تکراری‌بودن `callback_key` →
  amount/currency → update و attempt و اعلان و state history.
- `isFinal` خارج از transaction خوانده نمی‌شود؛ دو callback هم‌زمان روی lock ردیف سریال
  می‌شوند و فقط اولی attempt، اعلان و `order.paid` می‌سازد.
- انتخاب: **Option A**. `Payment::attempts()` همان `hasMany` است و PaymentAttempt
  تاریخچهٔ کامل attemptهاست. unique index روی `payment_id` حذف شد تا failure و retry
  مجاز باشند؛ به‌جای آن `callback_key` (SHA-256 امضاشدهٔ payload) با unique index
  اضافه شد.
- `callback_key` قطعی است: تحویل دوبارهٔ همان callback همان کلید را می‌سازد، پس
  duplicate delivery هرگز ردیف دوم نمی‌سازد. ردیف‌های قدیمی (بدون callback_key)
  NULL دارند و با unique index تداخل ندارند.
- حتی اگر race از re-check عبور کند، دومین insert با همان `callback_key` رد می‌شود و
  کل transaction (از جمله اعلان و state history) rollback می‌شود.
- callback تکراری (replay یا double-delivery) هیچ رکورد جدیدی نمی‌سازد و order فقط یک بار paid می‌شود.
- دقیقاً یک settle موفق و یک اعلان `payment.succeeded` وجود دارد؛ ردیف‌های failure
  مجزا با `failure_reason` ثبت می‌شوند.
- migration جدید (`2026_08_18_000002_align_payment_attempt_idempotency`) additive است
  و rollback آن با پیش‌شرط امن انجام می‌شود (T-513H).

## migration policy (T-513H)

- `2026_08_18_000002_align_payment_attempt_idempotency`:
  - up(): حذف unique روی `payment_id`، افزودن `callback_key` (nullable، ۶۴ کاراکتر)
    با unique index. ردیف‌های موجود NULL دارند و با index تداخل ندارند.
  - down(): اگر حداقل یک payment بیش از یک attempt داشته باشد، rollback با خطای
    واضح aborts می‌شود (پیش‌شرط: تاریخچهٔ Option A). هیچ ردیفی حذف، merge یا
    truncate نمی‌شود؛ schema، داده و رکورد migration دست‌نخورده می‌ماند.
  - down(): اگر همهٔ paymentها حداکثر یک attempt دارند، `callback_key` حذف و
    unique روی `payment_id` بازگردانده می‌شود؛ داده حفظ می‌شود.
  - بعد از rollback موفق، re-apply مجاز است و دوباره حالت Option A برقرار می‌شود.
- سیاست: rollback تاریخچهٔ پرداخت را هرگز حذف یا فشرده نمی‌کند؛ در صورت وجود
  history، به‌جای rollback، `callback_key` حفظ می‌شود.
- retry گذرا، fail-fast دائمی، HMAC، signed URL، API-key و tenant isolation حفظ می‌شوند.
- `tenant_id` هرگز از client پذیرفته نمی‌شود؛ lookup payment با scope tenant است.

## gateway options

| گزینه | پشتیبانی IRR | sandbox | کارمزد | trade-off |
|---|---|---|---|---|
| ZarinPal | بله | بله | ۲.۵–۳٪ | پذیرش بالا، API قدیمی |
| PayPing | بله | بله | ۲–۲.۵٪ | API مدرن، مستندات ضعیف‌تر |
| Stripe | خیر | بله | ۲.۹٪+ | نیاز به تبدیل IRR، PCI |
| Fake (فعلی) | بله | بله | ۰٪ | فقط توسعه |

## decision

- sandbox: `FakePaymentService` باقی بماند.
- production: پس از انتخاب درگاه، adapter جدید اضافه شود.
- callback: قرارداد فعلی حفظ شود؛ validation هم‌زمان edge الزامی است.
- signed URL: فقط `URL::temporarySignedRoute`؛ expired، modified و بدون `expires` رد شود.
- idempotency: `Idempotency-Key` header اجباری باشد.
- amount/currency: در callback با order snapshot تطبیق داده شود.
- rollback: در صورت failure، payment pending و order `pending_payment` بماند.
- retry: job `ProcessPaymentCallback` با ۵ تلاش و backoff؛ permanent خطا fail-fast.
- tenant isolation: `tenant.resolve` و `api.key` روی callback اجباری باشد.

## proof

- تست focused (T-513 تا T-513H): `CheckoutOrderPaymentTest` (۱۸)، `PaymentCallbackContractTest` (۱۱)،
  `PaymentCallbackRetryTest` (۵)، `OrderNotificationTest` (۵)، `PaymentCallbackIdempotencyTest` (۷)،
  `PaymentAttemptMigrationTest` (۶) = ۵۲ تست سبز (۴۰۳ assertion).
- تست migration شامل: apply، چند attempt برای یک payment، unique بودن `callback_key`،
  abort rollback هنگام وجود history، rollback امن بدون history و re-apply.
- suite کامل: ۳۷۳ passed (۱۴۶۷ assertions).
- Pint: passed (۲۶۲ فایل).
- `git diff --check`: بدون خطا.
- تأیید clean checkout از worktree ایزوله: migrate + تست‌های focused سبز.
- build هر چهار app (platform-admin، site، store-admin، storefront): سبز.
