# Beta BOS — دستور اجرایی و فهرست تسک‌های عامل توسعه

این فایل دستور اجرای عامل توسعه است. مرجع مستقل محصول و معماری در `docs/v1/` قرار دارد. عامل باید اولین تسک با وضعیت `ACTIVE` را اجرا کند. عامل نباید برای انتخاب تسک از کاربر سؤال کند.

اگر تسک `ACTIVE` کامل شده باشد، عامل باید آن را با proof به `DONE` تغییر دهد و اولین تسک `NEXT` را شروع کند. اگر تسک به پیش‌نیاز انجام‌نشده وابسته باشد، آن را اجرا نکند.

## ترتیب مطالعه

1. `docs/v1/README.md`
2. `docs/v1/01-project-brief.md`
3. `docs/v1/08-phases-and-roadmap.md`
4. این فایل
5. `README.dev.md`، بخش `Graphify knowledge-graph workflow`
6. فایل مالک موضوع تسک
7. کد و آزمون مرتبط

برای هر تغییر media، ابتدا `docs/v1/12-tenant-media-storage.md` را بخوان. storage فروشگاه و storage سایت اصلی دو مسیر جدا دارند.

کد و نتیجهٔ آزمون بر هر متن تاریخی اولویت دارند.

## وضعیت فعلی

- فاز ۸ commerce: **پذیرفته‌شده** (T-514D DONE).
- فاز ۹ پایلوت: **فعال**.
- T-507 restore drill: DONE با proof.
- T-515 pilot readiness: DONE با proof.
- T-516 pilot QA: DONE با proof.
- T-517 production plan: DONE با proof.
- T-518 deployment pipeline: **DONE** با proof repository-owned.
- T-521 security review: **DONE** با proof repository-owned.
- تسک بعدی: T-522 به‌صورت **PROPOSED / منتظر تأیید scope مالک محصول** است.
- قابلیت جدید commerce ممنوع است.
- T-501 تا T-520 در `tasks/archive.md` آرشیو شده‌اند و مرور مجدد آن‌ها فقط با
  regression، تغییر قرارداد یا یافتهٔ امنیتی مجاز است.
- `.php/php.ini` تغییر محلی کاربر و خارج از scope است؛ هرگز stage، commit، reset
  یا حذف نشود.

## تقسیم مسئولیت ایجنت‌ها

- **Developer agent:** کد backend، frontend، تست، migration و مستندات مربوط به
  تسک مصوب را تغییر می‌دهد.
- **DevOps agent:** Docker، Compose، Caddy، shared edge، store gateway، شبکه،
  volume، CI/CD، queue، scheduler و runtime زیرساختی را تغییر می‌دهد.
- تغییر مشترک فقط پس از ثبت قرارداد و مشخص شدن مالک فایل انجام شود.
- volumeهای PostgreSQL، Redis و media بدون تأیید صریح مالک حذف یا reset نشوند.
- `docker compose down` مجاز است؛ `down -v` و `docker volume prune` ممنوع است.

## قرارداد محیط توسعه

Core مرکزی است: `beta-bos.test`، `api.beta-bos.test`، `admin.beta-bos.test`،
PostgreSQL و Redis.

Store 1 مستقل است: `store1.test`، `panel.store1.test` و `media.store1.test`.
Frontendها، gateway و media bridge فروشگاه مستقل هستند. API مرکزی باید Host
فروشگاه را از gateway دریافت کند و tenant را فقط از host ثبت‌شده resolve کند.

## قرارداد preflight محیط توسعه

پیش از هر تست backend، browser acceptance یا تحلیل خطای runtime، عامل باید این
ترتیب را اجرا کند:

1. Developer وضعیت Docker daemon، compose projectهای `beta-bos-core` و
   `beta-bos-store1`، health API و دسترس‌پذیری PostgreSQL test را فقط بررسی می‌کند.
2. اگر daemon یا سرویس لازم اجرا نیست، Developer تست را `BLOCKED` گزارش می‌کند و
   علت، سرویس غایب و فرمان پیشنهادی را به DevOps می‌دهد. Developer Docker، Compose،
   network، volume یا runtime secret را تغییر نمی‌دهد.
3. DevOps مالک start، stop، rebuild، health check و بازیابی محیط است. DevOps پیش
   از گزارش آماده‌بودن، core و store1، API health و PostgreSQL test را بررسی می‌کند.
