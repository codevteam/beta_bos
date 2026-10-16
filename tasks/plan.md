# Beta BOS — برنامهٔ اجرایی پایلوت

## وضعیت فعلی

- Phase 8 commerce پذیرفته شده است.
- Phase 9 pilot فعال است.
- T-521 security review DONE است.
- T-524-A تا T-524-D DONE هستند.
- PostgreSQL 16 روی `beta_bos_test` تنها مسیر رسمی تست backend است.
- SQLite مسیر رسمی تست نیست و نباید دوباره فعال شود.
- topology توسعه شامل shared edge، store gateway مستقل و API/PostgreSQL/Redis مرکزی است.
- T-522 فقط برای پایلوت عملیاتی PROPOSED است. محیط `*.test` فقط توسعه و regression است.
- سرور واقعی، دامنهٔ production، برند، درگاه، SMS، email و push هنوز انتخاب یا provision نشده‌اند. این موارد تا تصمیم launch پارک هستند.

## تقسیم مسئولیت

### Developer agent

کد backend و frontend، migration، تست، acceptance automation و مستندات محصول را
فقط برای task مصوب تغییر می‌دهد.

### DevOps agent

Docker، Compose، Caddy، shared edge، store gateway، شبکه، volume، CI/CD، queue،
scheduler و runtime را تغییر می‌دهد. volumeهای PostgreSQL، Redis و media بدون
تأیید مالک حذف نمی‌شوند.

## Preflight اجباری runtime

- Developer پیش از تست، فقط daemon Docker، compose project، API health و PostgreSQL
  test را بررسی می‌کند.
- runtime خاموش یا ناقص → Developer فوراً به DevOps گزارش می‌دهد و test را BLOCKED
  می‌داند.
- DevOps محیط را start و health را تأیید می‌کند. فقط پس از آن Developer تست را
  دوباره اجرا می‌کند.
- `docker compose down -v` و `docker volume prune` ممنوع هستند.

## قرارداد توسعه

Core:

- `beta-bos.test` — سایت و ثبت فروشگاه
- `api.beta-bos.test` — API مرکزی
- `admin.beta-bos.test` — پنل مدیریت پلتفرم
- PostgreSQL و Redis

Store 1:

- `store1.test` — storefront
- `panel.store1.test` — store-admin
- `media.store1.test` — media bridge

Gateway باید Host فروشگاه را حفظ کند. backend tenant را فقط از host ثبت‌شده
resolve می‌کند و `tenant_id` را از client قبول نمی‌کند.

## گیت scope پایلوت

مالک محصول باید پیش از شروع T-522 این موارد را تأیید کند:

- tenant آزمایشی و دادهٔ seed؛
- دامنه‌های توسعه و topology مورد استفاده؛
- سناریوی customer تا order؛
- provider یا fake provider برای email، SMS، push و payment؛
- معیار موفقیت pilot و مسئول sign-off.

## T-527 — Gateway trust boundary

**وضعیت:** ACTIVE (remediation از ۲۰۲۶-۰۹-۲۳؛ نقص browser bootstrap و credential exposure)

**هدف:** Core فقط gateway مدیریت‌شده و احرازشدهٔ tenant را trust کند. همهٔ ترافیک storefront و store-admin از gateway عبور کند.

### T-527-A — قرارداد و credential lifecycle

**وضعیت:** DONE

**مالک:** Developer؛ قرارداد runtime با DevOps.

**Acceptance:** credential gateway فقط server-side باشد؛ Core tenant را از credential تعیین کند؛ Host فقط binding ثانویه باشد؛ browser نتواند با header یا `tenant_id` tenant را انتخاب کند.

**Proof:**
- `AuthenticateGateway` middleware اصلاح شد: canonical query string به امضا اضافه شد، tenant context قبل از host binding تنظیم می‌شود و nonce فقط پس از عبور timestamp، credential، signature، scope و host binding atomically reserve می‌شود.
- `GatewayCredentialContractTest` با ۱۸ تست و ۲۸ assertion سبز است.
- ۶ تست جدید اضافه شد: `query_string_change_after_signing_is_rejected`، `canonical_query_order_does_not_affect_signature`، `invalid_signature_does_not_reserve_nonce`، `concurrent_nonce_reservation_accepts_only_one_request`، `invalid_host_does_not_reserve_a_valid_nonce` و `missing_runtime_secret_returns_401_not_500`.
- `FreshProcessCorsTest` timeout در Windows به دلیل محدودیت spawn فرآیند تازه در suite کامل بود؛ timeout از ۲۰ به ۶۰ ثانیه افزایش یافت و تست‌ها در انزوا و suite کامل سبز هستند.
- Pint سبز است.
- Suite کامل PostgreSQL: ۵۷۲ passed / ۲۴۶۱ assertions، ۰ failed.
- Secret scan: credential واقعی در repository، test artifact، response، log یا bundle نیست.

