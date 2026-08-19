# برنامهٔ محیط production

## کاربرد

این فایل نقشهٔ کامل محیط production Beta BOS را تعریف می‌کند. هدف، اجزا، شبکه،
امنیت، ذخیره‌سازی، TLS، صف، زمان‌بند، نظارت، backup و مسئولیت انتشار مشخص است.

## ۱. دامنه‌های production

| کاربرد | دامنه | مثال |
|---|---|---|
| سایت اصلی و ثبت فروشگاه | دامنهٔ اصلی پلتفرم | `beta-bos.com` |
| API backend | زیردامنهٔ api | `api.beta-bos.com` |
| پنل مدیریت پلتفرم | زیردامنهٔ admin | `admin.beta-bos.com` |
| storefront فروشگاه | دامنهٔ اختصاصی یا زیردامنه | `store-1.beta-bos.com` |
| store-admin فروشگاه | زیردامنهٔ panel | `panel.store-1.beta-bos.com` |
| media bridge فروشگاه | زیردامنهٔ media | `media.store-1.beta-bos.com` |

هر فروشگاه می‌تواند domain اختصاصی خودش را داشته باشد. backend فقط از Host
header برای tenant resolution استفاده می‌کند. دامنه باید در DNS ثبت و در
backend فعال باشد.

## ۲. تپولوژی runtime

### اجزای اصلی

| جزء | نقش | تعداد |
|---|---|---|
| reverse proxy / gateway | TLS termination، routing، rate limit | ۱+ |
| API backend (Laravel) | منطق دامنه، API، auth، tenant | ۱+ |
| PostgreSQL | پایگاهٔ دادهٔ اصلی | ۱ اصلی + ۱ replica |
| Redis | cache، session، queue broker | ۱+ |
| queue worker | پردازش jobهای async (mail, notification) | ۱+ |
| scheduler | cron jobهای Laravel (hourly, daily) | ۱ |
| site (Vue SPA) | سایت اصلی، ثبت فروشگاه، docs | static files |
| platform-admin (Vue SPA) | مدیریت پلتفرم | static files |
| store-admin (Vue SPA) | مدیریت فروشگاه | static files per tenant |
| storefront (Vue SPA) | تجربهٔ مشتری | static files per tenant |
| Storage Bridge | media upload/read per tenant | ۱ per tenant |
| backup storage | ذخیرهٔ offline backup | ۱ |

### نمودار جریان

```text
Client → reverse proxy (TLS) → gateway
  ├→ api.beta-bos.com → API backend
  ├→ beta-bos.com → site (static)
  ├→ admin.beta-bos.com → platform-admin (static)
  ├→ store-1.beta-bos.com → storefront (static)
  ├→ panel.store-1.beta-bos.com → store-admin (static)
  └→ media.store-1.beta-bos.com → Storage Bridge

API backend → PostgreSQL
API backend → Redis (cache + queue)
API backend → Storage Bridge (proxy delivery)
queue worker → Redis → API backend
scheduler → API backend
```

## ۳. متغیرهای محیطی و مالکیت secret

### backend API