4. پس از گزارش DevOps، Developer config cache را clear می‌کند و focused test را
   دوباره اجرا می‌کند. نتیجهٔ قدیمی در محیط خاموش proof نیست.
5. هیچ عامل `down -v` یا `docker volume prune` اجرا نمی‌کند. `.php/php.ini` خارج
   از scope است.

## فهرست تسک‌های اجرایی

### T-501 — تکمیل storefront عمومی read-only

- وضعیت: `DONE`
- مالک: `apps/storefront` و backend public catalog
- پیش‌نیاز: فازهای پایه، catalog و media
- هدف: کاربر ناشناس بتواند catalog فعال یک فروشگاه را با API ببیند.

کارهای لازم:

1. مسیرهای عمومی home، categories، products و product detail را بررسی و تکمیل کن.
2. فقط محصول، category و media قابل مشاهده را نمایش بده.
3. loading، empty، 404 و server error را از قرارداد خطا نمایش بده.
4. tenant را از host و قرارداد backend بگیر. `tenant_id` را از client قبول نکن.
5. متن UI را از translation key بخوان. متن فارسی hardcoded اضافه نکن.
6. cart، checkout، payment، orders و login را در این تسک توسعه نده. اگر مسیر عمومی آن‌ها فعال است، آن را طبق phase gate محدود یا به فاز ۸ منتقل کن.
7. UI را فقط از public API تغذیه کن. به Blade یا state مستقل از API وابسته نشو.

معیار پذیرش:

- محصول active برای tenant درست نمایش داده شود.
- محصول inactive و media غیرقابل مشاهده نمایش داده نشود.
- tenant دیگر 404 بگیرد.
- صفحهٔ جزئیات محصول category و media مجاز را نشان دهد.
- صفحه در حالت loading، empty و error رفتار مشخص داشته باشد.
- هیچ secret، token، PII یا storage path خام در bundle یا response نباشد.
- آزمون acceptance مربوط به visibility و tenant isolation سبز باشد.
- build برنامهٔ storefront سبز باشد.

فایل‌های معمول مرتبط:

- `apps/storefront/src/App.vue`
- `apps/storefront/src/router/`
- `apps/storefront/src/views/`
- `apps/storefront/src/http.ts`
- `apps/storefront/src/i18n/`
- `backend/tests/Feature/AppSeparationAcceptanceTest.php`
- `backend/tests/Feature/CatalogAcceptanceTest.php`

### T-502 — پذیرش رسمی storefront و پاک‌سازی مسیرهای خارج از فاز

- وضعیت: `DONE`
- پیش‌نیاز: `T-501`
- هدف: storefront فقط read-only عمومی باشد و مسیرهای commerce زودتر فعال نشوند.

کارهای لازم:

1. آزمون acceptance کامل storefront را اضافه یا تکمیل کن.
2. route guard برای cart، checkout، payment و order را بررسی کن.
3. دسترسی customer را فقط برای فاز ۸ نگه دار.
4. متن و promptهای متناقض با read-only را اصلاح کن.
5. سند `docs/v1/08-phases-and-roadmap.md` را فقط با proof به‌روز کن.

معیار پذیرش:

- تمام public visibility و isolation testها سبز باشند.
- هیچ مسیر commerce در phase فعال قابل استفاده نباشد.
- build و تست frontend سبز باشد.
- وضعیت فاز ۵ در گزارش و سند یکسان باشد.

### T-503 — تکمیل public site و onboarding فروشگاه

- وضعیت: `DONE`
- پیش‌نیاز: `T-502`
- مالک: `apps/site` و backend onboarding
- هدف: مالک بتواند فروشگاه را ثبت و در صورت نیاز recovery کند.

کارهای لازم:

1. ثبت فروشگاه را در `apps/site` تکمیل کن.
2. پاسخ ثبت را با `slug` و credential محدودشده مدیریت کن.
3. recovery را با verification و rotation کلید پیاده کن.
4. secret واقعی را در log، response عمومی یا bundle قرار نده.
5. public docs و Swagger/OpenAPI را از site قابل دسترسی کن.
6. برای ثبت، recovery، rotation و isolation تست focused اضافه کن.

معیار پذیرش:

- ثبت فروشگاه از site انجام شود.
- کلید قبلی پس از rotation قابل استفاده نباشد.
- recovery بدون verification موفق نشود.
- credential به tenant درست محدود باشد.
- docs عمومی از site باز شود.

