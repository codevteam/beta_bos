# Beta BOS — برنامهٔ اجرایی پایلوت

## وضعیت فعلی

- Phase 8 commerce پذیرفته شده است.
- Phase 9 pilot فعال است.
- T-521 security review DONE است.
- T-524-A تا T-524-D DONE هستند.
- PostgreSQL 16 روی `beta_bos_test` تنها مسیر رسمی تست backend است.
- SQLite مسیر رسمی تست نیست و نباید دوباره فعال شود.
- topology توسعه شامل shared edge، store gateway مستقل و API/PostgreSQL/Redis مرکزی است.
- T-522 هنوز PROPOSED است و تا تأیید scope مالک محصول شروع نمی‌شود.
- سرور واقعی، دامنهٔ production، برند، درگاه، SMS، email و push هنوز انتخاب یا provision نشده‌اند.

## تقسیم مسئولیت

### Developer agent

کد backend و frontend، migration، تست، acceptance automation و مستندات محصول را
فقط برای task مصوب تغییر می‌دهد.

### DevOps agent

Docker، Compose، Caddy، shared edge، store gateway، شبکه، volume، CI/CD، queue،
scheduler و runtime را تغییر می‌دهد. volumeهای PostgreSQL، Redis و media بدون
تأیید مالک حذف نمی‌شوند.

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