### T-527-B — شبکه و gateway runtime

**مالک:** DevOps.

**Acceptance:** Core browser-facing نباشد؛ gateway فقط route allowlistشده را forward کند؛ runtime secret در bundle، log و repository نباشد؛ direct Core access رد شود.

**وضعیت runtime در ۲۰۲۶-۰۹-۰۷:** topology با projectهای جداگانهٔ `beta-bos-core` و `beta-bos-store1` اجرا شد. API، PostgreSQL و Redis فقط عضو `beta_bos_api_internal` هستند. shared edge و gateway signer تنها bridgeهای این شبکه‌اند. `api.beta-bos.test/api/v1/gateway-test` پاسخ `404` داد. `store1.test/api/v1/gateway-test` پس از refresh DNS gateway به Core رسید و `401` گرفت. این پاسخ نشان می‌دهد allowlist و signer مسیر را عبور می‌دهند، اما credential runtime API و signer هم‌راستا نیستند. مسیر خارج از allowlist `store1.test/api/v2/health` پاسخ `404` داد.

**blocker:** image فعلی API extensionهای `gd`، `intl` و `zip` را با runtime libraryهای ناسازگار دارد و PHP warning تولید می‌کند. Dockerfile runtime library لازم را تعریف می‌کند، اما build بدون cache در مرحلهٔ دریافت dependency خارجی متوقف شد و image جدید تولید نکرد. تا build قابل تکرار و credential runtime مشترک provision نشود، proof موفق `200` برای gateway و regression T-527-A/C کامل نیست. هیچ volume، database، Redis، media یا `.php/php.ini` تغییر نکرد.

**پیگیری ۲۰۲۶-۰۹-۱۴:** `scripts/start-store1-gateway-runtime.ps1` اضافه شد. این launcher یک public id و secret را فقط در حافظهٔ PowerShell نگه می‌دارد، همان map را به API می‌دهد، credential را بدون argv به provisioning process می‌رساند و signer را با همان secret recreate می‌کند. secret چاپ یا روی disk نوشته نمی‌شود. اجرای end-to-end در این host هنوز blocker است: Docker Desktop هنگام recreate، API و Core gateway را در حالت `Created` یا `Exited` می‌گذارد. پس از پایدارشدن daemon، launcher را با `STORE1_MEDIA_BRIDGE_SECRET` runtime اجرا کنید.

**وضعیت runtime در ۲۰۲۶-۰۹-۱۸ — T-527-B DONE:** دو ریشهٔ واقعی 401 پیدا و رفع شد. (۱) `php artisan serve` وقتی فایل `.env` وجود دارد، به‌جز `APP_ENV` و `PATH` همهٔ متغیرهای env را از worker وب حذف می‌کند (`ServeCommand::$passthroughVariables`)؛ `GATEWAY_SECRETS` compose-injected بنابراین به middleware هرگز نمی‌رسید و worker واقعاً فقط ۲ متغیر env داشت — اثبات با `/proc/<pid>/environ` و probe زنده. رفع: `command: php artisan serve --host=0.0.0.0 --port=8000 --no-reload` در `docker-compose.core.yml`؛ worker حالا ۵۳ متغیر دارد و `worker_value_equals_exec_env=true`. (۲) Windows PowerShell 5.1 روی console با CP 65001 به stdin هر فرآیند native یک UTF-8 BOM اضافه می‌کند (string pipe، `$OutputEncoding`، `System.Diagnostics.Process` با StreamWriter بدون BOM و write بایت خام همگی BOMدار بودند؛ pipe داخل Git Bash بایت‌دقیق است)؛ در نتیجه `export $(cat)` اولین نام متغیر را رد می‌کرد و provisioning بی‌سروصدا skip می‌شد. رفع: payload از طریق Git Bash فقط از متغیرهای env فرآیند ساخته می‌شود (`T527_PROVISION_*`، بدون argv و بدون disk) و provisioning با guard خطای صریح failed-loud می‌شود.