### T-504 — تکمیل bootstrap و جداسازی auth

- وضعیت: `DONE`
- پیش‌نیاز: `T-503`
- مالک: backend و appهای `store-admin` و `storefront`
- هدف: هر app قبل از user request، context فروشگاه و auth درست داشته باشد.

کارهای لازم:

1. `store/info` را اولین درخواست appهای وابسته کن.
2. app-auth و session auth را در client و router جدا نگه دار.
3. مسیر platform admin، store admin و customer را جدا بررسی کن.
4. store admin را فقط به tenant مجاز محدود کن.
5. customer را از مسیرهای مدیریت جدا کن.
6. تست‌های setup، session، api-key mismatch و cross-tenant access را تکمیل کن.

معیار پذیرش:

- app بدون setup، درخواست user-bound ارسال نکند.
- کلید tenant دیگر پذیرفته نشود.
- customer به مسیر مدیریت دسترسی نداشته باشد.
- هر auth flow فقط policy خودش را مصرف کند.

### T-505 — تکمیل identity و notification domain

- وضعیت: `DONE`
- پیش‌نیاز: `T-504`
- مالک: backend identity و notification
- هدف: هویت scoped و اعلان قابل audit برای onboarding و commerce آماده شود.

کارهای لازم:

1. `users` را به‌عنوان رکورد پایه و `user_identities` را برای scope نگه دار.
2. `identity_key` قطعی و unique را enforce کن.
3. platform identity را global و staff/customer identity را tenant-scoped کن.
4. event، template، delivery، preference، status و retry اعلان را مدل کن.
5. MVP را به email و in-app محدود کن.
6. secret و PII را از payload و audit حذف کن.

معیار پذیرش:

- یک کاربر بتواند در tenantهای مختلف identity جدا داشته باشد.
- identity فعال duplicate نشود.
- اعلان tenant دیگر قابل مشاهده نباشد.
- delivery status و retry قابل پیگیری باشد.
- failure ارسال باعث دادهٔ ناقص یا rollback نامشخص نشود.

### T-506 — فعال‌سازی commerce پس از gate

- وضعیت: `DONE`
- پیش‌نیاز: `T-505` و پذیرش فاز ۵ و ۷
- هدف: customer، cart، checkout، order، payment و shipping را امن پیاده کن.

این تسک تا عبور همهٔ پیش‌نیازها ممنوع است.

معیار پذیرش:

- قیمت در order snapshot شود.
- payment idempotent باشد.
- callback امضاشده بررسی شود.
- oversell کنترل شود.
- order state و audit کامل باشد.
- policy ارسال مشخص و آزمون‌شده باشد.

### T-507 — آمادگی پایلوت و انتشار

- وضعیت: `DONE`
- پیش‌نیاز: `T-506`
- هدف: release قابل rollback و recovery باشد.

کارهای لازم:

1. health check، request ID، log امن و smoke test را بررسی کن.
2. runbook incident و rollback را با محیط واقعی هماهنگ کن.
3. backup PostgreSQL، Redis و media را بررسی کن.
4. restore drill را در محیط شبیه production اجرا کن.
5. RPO و RTO را فقط با proof ثبت کن.
6. TLS، security headers، escalation و release checklist را بررسی کن.

## قانون انتخاب تسک

عامل همیشه این ترتیب را رعایت کند:

1. `T-501` را اجرا کند.
2. پس از proof، `T-502` را اجرا کند.
3. سپس به‌ترتیب `T-503`، `T-504` و `T-505` برود.
4. `T-506` و `T-507` را قبل از رفع `BLOCKED` اجرا نکند.
5. قابلیت جدید خارج از این فهرست را ابتدا در `docs/v1/10-future-and-decisions.md` ثبت کند.

## قوانین ثابت معماری و امنیت

