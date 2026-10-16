# T-522 — گزارش و پرامپت ایجنت Developer

## وضعیت شروع

گزارش DevOps با commit `de78392` topology توسعه را بازطراحی کرد:

- shared edge در core؛
- store gateway مستقل برای Store 1؛
- storefront، store-admin و media bridge مستقل؛
- API، PostgreSQL و Redis در core؛
- queue worker و scheduler در core؛
- دامنه‌های Store 1: `store1.test`، `panel.store1.test` و `media.store1.test`.

T-521 و T-524 DONE هستند. PostgreSQL 16 روی `beta_bos_test` تنها مسیر رسمی تست
است. T-522 فقط برای پذیرش پایلوت عملیاتی است و تا sign-off صریح مالک فعال نیست.
محیط `*.test` فقط برای توسعه و regression است.

## دستور فعلی Developer

فعلاً فقط نقص قابل بازتولید را با regression test رفع کن. هیچ migration، seed
پایدار، provider خارجی یا قابلیت جدید commerce را شروع نکن. برای تست، فقط از
دادهٔ ساختگی و `FakePaymentService` استفاده کن.

پس از تأیید مالک، sliceها را دقیقاً به این ترتیب اجرا کن:

### T-522-A — tenant و domain binding

**مالک:** Developer؛ هماهنگی routing با DevOps.

**Acceptance:**

- tenant پایلوت به hostهای `store1.test`، `panel.store1.test` و `media.store1.test`
  متصل شود؛
- shared edge و store gateway Host را حفظ کنند؛
- host ناشناخته 404 بدهد؛
- tenant دیگر به داده یا media این tenant دسترسی نداشته باشد؛
- تست focused و PostgreSQL suite سبز باشند.

### T-522-B — seed catalog و media

**مالک:** Developer؛ مرز storage با DevOps.

**Acceptance:**

- seed قابل تکرار برای category، product، variant و media ایجاد شود؛
- فقط محصول active در storefront نمایش داده شود؛
- upload/finalize از media bridge tenant درست انجام شود؛
- logo فروشگاه از مسیر مجاز نمایش داده شود؛
- storage path، credential و secret افشا نشود.

### T-522-C — customer تا order

**مالک:** Developer.

**پیش‌نیاز:** تصمیم مالک دربارهٔ payment، email، SMS و push.

**Acceptance:**

- register و login customer؛
- cart، checkout و order؛
- price snapshot، idempotency و stock safety؛
- fake provider یا sandbox مصوب؛
- tenant isolation و audit کامل.

### T-522-D — pilot acceptance و closeout

**مالک:** Developer برای automation؛ Owner برای تست دستی.

**Acceptance:**

- browser/E2E قابل تکرار سبز؛
- loading، empty، error، 404 و no-console-error بررسی شوند؛
- defectها با severity و reproduction ثبت شوند؛
- checklist دستی responsive، email، SMS، push، payment و device آماده شود؛
- owner sign-off ثبت شود.

## قوانین ثابت

- tenant را از `tenant_id` ارسالی client نگیر.
- API مرکزی را با gateway دوم یا منطق tenant جدید تکرار نکن.
- برای تغییر media ابتدا `docs/v1/12-tenant-media-storage.md` را بخوان.
- تست backend فقط با PostgreSQL 16 و `beta_bos_test` اجرا شود.
- `.php/php.ini` و فایل‌های unrelated را stage، commit، reset یا حذف نکن.
- volumeهای PostgreSQL، Redis و media را حذف نکن.
- `docker compose down -v` و `docker volume prune` ممنوع است.
- قابلیت جدید خارج از این scope را در `docs/v1/10-future-and-decisions.md` ثبت کن.

## Definition of Done

- regression یا acceptance test پیش از implementation اضافه شده باشد؛
- focused test، PostgreSQL suite، Pint، build مرتبط و secret scan سبز باشند؛
- مستندات همان slice به‌روز باشند؛
- `git status` و staged diff بررسی شده باشد؛
- فقط فایل‌های مرتبط stage شوند؛
- commit ساخته و به `origin/main` push شود؛
- گزارش شامل SHA، نتیجهٔ push، تعداد دقیق تست و blocker باقی‌مانده باشد.

## پرامپت قابل ارسال به Developer

```text
You are the Beta BOS Developer agent.

Read docs/v1/README.md, docs/v1/01-project-brief.md, docs/v1/08-phases-and-roadmap.md,
AGENTS.md, docs/v1/22-local-topology-and-ownership.md, and this file before acting.

T-521 and T-524 are DONE. PostgreSQL 16 on beta_bos_test is the only official
backend test path. The development topology is:
- core: shared edge, API, PostgreSQL, Redis, site, platform-admin, queue, scheduler;
- Store 1: independent store gateway, storefront, store-admin, media bridge;
- domains: beta-bos.test, api.beta-bos.test, admin.beta-bos.test,
  store1.test, panel.store1.test, media.store1.test.

T-522 is PROPOSED only for an operational pilot. The current `*.test` environment
is development-only. Until explicit owner sign-off, work only on reproducible
defects with a regression test. Do not create persistent seeds, external providers,
or new commerce behavior.

After owner approval, execute only one slice at a time:
T-522-A domain binding, then T-522-B catalog/media seed, then T-522-C customer-to-order,
then T-522-D pilot acceptance and closeout.

For every slice:
1. add a focused regression/acceptance test first;
2. preserve Host-based tenant resolution and tenant isolation;
3. keep media behind the tenant media bridge;
4. use PostgreSQL beta_bos_test;
5. run focused tests, full PostgreSQL suite, Pint, builds, secret scan, and diff check;
6. update only the owning documentation;
7. preserve .php/php.ini, unrelated files, and all Docker volumes;
8. review the staged diff, commit related files, and push to origin/main;
9. report exact counts, commit SHA, push result, and blockers.

Do not start the next slice automatically. Do not use docker compose down -v or
docker volume prune. Ask the project owner when a product/provider/data decision
is required.
```