**Proof ۲۰۲۶-۰۹-۱۸:** `api.beta-bos.test/api/v1/gateway-test` → 404؛ `store1.test/api/v2/health` → 404؛ `store1.test/api/v1/gateway-test` → 200؛ `panel.store1.test/api/v1/gateway-test` → 200؛ `store1.test/api/v1/public/products` → 200؛ `store1.test/sanctum/csrf-cookie` → 204؛ signer `/healthz` از devnet → 200؛ API internal health با database=ok و cache=ok → 200؛ `beta_bos_test` accepting. مرز credential: digest secret API runtime = signer = true؛ DB `secret_hash` boolean verify = true؛ secret در `.env`، config cache، log، argv یا disk نیست؛ متغیر provisioning پس از provision از env حذف می‌شود. topology: storefront/store-admin/media-bridge فقط devnet؛ فقط gateway signer به `beta_bos_api_internal` پل است؛ storefront DNS `api` را resolve نمی‌کند. هیچ volume، database، Redis یا media تغییر نکرد. blocker قبلی Docker Desktop در recreate بازتولید نشد. اجرای تکراری: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/start-store1-gateway-runtime.ps1` با env بخش Store gateway credential در `README.dev.md`.

**بازیابی پس از Docker reset — ۲۰۲۶-۰۹-۱۸:** blocker جدید کشف و رفع شد: `backend/.env` شامل `DB_CONNECTION=sqlite` بود و compose فقط `DB_HOST` را override می‌کرد نه `DB_CONNECTION` یا `DB_DATABASE` ؛ در نتیجه API container به SQLite ephemeral داخلی وصل بود و provisioning در PostgreSQL ذخیره نمی‌شد. رفع: `DB_CONNECTION: pgsql`، `DB_DATABASE: beta_bos_test`، `DB_USERNAME: beta_bos`، `DB_PASSWORD: change-me-local-only` به سرویس‌های api، queue و scheduler در `docker-compose.core.yml` اضافه شد. همچنین launcher script با `RNGCryptoServiceProvider` + hex join سازگار با PowerShell 5.1 اصلاح شد (`[Convert]::ToHexString` و `RandomNumberGenerator.Fill` متعلق به .NET 5+ بودند). media volume خالی بود؛ `STORE1_MEDIA_BRIDGE_SECRET` جدید تصادفی با تأیید owner تولید شد. اجرای تکراری: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/start-store1-gateway-runtime.ps1` بدون نیاز به پارامتر خارجی.

**Proof بازیابی ۲۰۰۶-۰۹-۱۸:** `api.beta-bos.test/api/v1/gateway-test` → 404؛ `store1.test/api/v2/health` → 404؛ `store1.test/api/v1/gateway-test` → 200 (`gateway_authenticated:true`)؛ `panel.store1.test/api/v1/gateway-test` → 200؛ `store1.test/api/v1/public/products` → 200؛ `store1.test/sanctum/csrf-cookie` → 204؛ signer `/healthz` → 200 (`{"code":"ok"}`)؛ API health → 200 (`database:ok, cache:ok`)؛ PostgreSQL `beta_bos_test` → accepting connections. DB: tenant `store1` (id=468)، gateway `gw_1c41db516683498e9b181c6b513c9ad2` (active)، domains `store1.test` + `panel.store1.test` (verified). topology: storefront/store-admin/media-bridge فقط devnet؛ gateway-signer devnet+api_internal؛ API/postgres/redis/queue/scheduler فقط api_internal. credential boundary: GATEWAY_SECRETS NOT in .env, NOT in config cache, NOT in log, runtime-only (54 env vars)، secret_prefix در DB ذخیره شد، `--no-reload` فعال. blocker: `docker-compose.core.yml` تغییر کرد (DB overrides). launcher: PowerShell 5.1 fix اعمال شد.

### T-527-C — مهاجرت route و regression

**مالک:** Developer؛ وابسته به T-527-A و T-527-B.

**Acceptance:** catalog عمومی، customer و store-admin از gateway authenticated عبور کنند؛ session، CSRF، RBAC، isolation و error contract حفظ شوند؛ direct browser request به Core رد شود.

**Status:** DONE (۲۰۲۶-۰۹-۲۳) — migration complete. Suite PostgreSQL: 580 passed, 2489 assertions, 0 failed.

**Proof so far:**
- Routeهای migrate شده: `/public/*`، `/checkout`، `/cart/*`، `/orders/*`، `/store/*`، `/store/auth/*`، `/store/auth/recover`، `/storefront/auth/*`، `/store/info`، `/me`، `/media/*`، `/media/*/download`.
- Routeهای بدون gateway auth: `/health`، `/docs/openapi`، `/store/register`، `/platform/*`، `/payments/callback`، `/forgot-password`، `/reset-password`، `/auth/otp/*`.
- `GatewayRouteAcceptanceTest` با ۸ تست و ۱۴ assertion اضافه شد و سبز است.
- `ActsAsTenantMember` trait به‌روز شد: auto-provision gateway، auto-sign requests با body hash و unique nonce، auto-bind `GatewaySecretRepository`.
- `GatewayTestHelper` trait جدید: standardized `gatewayRequest()` و `browserRequest()` با پشتیبانی از multipart/file upload.
- `CartApiTest` با ۸ تست و ۲۵ assertion سبز است.
- `GatewayCredentialContractTest` با ۱۸ تست و ۲۸ assertion سبز است.
- `ValidationDualTest` با ۲۶ تست و ۷۷ assertion سبز است.
- `StoreLoginFlowTest` با ۱۱ تست و ۴۰ assertion سبز است.
- `StoreRecoveryAndRotationTest` با ۸ تست و ۲۹ assertion سبز است.
- Pint سبز است.