- `backend` فقط API و منطق دامنه است.
- appها build، env، routing و release مستقل دارند.
- appها برای کار اصلی به Blade یا session-local state مستقل از API وابسته نیستند.
- tenant فقط از Host و `tenant.resolve` می‌آید.
- `tenant_id` از body، query یا route هرگز پذیرفته نمی‌شود.
- منبع tenant دیگر 404 می‌دهد، نه 403.
- هر write مسیر موفق، RBAC، isolation و edge case دارد.
- هر audited write failure atomicity و rollback قابل آزمون دارد.
- migration فقط additive و reversible است.
- cleanup نباید فایل یا دادهٔ tenant دیگر را حذف کند.
- secret، token، credential، PII و `storage_key` خصوصی در response، log، audit یا frontend bundle ممنوع است.
- backend فقط `code`، `params` و `request_id` تولید می‌کند.
- متن فارسی hardcoded در UI ممنوع است.
- storage path خام در UI نمایش داده نمی‌شود.
- مدیای فروشگاه فقط از طریق Storage Bridge یا fallback adapter مجاز به storage tenant منتقل می‌شود.
- backend به URL یا path دلخواه client درخواست نمی‌فرستد.
- hash و signature مدیا باید از مقصد storage تأیید شوند؛ مقدار browser به‌تنهایی معتبر نیست.

## روند اجرای هر تسک

1. تسک `ACTIVE` را بخوان و معیار پذیرش آن را استخراج کن.
2. پیش از exploration گسترده، Graphify را طبق `README.dev.md` بررسی و برای
   تعیین فایل‌ها و وابستگی‌های مرتبط استفاده کن.
3. فایل‌های مرتبط و آزمون‌های موجود را با گراف و source محدودشده پیدا کن.
4. وضعیت واقعی را حداکثر در ۱۰ خط گزارش کن.
5. ابتدا تست نقص یا تست acceptance را اضافه یا تکمیل کن.
6. کمترین تغییر production را اعمال کن.
7. تست focused را اجرا کن.
8. suite کامل و Pint را اجرا کن.
9. فقط با proof، وضعیت تسک و سند مالک موضوع را به‌روز کن.
10. تغییر نهایی را برای graph relevance بررسی کن؛ در صورت لزوم `graphify update`
    را اجرا، خروجی را تأیید و وضعیت آن را گزارش کن. در failure، graph را up-to-date
    اعلام نکن.
11. در پایان `git status`، branch و remote را بررسی کن.
12. فقط فایل مرتبط را stage کن. secret، `.env`، `vendor`، cache و خروجی آزمون را stage نکن.

اگر تست یا رفتار کد با معیار تسک ناسازگار بود، کد را حدس نزن. تست و قرارداد موجود را بررسی کن و blocker را گزارش بده.

## فرمان‌های بررسی

از پوشهٔ `backend/` و با ini پروژه اجرا کن:

```powershell
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan config:clear
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' bash scripts/setup-test-db.sh
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --configuration phpunit.pgsql.xml --filter=CatalogAtomicity
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --configuration phpunit.pgsql.xml
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' vendor\bin\pint --test
```

مسیر رسمی تست backend روی PostgreSQL 16 و پایگاه‌دادهٔ `beta_bos_test` است
(`phpunit.pgsql.xml`). SQLite پشتیبانی نمی‌شود. دستور رسمی:

```text
php artisan test --configuration phpunit.pgsql.xml
```

## Current execution task

این بخش تاریخی است و توسط **مرجع نهایی وضعیت و کار جاری** جایگزین شده است.

Phase 8 commerce پذیرفته شده است. Phase 9 پایلوت فعال است.
T-516 تا T-521 و T-524 DONE با proof هستند. T-522 PROPOSED و منتظر تأیید scope مالک محصول است.

قابلیت جدید ابتدا در `docs/v1/10-future-and-decisions.md` ثبت شود و سپس
به فهرست نهایی تسک‌ها اضافه شود.

قبل از تحلیل شکست، config cache را clear کن. عدد test و assertion را بدون خروجی واقعی گزارش نکن.

## قالب گزارش شروع

```text
تسک: T-XXX
هدف:
فایل‌های مرتبط:
وضعیت فعلی:
معیارهای پذیرش:
ریسک tenant/auth:
آزمون focused:
```

## قالب گزارش پایان

```text
تسک: T-XXX
وضعیت: DONE | BLOCKED
تغییرات:
آزمون focused:
suite کامل:
Pint:
Graphify:
معیارهای پذیرفته‌شده:
فایل‌های مستندات به‌روز‌شده:
blocker یا کار بعدی:
```

## مرجع نهایی وضعیت و کار جاری — ۲۰۲۶-۰۸-۲۴

این بخش بر فهرست‌های تاریخی بالا اولویت دارد.

