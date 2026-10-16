# توپولوژی توسعه و مالکیت زیرساخت

## وضعیت

پذیرفته‌شده در ۲۰۲۶-۰۸-۲۴.

## تصمیم

محیط توسعه دو مرز دارد:

1. **Core:** shared edge، API، سایت، platform-admin، PostgreSQL و Redis.
2. **Store 1:** gateway مستقل، storefront، store-admin و media bridge.

Core از طریق shared edge درخواست دامنه‌های فروشگاه را به store gateway می‌فرستد.
Store gateway همهٔ routeهای allowlistشدهٔ فروشگاه را با credential server-side و
امضای درخواست به API مرکزی می‌فرستد. Core tenant را از credential gateway تعیین
می‌کند و Host را فقط به‌عنوان binding ثبت‌شده بررسی می‌کند. media bridge فقط دامنه
و storage همان فروشگاه را مصرف می‌کند.

## دامنه‌های توسعه

| بخش | دامنه |
|---|---|
| سایت | `beta-bos.test` |
| API | `api.beta-bos.test` |
| platform-admin | `admin.beta-bos.test` |
| storefront | `store1.test` |
| store-admin | `panel.store1.test` |
| media bridge | `media.store1.test` |

## دلیل تصمیم

این مرزبندی topology production را بدون نیاز به سرور واقعی شبیه‌سازی می‌کند.
Frontend و media bridge فروشگاه مستقل می‌مانند، اما API و دادهٔ مشترک در core
مرکزی کنترل می‌شوند. این مدل امکان tenant isolation و توسعهٔ چند فروشگاه را حفظ
می‌کند.

## مالکیت تغییرات

- Developer: backend، frontend، migration، تست و acceptance.
- DevOps: Docker، Compose، Caddy، network، volume، CI/CD، queue، scheduler و runtime.
- Owner: domain production، brand، payment، SMS، email، push، حذف داده و sign-off.

## ایمنی داده

`docker compose down` برای توقف محیط مجاز است و volumeها را حذف نمی‌کند.
`docker compose down -v` و `docker volume prune` بدون تأیید Owner ممنوع است.
volumeهای PostgreSQL، Redis و media دادهٔ توسعه دارند و disposable فرض نمی‌شوند.

## پیامد

T-522 باید بر همین topology و دامنه‌ها acceptance شود. هیچ task جدیدی نباید
gateway دوم برای API یا storage مستقیم browser خارج از media boundary ایجاد کند.