**Remaining work (188 failures):**
- Tests using `tenantRequest()` with hosts not registered in `$tenantHosts` (LogicException from `resolveTenantFromHost`)
- Tests making direct requests without gateway headers to routes now requiring gateway auth (401 instead of 200)
- Tests creating tenants/domains manually without calling `setUpTenantMember()` or `setUpGatewayForTenant()`
- `AppSeparationAcceptanceTest`, `SecurityAcceptanceTest`, `ProductMediaApiTest`, `StorefrontDomainAcceptanceTest`, `SessionGatingTest`, `SetupGatingTest`, `StoreInfoEndpointTest`, `StoreMembersTest`, `StoreSettingsTest`, `TenantStorageEndpointApiTest`, `BootstrapApiKeyTest`, `BootstrapOrderTest`, `CatalogAcceptanceTest`, `CatalogApiTest` — need migration to use `gatewayRequest()`/`browserRequest()`
- Some middleware interaction issues (e.g., `bootstrap.api.key` validation after gateway auth)

**Next steps:** Systematically migrate remaining test files to use the new gateway auth helpers. Each test file needs:
1. Call `setUpGatewayForTenant()` for any tenant used in requests
2. Replace direct `$this->getJson()`/`$this->postJson()` calls with `gatewayRequest()` for authenticated routes
3. Use `browserRequest()` for tests verifying direct browser rejection
4. Ensure hosts are registered in `$tenantHosts` via `setUpTenantMember()` or manual registration

### T-527-D — acceptance مشترک

**مالک:** Developer و DevOps.

**وضعیت:** ACTIVE (remediation از ۲۰۲۶-۰۹-۲۳؛ proof قبلی باطل شد)

**Acceptance:** browser trace فقط gateway calls را نشان دهد؛ credential در bundle نیست؛ tenant/header forgery رد می‌شود؛ تست‌های PostgreSQL، browser، build و secret scan سبز هستند.

**نقص امنیتی تأییدشده با proof مالک:** browser به `http://127.0.0.1:8000/api/v1/...` درخواست می‌زد و CORS-block می‌شد. `store1.test/api/v1/public/products` در browser 401 گرفت. Store Admin یک `X-Store-Api-Key` واقعی از browser ارسال کرد. credential و session در HAR افشا شدند.

**ریشه runtime (یافته DevOps ۲۰۲۶-۰۹-۲۳):** کانتینرهای storefront و store-admin هیچ `VITE_*` در process env نداشتند. فایل‌های gitignoreشده `apps/storefront/.env` و `apps/store-admin/.env` (داخل ایمیج) شامل `VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1` و `VITE_AUTH_BASE_URL=http://127.0.0.1:8000` بودند. Vite dev همین مقادیر را به browser داد. کانتینر stale دیگری روی شبکه نیست. Caddy زنده فقط same-origin سرو می‌کند: fallback به storefront/store-admin و `/api/*` و `/sanctum/*` به signer.

**اقدام DevOps ۲۰۲۶-۰۹-۲۳ (بدون چاپ secret):**
- دیتابیس `beta_bos_test` ریست شده بود: جدول gateways خالی و tenant و domain Store1 غایب بودند. credential تازه با launcher رسمی provision شد. triple boolean سبز است: public_id یکسان true، digest برابر true، verify هش true. credential قبلی gateway همه‌جا جایگزین شد.
- `docker-compose.store1.yml` (مالک DevOps) برای storefront و store-admin پین شد: `VITE_API_BASE_URL=/api/v1` و `VITE_AUTH_BASE_URL` خالی. process env بر `.env` محلی در Vite dev اولویت دارد.
- فقط همین دو کانتینر با `--force-recreate --no-deps` و بدون build بازسازی شدند. volume، database، Redis و media دست نخوردند. هر ۴ volume سر جایشان هستند.
- proof ماژول transformشده زنده: `VITE_API_BASE_URL=/api/v1` و `VITE_AUTH_BASE_URL` خالی در هر دو app. توالی home→products→csrf از دامنه فروشگاه 200، 200 و 204 گرفت. HTTP سه‌دوره‌ای gateway پایدار 200 است. direct Core 404 است.