وضعیت فعلی: Phase 8 پذیرفته شده است. Phase 9 فعال است.
T-521 security review و هم‌ترازی PostgreSQL DONE هستند. مسیر SQLite بازنشسته است؛
PostgreSQL تنها پایگاه‌دادهٔ تست پذیرفته‌شده است. topology توسعه با shared edge،
store gateway مستقل و API/PostgreSQL/Redis مرکزی هم‌تراز شده است. T-522 تا تأیید
scope پایلوت توسط مالک محصول شروع نمی‌شود. قابلیت جدید خارج از مسیر پایلوت ابتدا در
`docs/v1/10-future-and-decisions.md` ثبت شود.

| وظیفه | وضعیت | شرح کوتاه |
|---|---|---|
| T-501 | DONE | پذیرش catalog و storefront عمومی read-only |
| T-502 | DONE | حذف مسیرهای commerce از storefront عمومی |
| T-503 | DONE | ثبت فروشگاه، recovery و rotation در backend و site |
| T-504 | DONE | جداسازی bootstrap و auth |
| T-505 | DONE | identity و notification |
| T-506 | DONE | commerce backend با snapshot، idempotency و isolation |
| T-507 | DONE | restore drill ایزوله اجرا شد و proof RPO/RTO ثبت شد |
| T-508 | DONE برای slice فعلی | Storage Bridge، proxy delivery، fallback و compose ایزوله آماده است؛ upload مستقیم browser کار بعدی است |
| T-509 | DONE | پذیرش عملی site و store-admin در topology دامنه‌محور core و store1 |
| T-510 | DONE | پذیرش storefront دامنه‌محور و catalog read-only روی فروشگاه |
| T-511 | DONE | upload مستقیم browser و finalize از مسیر Storage Bridge |
| T-512 | DONE | تکمیل onboarding و platform ops: recovery، identity، notification و public API docs |
| T-513 | DONE | گیت انتخاب درگاه پرداخت + remediation callback: retry واقعی، signed URL موقت اجباری، هندل امن payload نامعتبر، T-513D idempotency اتمیک، T-513E مدل Option A (history کامل attempt با callback_key قطعی)، T-513G commit خودکفای مسیر callback و T-513H migration policy امن (rollback با پیش‌شرط، بدون حذف history) (proof: ۳۷۳ تست، Pint، build چهار app و تأیید clean checkout) |
| T-514A-H | DONE | customer browser auth: حذف API key از storefront، Sanctum session + CSRF، checkout با auth:sanctum + customer؛ proof: ۳۸۶ تست سبز، build چهار app، بدون secret در bundle |
| T-514B | DONE | checkout احرازشده: حذف guest checkout، rejection 401، idempotency و stock safety حفظ شد |
| T-514C | DONE | storefront UI اتصال: register، login، cart، checkout به Sanctum session، redirect 401 به login، proof: ۳۸۶ تست، build چهار app |
| T-514D | DONE | shipping policy snapshot، storefront shipping UX، order serializer shipping_method: proof ۳۸۹ تست، build چهار app، ۰ secret در bundle |
| T-515 | DONE | pilot production readiness and release hardening: ۳۸۹ تست سبز، build چهار app، pilot release checklist ایجاد شد |
| T-516 | DONE | End-to-end pilot QA: 397 تست (2022 assertion) سبز، 8 E2E pilot (467 assertion) سبز، build چهار app، 0 secret در bundle |
| T-517 | DONE | Production environment plan: 17-production-environment-plan.md ایجاد شد، Pint سبز، plan کامل با proof |
| T-518 | DONE | Deployment pipeline: مسیر deploy مستقل برای api و چهار app و media bridge؛ proof: focused Node روی Linux ۷ تست، backend ۳۹۷ تست/۲۰۲۲ assertion، Pint، build چهار app، artifact validator، secret scan و actionlint |
| T-519 | DONE | Monitoring and incident readiness: health، alert، log امن، queue failure، payment callback و backup integrity؛ proof: ۴۱۱ تست/۲۰۷۲ assertion، focused monitoring ۱۳ تست/۴۷ assertion، Redis restore ۴ تست/۰ skipped، Pint، build چهار app، secret scan و syntax شش script |
| T-520 | DONE | UX polish و اصلاح ترجمه خطا برای site، store-admin و storefront؛ proof: focused UI ۱۶ تست، suite backend ۴۱۱ تست/۲۰۷۲ assertion، Pint، چهار build، secret scan و بررسی accessibility در build output |
| T-521 | DONE | Security review، CSP/CORS، auth، rate limit، media isolation و Playwright؛ PostgreSQL suite سبز و مسیر SQLite بازنشسته است. |
| T-522 | PROPOSED | فقط برای pilot عملیاتی؛ محیط `*.test` توسعه و regression است و sign-off پایلوت ندارد. |
| T-523 | PARKED | Production restore drill فقط پس از برنامهٔ launch، target عملیاتی، RPO/RTO و owner sign-off |
| T-524-A | DONE | PostgreSQL test DB provisioning, safety checks, env validation |
| T-524-B | DONE | Added test-only domain config to phpunit.pgsql.xml; 249→1 failures resolved. |
| T-524-C | DONE | Fixed audit log subject_id: composite string → tenant_id (bigint). Proof: 548 tests, 0 failures. |
| T-524-D | DONE | Aligned CI and docs to PostgreSQL-only: CI uses Postgres 16 + phpunit.pgsql.xml, provisions beta_bos_test, never beta_bos; phpunit.xml no longer forces SQLite; config validation test added. SQLite retired as official path. |
| T-527 | ACTIVE (remediation از ۲۰۲۶-۰۹-۲۳) | Gateway مدیریت‌شده تنها مرز قابل اعتماد storefront و store-admin با Core است؛ tenant از credential gateway تعیین می‌شود. نقص browser bootstrap: T-527-D تا رفع و acceptance دوباره ACTIVE است. |