| متغیر | مقدار پیش‌فرض | مالک | توضیح |
|---|---|---|---|
| `APP_KEY` | `<from-secret-store>` | platform ops | کلید رمزنگاری Laravel |
| `APP_URL` | `https://api.beta-bos.com` | platform ops | آدرس عمومی API |
| `APP_ENV` | `production` | platform ops | محیط اجرا |
| `APP_DEBUG` | `false` | platform ops | حالت debug غیرفعال |
| `DB_HOST` | `<from-secret-store>` | platform ops | هاست PostgreSQL |
| `DB_PORT` | `5432` | platform ops | پورت PostgreSQL |
| `DB_DATABASE` | `<from-secret-store>` | platform ops | نام دیتابیس |
| `DB_USERNAME` | `<from-secret-store>` | platform ops | کاربر دیتابیس |
| `DB_PASSWORD` | `<from-secret-store>` | platform ops | رمز دیتابیس |
| `REDIS_HOST` | `<from-secret-store>` | platform ops | هاست Redis |
| `REDIS_PORT` | `6379` | platform ops | پورت Redis |
| `REDIS_PASSWORD` | `<from-secret-store>` | platform ops | رمز Redis |
| `SANCTUM_STATEFUL_DOMAINS` | `beta-bos.com,*.beta-bos.com` | platform ops | دامنه‌های Sanctum |
| `SESSION_DOMAIN` | `.beta-bos.com` | platform ops | دامنهٔ session |
| `SESSION_DRIVER` | `redis` | platform ops | درایور session |
| `QUEUE_CONNECTION` | `redis` | platform ops | اتصال صف |
| `MAIL_MAILER` | `<from-secret-store>` | platform ops | ارسال ایمیل |
| `MEDIA_BRIDGE_SECRET` | `<from-secret-store>` | platform ops | secret ارتباط با bridge |
| `GATEWAY_KEY` | `<from-secret-store>` | platform ops | امضای callback پرداخت |
| `MONITORING_QUEUE_BACKLOG_THRESHOLD` | `100` | platform ops | آستانهٔ backlog صف |
| `MONITORING_STALE_PAYMENT_MINUTES` | `15` | platform ops | سن payment pending برای alarm |
| `MONITORING_POSTGRES_BACKUP_MAX_AGE_HOURS` | `26` | platform ops | حداکثر عمر backup روزانه |
| `MONITORING_REDIS_BACKUP_MAX_AGE_HOURS` | `192` | platform ops | حداکثر عمر backup Redis |
| `MONITORING_MEDIA_BACKUP_MAX_AGE_HOURS` | `192` | platform ops | حداکثر عمر backup هفتگی media |
| `MONITORING_BACKUP_POSTGRES_DIR` | `/backups/postgres` | platform ops | مسیر mount شدهٔ backup |
| `MONITORING_BACKUP_REDIS_DIR` | `/backups/redis` | platform ops | مسیر mount شدهٔ backup |
| `MONITORING_BACKUP_MEDIA_DIR` | `/backups/media` | platform ops | مسیر mount شدهٔ backup |

### Storage Bridge

| متغیر | مقدار | توضیح |
|---|---|---|
| `MEDIA_ROOT` | `/data/media` | مسیر ذخیرهٔ فایل |
| `MEDIA_BRIDGE_SECRET` | `<from-secret-store>` | secret مشترک با backend |
| `MEDIA_MAX_BYTES` | `5242880` | حداکثر اندازهٔ فایل (۵ مگابایت) |
| `MEDIA_TIMESTAMP_TOLERANCE` | `300` | تحمل زمانیuthorization (ثانیه) |

### frontend apps

| متغیر | مقدار | توضیح |
|---|---|---|
| `VITE_APP_HOST` | دامنهٔ هر app | host برای API relative path |

هیچ secret در متغیرهای frontend ذخیره نمی‌شود. frontend فقط از `api` relative
path استفاده می‌کند.

## ۴. مرزهای شبکه

### سرویس‌های عمومی

| سرویس | پورت | دسترسی |
|---|---|---|
| reverse proxy | ۸۰, ۴۴۳ | public |
| site (static) | داخل proxy | public |
| storefront (static) | داخل proxy | public |

### سرویس‌های نیمه‌خصوصی

| سرویس | پورت | دسترسی |
|---|---|---|
| platform-admin (static) | داخل proxy | authenticated |
| store-admin (static) | داخل proxy | authenticated |
| Storage Bridge | `8080` | فقط از backend و store-admin |

### سرویس‌های خصوصی

| سرویس | پورت | دسترسی |
|---|---|---|
| API backend | `8000` | فقط از gateway |
| PostgreSQL | `5432` | فقط از API backend |
| Redis | `6379` | فقط از API backend و queue worker |
| queue worker | — | internal process |
| scheduler | — | internal process |

### مسیرهای مجاز ingress

| مبدأ | مقصد | مسیر |
|---|---|---|
| gateway | API backend | `/api/v1/*` |
| gateway | site | `/*` (static) |
| gateway | platform-admin | `/*` (static) |
| gateway | storefront | `/*` (static) |
| gateway | store-admin | `/*` (static) |
| gateway | Storage Bridge | `/media/*` (proxy) |

direct access به پورت backend، PostgreSQL و Redis از بیرون مجاز نیست.

## ۵. ذخیره‌سازی

### مدیای سایت اصلی

- storage Laravel local یا S3.
- فایل‌های site asset در static build frontend ذخیره می‌شوند.
- backend به storage site دسترسی مستقیم دارد.

### مدیای tenant از طریق Storage Bridge

- هر فروشگاه Storage Bridge مستقل دارد.
- bridge در هاست فروشگاه یا سرور اختصاصی اجرا می‌شود.
- backend فقط از طریق proxy delivery فایل را به client می‌دهد.
- storage backend فقط metadata و signature نگه می‌دارد.
- هر فروشگاه مسئول backup فایل‌های خودش است.