**اقدام باقی‌مانده (Developer و مالک):** revoke/rotate کلید API فروشگاه افشاشده و invalidate sessionهای مرتبط در backend. پاک‌کردن browser data برای `store1.test` و `panel.store1.test`. حذف یا اصلاح `.env` محلی و تست regression (بدون تضعیف middleware).

**Proof ۲۰۲۶-۰۹-۲۳ (پذیرش قبلی — باطل‌شده توسط نقص بالا):**
- علت 401 ناپایدار: signer قدیمی پروژه `beta_bos` روی `beta_bos_api_internal` مانده بود و با credential قدیمی امضا می‌زد. حذف امن فقط با `stop/rm` کانتینرهای قدیمی انجام شد. volume، database، Redis، media و `.php/php.ini` دست نخوردند.
- credential تازه با launcher رسمی provision شد: public_id در API، signer و DB برابر است. digest secret در API و signer برابر است. verify هش DB برابر true است. secret چاپ یا ذخیره نشد.
- HTTP پایدار در سه دور پیاپی: gateway-test از store1 و panel → 200؛ public/products → 200؛ direct Core → 404؛ خارج allowlist → 404؛ signer healthz → 200؛ API health با database:ok و cache:ok → 200.
- browser trace: هر چهار app به‌صورت پیش‌فرض `/api/v1` نسبی مصرف می‌کنند. هیچ `api.beta-bos.test` در source و HTML زنده نیست. توالی home، products و csrf-cookie از دامنه فروشگاه 200، 200 و 204 گرفت. موتور browser روی host نصب نیست؛ Playwright اجرا نشد.
- build هر چهار app سبز است: platform-admin، site، store-admin و storefront.
- secret scan: صفر hit در bundleها، responseها، `.env`، compose و config cache.
- تست: GatewayCredentialContractTest با ۱۸ تست و ۲۸ assertion سبز است. GatewayRouteAcceptanceTest با ۸ تست و ۱۴ assertion سبز است. PilotE2EAcceptanceTest با ۸ تست و ۵۰۰ assertion سبز است. suite کامل PostgreSQL با ۵۸۰ تست و ۲۴۸۹ assertion سبز است. Pint سبز است.
- نکته runner: PHP محلی 8.4.11 با ini پروژه اجرا شد. مسیر 8.4.24 سند روی این host نیست.

## T-522 — sliceهای پیشنهادی پس از تأیید مالک

### T-522-A — tenant و domain binding

**مالک:** Developer؛ هماهنگ با DevOps برای routing.

**Acceptance:** tenant آزمایشی، hostهای `store1.test` و `panel.store1.test` و
`media.store1.test` درست resolve شوند؛ host ناشناخته 404 بدهد؛ تست isolation سبز باشد.

### T-522-B — seed catalog و media

**مالک:** Developer؛ media boundary با DevOps.

**Acceptance:** category، محصول active، media مجاز و لوگو با seed کنترل‌شده ساخته
شوند؛ media tenant دیگر قابل مشاهده نباشد؛ storage path خام افشا نشود.

### T-522-C — customer تا order

**مالک:** Developer.

**Acceptance:** register، login، cart، checkout و order با provider sandbox یا
fake provider مصوب اجرا شوند؛ قیمت snapshot، idempotency، stock safety و tenant
isolation حفظ شوند.

### T-522-D — pilot acceptance و closeout

**مالک:** Developer برای automation؛ Owner برای تست دستی.

**Acceptance:** browser/E2E قابل تکرار سبز باشد؛ گزارش defect ثبت شود؛ checklist
دستی برای responsive، email، SMS، push، payment و device آماده شود؛ owner sign-off
ثبت شود.

## وابستگی‌های خارجی

- T-523 فقط با target عملیاتی، backup storage، owner و زمان‌بندی اجرا می‌شود.
- logging عملیاتی به central sink، alert channel، retention و escalation نیاز دارد.
- accounting کامل پس از تثبیت commerce و تصمیم‌های مالی طراحی می‌شود.

## Definition of Done هر slice

- acceptance criteria روشن و تست regression/acceptance اضافه شده باشد؛
- تست رسمی PostgreSQL سبز باشد؛
- Pint، build مرتبط و secret scan سبز باشند؛
- مستندات همان slice به‌روز باشند؛
- `.php/php.ini` و فایل‌های unrelated stage نشوند؛
- commit و push با proof انجام شود.
