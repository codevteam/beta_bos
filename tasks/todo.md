# Beta BOS — فهرست کارها

## وضعیت

- T-501 تا T-521 آرشیو و DONE هستند، مگر موارد operational که در checklist
  مالک باقی مانده‌اند.
- T-524-A تا T-524-D DONE هستند.
- T-522 فقط برای پذیرش پایلوت عملیاتی PROPOSED است. محیط `*.test` پایلوت نیست.
- T-523 عملیاتی PARKED است و تا برنامهٔ launch و target واقعی شروع نمی‌شود.
- T-527 ACTIVE است (remediation از ۲۰۲۶-۰۹-۲۳): نقص browser bootstrap و credential exposure؛ T-527-D به ACTIVE برگشت.

## T-527 — Gateway trust boundary

- [x] Core فقط درخواست امضاشدهٔ gateway مدیریت‌شده را بپذیرد.
- [x] credential gateway فقط در runtime secret باشد.
- [x] Core tenant را از credential تعیین و Host را binding ثانویه بررسی کند.
- [x] direct browser access به Core رد شود.
- [x] canonical request query string را امضا کند و تغییر query پس از امضا → 401.
- [x] nonce فقط پس از عبور timestamp، credential، signature، scope و host binding atomically reserve شود.
- [x] invalid signature nonce را reserve نکند.
- [x] suite PostgreSQL سبز باشد (۵۷۲ passed / ۲۴۶۱ assertions) — پیش از migration route.
- [x] catalog، customer و store-admin فقط از gateway عبور کنند. (T-527-C — DONE ۲۰۲۶-۰۹-۲۳: suite کامل PostgreSQL با ۵۸۰ تست و ۲۴۸۹ assertion سبز است.)
  - Routeهای migrate: `/public/*`، `/checkout`، `/cart/*`، `/orders/*`، `/store/*`، `/store/auth/*`، `/store/auth/recover`، `/storefront/auth/*`، `/store/info`، `/me`، `/media/*`، `/media/*/download`.
  - Routeهای بدون gateway auth: `/store/register`، `/health`، `/docs/openapi`، `/platform/*`، `/payments/callback`.
  - `GatewayRouteAcceptanceTest` با ۸ تست سبز.
  - `ActsAsTenantMember` trait به‌روز شد: auto-provision gateway، auto-sign requests، auto-bind `GatewaySecretRepository`.
  - `CartApiTest` با ۸ تست و ۲۵ assertion سبز.
  - `ValidationDualTest` با ۲۶ تست و ۷۷ assertion سبز.
  - `StoreLoginFlowTest` با ۱۱ تست و ۴۰ assertion سبز.
  - `StoreRecoveryAndRotationTest` با ۸ تست و ۲۹ assertion سبز.
  - **188 test failures pending migration** (tests sending requests without gateway headers or with unregistered hosts).
  - DevOps T-527-B DONE با proof (۲۰۲۶-۰۹-۱۸): `store1.test/api/v1/gateway-test` → 200 از مسیر واقعی Store1 → signer → Core. دو ریشهٔ 401 رفع شد: (۱) حذف env compose-injected توسط `artisan serve` در presence فایل `.env` — رفع با `--no-reload` در `docker-compose.core.yml`؛ (۲) BOM در stdin provisioning از PowerShell — رفع با payload از Git Bash env-only در launcher + guard خطا. credential runtime API، DB hash و signer با digest برابرند؛ secret در disk/log/argv نیست؛ volumeها دست‌نخورده. جزئیات در `tasks/plan.md` §T-527-B.
- [ ] browser trace، tenant-forgery test، secret scan و acceptance سبز شوند. (T-527-D — ACTIVE از ۲۰۲۶-۰۹-۲۳: proof قبلی با یافتهٔ browser bootstrap باطل شد. DevOps runtime را پین same-origin کرد و credential تازه provision شد؛ revoke کلید فروشگاه، invalidate session و regression با Developer است. جزئیات در `tasks/plan.md` §T-527-D.)

## T-522 — Pilot scope gate

- [ ] مالک tenant آزمایشی و دادهٔ seed را تأیید کند.
- [ ] مالک سناریوی registration تا order را تأیید کند.
- [ ] provider یا fake provider برای email، SMS، push و payment مشخص شود.
- [ ] معیار موفقیت و مسئول sign-off مشخص شود.
- [ ] DevOps topology و health موردنیاز pilot را تأیید کند.

## وضعیت توسعهٔ فعلی

- `store1.test` و catalog ساختگی برای regression استفاده می‌شوند.
- tenant دوم ساختگی فقط برای تست backend isolation لازم است.
- `FakePaymentService` sandbox داخلی است. provider خارجی، SMS، email و push واقعی خارج از scope هستند.
- Theme SDK، دامنهٔ اختصاصی واقعی و launch خارج از scope هستند.

## T-522-A — Tenant and domain binding

- [ ] تست host routing برای `store1.test`، `panel.store1.test` و `media.store1.test`.
- [ ] ثبت tenant و domain با isolation.
- [ ] unknown host پاسخ 404 بدهد.
- [ ] تست PostgreSQL و routing سبز شود.
- [ ] commit و push انجام شود.

## T-522-B — Seed catalog and media

- [ ] seed قابل تکرار برای category، product و media.
- [ ] media bridge فقط برای tenant درست کار کند.
- [ ] logo فروشگاه بدون افشای storage path نمایش داده شود.
- [ ] تست visibility و signed URL سبز شود.
- [ ] commit و push انجام شود.

## T-522-C — Customer commerce acceptance

- [ ] register و login customer.
- [ ] cart، checkout و order.
- [ ] snapshot قیمت، idempotency و stock safety.
- [ ] provider sandbox یا fake provider طبق تصمیم مالک.
- [ ] commit و push انجام شود.

## T-522-D — Pilot closeout

- [ ] browser/E2E repeatable سبز.
- [ ] manual checklist مالک آماده.
- [ ] defectها با severity و reproduction ثبت شوند.
- [ ] owner sign-off ثبت شود.
- [ ] commit و push انجام شود.

## T-523 — Operational restore drill

- [ ] target عملیاتی تعیین شود.
- [ ] backup storage و owner تعیین شود.
- [ ] PostgreSQL، Redis و media restore شوند.
- [ ] RPO/RTO واقعی اندازه‌گیری شود.
- [ ] tenant isolation و integrity بررسی شود.
- [ ] owner sign-off ثبت شود.

## قوانین ایمنی

- `.php/php.ini` هرگز stage، commit، reset یا حذف نشود.
- volumeهای PostgreSQL، Redis و media حذف نشوند.
- `docker compose down` volumeها را حذف نمی‌کند؛ `down -v` و `docker volume prune`
  بدون تأیید صریح مالک ممنوع است.
- secret، credential، PII و storage path خام در commit، log، response یا bundle ممنوع است.