### قرارداد T-522

T-522 تا تأیید مالک محصول فعال نمی‌شود. پس از تأیید، اجرای آن به‌ترتیب زیر است:

1. `T-522-A` — tenant و domain binding پایلوت.
2. `T-522-B` — seed catalog و media bridge.
3. `T-522-C` — مسیر customer تا order با providerهای انتخاب‌شده.
4. `T-522-D` — acceptance خودکار و گزارش pilot readiness.

هر slice باید مالک فایل، acceptance criteria، تست خودکار و proof مستقل داشته باشد.

### دستور اجرای T-509

1. اسناد `docs/v1/06-user-flows-and-notifications.md`،
   `docs/v1/08-phases-and-roadmap.md`، `docs/v1/09-quality-operations-release.md` و
   `docs/v1/13-dev-environments-and-domains.md` را بخوان.
2. ثبت‌نام را فقط از `beta-bos.test/store-register` بررسی کن.
3. ورود و عملیات مجاز store-admin را روی `panel.<tenant>.beta-bos.test` بررسی کن.
4. host routing، tenant isolation، rotation کلید افشاشده و نبود secret در bundle را
   با تست focused اثبات کن.
5. compose core و store1 را build کن و فقط proof واقعی را در اسناد ثبت کن.
6. پس از سبزشدن تست focused، suite backend و Pint را اجرا کن. T-510 را فقط پس از
   پذیرش T-509 فعال کن.

### دستور اجرای T-510

1. `docs/v1/13-dev-environments-and-domains.md` را بخوان.
2. ثبت‌نام فروشگاه را از `beta-bos.test/store-register` بررسی کن.
3. storefront را روی `store1.test` باز کن.
4. درخواست‌های API از همان gateway به `api.beta-bos.test` برسند.
5. محصولات active نمایش داده شوند.
6. محصولات draft و archived نمایش داده نشوند.
7. tenant isolation و host routing تست شوند.
8. تست focused `StorefrontDomainAcceptanceTest` را اضافه و اجرا کن.
9. build هر چهار app، suite کامل backend و Pint را اجرا کن.
10. فقط پس از proof واقعی، T-510 را DONE و T-511 را NEXT نگه دار.

### دستور اجرای T-512

1. اسناد `docs/v1/06-user-flows-and-notifications.md`، `docs/v1/08-phases-and-roadmap.md`،
   `docs/v1/09-quality-operations-release.md` و `docs/v1/04-architecture-and-contracts.md`
   را بخوان.
2. recovery فروشگاه را روی دامنهٔ واقعی توسعه و با tenant isolation بررسی کن.
3. identity scope، rotation کلید و notification delivery را با test focused اثبات کن.
4. public API docs یا OpenAPI را از مسیر رسمی API با auth boundary درست ارائه کن.
5. secret، token و PII را در docs عمومی، log، response یا bundle قرار نده.
6. برای recovery، identity، notification و docs تست happy path، RBAC، isolation و
   failure/retry اضافه کن.