### backup storage

- backup PostgreSQL: `pg_dump` → gzip → offline storage.
- backup Redis: `redis-cli BGSAVE` → copy RDB → offline storage.
- backup media: `tar.gz` → offline storage.
- backup storage باید offline، encrypted و قابل دسترس باشد.
- نگهداری backup حداقل ۳۰ روز.

## ۶. TLS و DNS

### DNS

| رکورد | نوع | مقدار |
|---|---|---|
| `beta-bos.com` | A/AAAA | آدرس IP reverse proxy |
| `api.beta-bos.com` | A/AAAA | آدرس IP reverse proxy |
| `admin.beta-bos.com` | A/AAAA | آدرس IP reverse proxy |
| `*.beta-bos.com` | A/AAAA | آدرس IP reverse proxy (wildcard برای فروشگاه‌ها) |
| برای domain اختصاصی | CNAME | به دامنهٔ اصلی |

### TLS

- TLS از reverse proxy (Caddy یا Let's Encrypt) manage می‌شود.
- certificate خودکار از ACME تولید و تمدید می‌شود.
- wildcard certificate برای `*.beta-bos.com` برای فروشگاه‌ها لازم است.
- HSTS فعال باشد.
- HTTP → HTTPS redirect اجباری باشد.

## ۷. صف و scheduler

### queue worker

- درایور queue: Redis.
- worker تعداد `--tries=3` و `--timeout=60` داشته باشد.
- jobهای اصلی: notification email، order state transition و media finalize.
- worker fail queue داشته باشد (Redis failed jobs table).
- restart policy: `unless-stopped` در Docker.

### scheduler

- `php artisan schedule:run` هر دقیقه اجرا شود.
- cron اصلی: `* * * * * cd /var/www/html && php artisan schedule:run >> /dev/null 2>&1`.
- scheduler مستقل از worker باشد.
- scheduler هیچ job سنگین sync اجرا نکند.

## ۸. نظارت و log

### log

- application log به stdout ارسال شود (Docker log driver).
- log level: `error` در production. `warning` فقط برای debug موقت.
- request ID در همه log entryها باشد.
- PII، secret و token هرگز در log ثبت نشود.
- payment callback log با request_id و order_id ثبت شود.

### monitoring

| آیتم | ابزار پیشنهادی | آستانه |
|---|---|---|
| health check | HTTP probe به `/api/v1/health` | هر ۶۰ ثانیه |
| error rate | log aggregation | > ۱٪ alarm |
| queue depth | Redis `LLEN` | > ۱۰۰ alarm |
| queue failure | Redis failed jobs | > ۰ alarm |
| disk usage | OS probe | > ۸۵٪ alarm |
| memory usage | OS probe | > ۹۰٪ alarm |
| payment callback failure | application log | هر failure alarm |
| backup failure | cron log | هر failure alarm |

### alert

- alert از طریق ایمیل و channel داخلی ارسال شود.
- escalation path مشخص باشد (از ops به team lead).
- هر alarm باید قابل ردیابی باشد.

### اجرای repository پایش

- scheduler فرمان `php artisan monitoring:check` را هر دقیقه اجرا می‌کند.
- health failure، failed job، backlog بالاتر از threshold، payment pending قدیمی،
  notification failed و backup missing/stale یا integrity failure باعث exit code 1 می‌شوند.
- backup check فقط فایل non-empty و تازه را قبول نمی‌کند: gzip PostgreSQL،
  tar.gz media و فرمت RDB Redis نیز باید معتبر باشند. نبود فایل یا ابزار لازم
  باید status غیر OK بدهد.
- `queue.job_failed`، `payment.callback_failed` و `notification.delivery_failed`
  فقط metadata امن ثبت می‌کنند. payload، exception message، credential و
  storage path وارد log یا خروجی پایش نمی‌شود.
- external log aggregation باید `monitoring.alert`، `health.check_failed` و
  `backup-*: status=failed` را به channel alert وصل کند. اتصال APM، channel و
  target عملیاتی هنوز مسئولیت platform ops است.

## ۹. backup و restore

### backup

| جزء | روش | فرکانس | نگهداری |
|---|---|---|---|
| PostgreSQL | `pg_dump` + gzip | روزانه | ۳۰ روز |
| Redis | BGSAVE + copy | روزانه | ۷ روز |
| media (هر فروشگاه) | tar.gz | هفتگی | ۳۰ روز |

### backup storage

- backup offline و encrypted باشد.
- backup از سرور اصلی جدا باشد.
- backup integrity با `gzip -t` و `tar -tzf` بررسی شود.

### restore

- restore drill هر ماه اجرا شود.
- restore drill در محیط ایزوله اجرا شود (نه روی production).
- RPO و RTO با proof ثبت شود.
- proof فعلی: RPO ≈ ۱.۵ دقیقه، RTO ≈ ۲.۵ دقیقه (drill ایزوله ۲۰۲۶-۰۸-۱۷).

## ۱۰. انتشار و rollback

### انتشار

| گام | عمل | مسئول |
|---|---|---|
| ۱ | `git pull origin main` | deploy script |
| ۲ | `composer install --no-dev --optimize-autoloader` | deploy script |
| ۳ | `php artisan config:clear && php artisan route:clear && php artisan view:clear` | deploy script |
| ۴ | `php artisan migrate --force` | deploy script |
| ۵ | build frontend apps | deploy script |
| ۶ | restart queue workers | deploy script |
| ۷ | health check | deploy script |
| ۸ | smoke test | deploy script |
| ۹ | verify TLS | manual |

### rollback

| گام | عمل |
|---|---|
| ۱ | متوقف کردن queue worker |
| ۲ | بازگرداندن کد به commit قبلی |
| ۳ | اجرای `php artisan migrate:rollback` (اگر migration جدید اجرا شده) |
| ۴ | restart queue worker |
| ۵ | health check |
| ۶ | smoke test |
| ۷ | اطلاع‌رسانی به escalation path |

### شرایط rollback خودکار

- health check fail پس از انتشار.
- error rate بالای ۵٪ پس از انتشار.
- payment callback failure rate بالا.

## ۱۱. blockers باز production

| # | مورد | severity | تصمیم |
|---|---|---|---|
| ۱ | SSL certificate و wildcard domain | blocker | قبل از انتشار لازم است |
| ۲ | DNS records و wildcard | blocker | قبل از انتشار لازم است |
| ۳ | Secret store ( Vault یا مشابه) | blocker | قبل از انتشار لازم است |
| ۴ | Production restore drill روی target عملیاتی | blocker | T-523 |
| ۵ | Monitoring و alerting سیستم | operational prerequisite | پایش repository در T-519 آماده است؛ اتصال APM و alert channel بیرونی باقی است |
| ۶ | Deployment adapter خارجی | operational prerequisite | T-518 repository pipeline انجام شد؛ تنظیم target و secret store بیرونی لازم است |
| ۷ | Security review نهایی | high | T-521 |
| ۸ | Backup storage offline و encrypted | high | قبل از انتشار لازم است |
| ۹ | Pint vendor restoration (محلی) | low | اکنون حل شد |

## proof محیط توسعه

- compose core و store1 در محیط محلی اجرا شدند.
- health check از gateway پاسخ موفق داد.
- restore drill ایزوله با RPO ≈ ۱.۵ دقیقه و RTO ≈ ۲.۵ دقیقه اجرا شد.
- ۳۹۷ تست (۲۰۲۲ assertion) سبز بودند.
- build چهار app سبز بود.
- bundle storefront بدون secret بود.

## proof T-518

- workflowهای `ci.yml`، `deploy.yml` و `rollback.yml` اضافه شدند.
- API، چهار app و media bridge artifact مستقل دارند.
- staging قبل از production قرار دارد و production approval دارد.
- CI فرمان focused deployment test را واقعاً اجرا می‌کند و actionlint 1.7.7 معتبر بودن
  هر سه workflow را تأیید کرد.
- validator deployment، validator artifact streaming و secret scan با موفقیت اجرا شدند.
- validator artifact حذف `.env`، testهای backend، endpoint محلی، credential، private
  key و raw private storage path را بررسی می‌کند و فایل متنی بزرگ را skip نمی‌کند.
- rollback فقط SHA چهل‌تایی یا release identifier امن را می‌پذیرد و migration rollback
  خودکار ندارد.
- suite backend (۳۹۷ تست، ۲۰۲۲ assertion)، Pint و build هر چهار app سبز شدند.
- T-518 در سطح repository کامل است. اجرای deploy واقعی هنوز به adapter، target،
  registry، DNS/TLS و secret store بیرونی نیاز دارد.

## مالکیت محتوا

این فایل مرجع محیط production است. تغییرات باید با proof واقعی ثبت شوند.