7. suite کامل backend، Pint و build هر چهار app را اجرا کن.
8. فقط پس از proof واقعی، T-512 را DONE و T-513 را بر اساس roadmap تعریف کن.

تا پایان T-512، قابلیت جدید customer commerce یا تغییر payment policy اضافه نکن.

T-507 فقط با proof ثبت‌شده در `docs/v1/11-restore-drill-runbook.md` DONE شده است.
برای production، همین runbook باید با target عملیاتی و owner تأییدشده دوباره اجرا شود.

### دستور اجرای T-513

1. اسناد `docs/v1/08-phases-and-roadmap.md` و `docs/v1/09-quality-operations-release.md` را بخوان.
2. گیت انتخاب درگاه پرداخت، sandbox و سیاست ارسال را بررسی کن.
3. فقط پس از عبور این گیت، فاز ۸ commerce را فعال کن.
4. تا عبور گیت، قابلیت جدید customer commerce یا تغییر payment policy اضافه نکن.
5. proof واقعی را در اسناد ثبت کن.

### دستور اجرای T-514

1. اسناد `docs/v1/14-payment-gate-gate.md`، `docs/v1/08-phases-and-roadmap.md` و
   `docs/v1/09-quality-operations-release.md` را بخوان.
2. فقط پس از عبور گیت T-513، فاز ۸ commerce را فعال کن.
3. customer، cart، checkout، order، payment و shipping را در backend پیاده‌سازی کن.
4. قرارداد callback امضاشده، idempotency، amount/currency validation و order snapshot را حفظ کن.
5. failure، retry، rollback و tenant isolation را تست کن.
6. suite کامل backend، Pint و build هر چهار app را اجرا کن.
7. proof واقعی را در اسناد ثبت کن.

**وضعیت: DONE** — فاز ۸ commerce پذیرفته شد (T-514A-H، T-514B، T-514C، T-514D).

### دستور اجرای T-515

1. اسناد `docs/v1/09-quality-operations-release.md`، `docs/v1/11-restore-drill-runbook.md` و
   `docs/v1/13-dev-environments-and-domains.md` را بخوان.
2. health check، request ID، error contract و security headers را بررسی کن.
3. tenant isolation و auth boundaries را با تست focused اثبات کن.
4. bundle storefront را برای secret و API key اسکن کن.
5. backup/restore scripts و runbook را بررسی کن.
6. pilot release checklist را در `docs/v1` اضافه یا به‌روز کن.
7. suite کامل backend، Pint و build هر چهار app را اجرا کن.
8. proof واقعی را در اسناد ثبت کن.

**وضعیت: DONE** — checklist پایلوت ایجاد شد. blockerهای production در
`docs/v1/15-pilot-release-checklist.md` باقی می‌مانند.

### دستور اجرای T-516

1. اسناد `docs/v1/16-pilot-qa-plan.md`، `docs/v1/15-pilot-release-checklist.md` و
   `docs/v1/13-dev-environments-and-domains.md` را بخوان.
2. مسیر کامل پایلوت را در محیط توسعه دامنه‌محور اجرا یا با تست acceptance اثبات کن.
3. مسیر باید از ثبت فروشگاه شروع شود و تا سفارش customer ادامه یابد.
4. شامل این گام‌ها باشد: ثبت فروشگاه، ورود مالک، ساخت محصول، media upload، نمایش storefront،
   ثبت customer، cart، checkout، پرداخت sandbox و مشاهده سفارش.
5. هر نقص را با severity، مسیر بازتولید و فایل مرتبط ثبت کن.
6. defect کوچک را در همین تسک اصلاح کن. defect بزرگ را در `docs/v1/10-future-and-decisions.md`
   یا task بعدی ثبت کن.
7. هیچ قابلیت جدید commerce اضافه نکن.
8. suite و build لازم را فقط با خروجی واقعی گزارش کن.

### دستور اجرای T-517

1. اسناد `docs/v1/13-dev-environments-and-domains.md`، `docs/v1/09-quality-operations-release.md` و
   `docs/v1/04-architecture-and-contracts.md` را بخوان.
2. `vendor/laravel/pint` را بررسی و اگر ناقص بود با Composer restore کن.
3. `docs/v1/17-production-environment-plan.md` را ایجاد کن.
4. دامنه‌ها، تپولوژی، متغیرهای محیطی، شبکه، storage، TLS، صف، نظارت، backup و rollback را
   مشخص کن.
5. blockers باز production را فهرست کن.
6. Pint را اجرا و سبز کن.
7. مستندات را فارسی و ASD-STE100 بنویس.
8. proof واقعی را در اسناد ثبت کن.

**وضعیت: DONE** — `docs/v1/17-production-environment-plan.md` ایجاد شد. Pint سبز.

## پرامپت اجرایی عامل

```text
تو عامل توسعه Beta BOS هستی.

بدون پرسیدن اینکه چه کاری انجام بدهی، اولین وظیفهٔ ACTIVE را از AGENTS.md انتخاب کن.
وضعیت فعلی: Phase 8 commerce پذیرفته شده است. Phase 9 پایلوت فعال است.
تسک فعلی فعال وجود ندارد؛ T-521 DONE است و T-522 تا تأیید scope مالک محصول
PROPOSED است. مسیر SQLite بازنشسته‌شده است و PostgreSQL تنها پایگاه‌دادهٔ تست
پذیرفته‌شده است. topology توسعه shared edge + store gateway مستقل دارد.
T-516 E2E pilot QA DONE با proof.
T-517 production plan DONE با proof.
T-507 restore drill و T-515 pilot readiness DONE هستند.
اگر کار خارج از T-519 لازم است، ابتدا در `docs/v1/10-future-and-decisions.md` ثبت کن.

ابتدا docs/v1/README.md، docs/v1/08-phases-and-roadmap.md، AGENTS.md و فایل مالک موضوع را بخوان.
سپس کد و تست مرتبط را پیدا کن و گزارش شروع را بنویس.

قبل از تغییر:
1. معیار پذیرش تسک جاری را استخراج کن.
2. مسیرهای مرتبط و تست‌های موجود را بررسی کن.
3. blocker واقعی را از حدس جدا کن.

در زمان تغییر:
1. اول تست نقص یا acceptance test را اضافه یا تکمیل کن.
2. tenant_id را از client قبول نکن.
3. secret، token، PII و storage path خام را افشا نکن.
4. متن UI را از translation key بده.
5. UI را API-driven نگه دار.
6. کمترین تغییر production را انجام بده.

پس از تغییر:
1. config را clear کن.
2. تست focused، suite کامل و Pint را اجرا کن.
3. معیارهای پذیرش را با proof بررسی کن.
4. فقط پس از سبزشدن، وضعیت تسک و سند مالک موضوع را به‌روز کن.
5. گزارش پایان را با قالب AGENTS.md بنویس.

اگر blocker سه بار تکرار شد و بدون تغییر بیرونی قابل رفع نبود، وضعیت را BLOCKED کن و دلیل دقیق بده.

مستندات جدید را با ASD-STE100 بنویس: کوتاه، مستقیم، معلوم، بدون تکرار و با یک کاربرد مشخص برای هر فایل.
```

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

The detailed, tool-independent policy is in `README.dev.md`, under `Graphify
knowledge-graph workflow`. Codex agents must also read the installed skill at
`.codex/skills/graphify/SKILL.md`. When the user types `/graphify`, use that
skill before doing anything else.

Rules:
- Before broad exploration of unfamiliar code, or architecture, dependency, caller, consumer, or impact analysis, query the existing graph first. Use it to narrow the source files to inspect; then verify the required implementation details directly.
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Graph relationships are navigation evidence, not runtime proof. Verify every security-sensitive, runtime-dependent, configuration-dependent, or behavior-dependent conclusion against source code and relevant tests. Never claim Graphify was queried when it was not.
- Never expose secrets or `.env` contents in reports, graph outputs, prompts, or commits.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After graph-relevant code, symbol, relationship, or graph-indexed documentation changes, run `graphify update`, wait for it, and confirm the expected outputs were refreshed. If it fails, report the failure and do not call the graph current. Documentation-only changes need an update only when Graphify covers that documentation.
- Review the final Git diff. Do not commit generated graph artifacts unless an explicit repository policy requires them. If that policy exists, a whole-file graph diff can be expected and should be reviewed intentionally.
