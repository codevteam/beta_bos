# Restore Drill Runbook

**Version:** 1.0.0
**Date:** 2026-08-17
**Status:** محیط ایزولهٔ محلی آماده است؛ اجرای target عملیاتی و تأیید owner باقی است.

## Purpose

This runbook defines the exact steps to execute a full restore drill for
Beta BOS. It covers PostgreSQL, Redis, and media. The drill must be executed
in a production-like environment that is isolated from real user data.

## Preconditions

- Production-like environment is available and accessible
- Environment variables and credentials are available via secure secret store
- `TARGET_ENV` is set to a non-production value (e.g., `staging`, `drill`)
- Target test database is empty or can be dropped
- Target Redis instance is dedicated for drill (no production traffic)
- Target media directory is empty or can be wiped
- Backup storage target is writable and has sufficient capacity
- All team members have been notified (maintenance window if applicable)

## Environment Variables

All sensitive values must be injected from a secure secret store. Do not
commit real credentials to the repository.

### PostgreSQL

| Variable | Description | Example |
|----------|-------------|---------|
| PGHOST | PostgreSQL host | postgres.service.consul |
| PGPORT | PostgreSQL port | 5432 |
| PGUSER | PostgreSQL user | beta_bos |
| PGDATABASE | PostgreSQL database name | beta_bos |
| BACKUP_DIR | Backup target directory | /backups/postgres |
| BACKUP_PREFIX | Backup filename prefix | beta_bos |

### Redis

| Variable | Description | Example |
|----------|-------------|---------|
| REDIS_HOST | Redis host | redis.service.consul |
| REDIS_PORT | Redis port | 6379 |
| REDIS_PASSWORD | Redis password | (from secret store) |
| BACKUP_DIR | Backup target directory | /backups/redis |
| BACKUP_PREFIX | Backup filename prefix | beta_bos_redis |

### Media

| Variable | Description | Example |
|----------|-------------|---------|
| MEDIA_SOURCE_DIR | Source media directory | /var/www/html/storage |
| BACKUP_DIR | Backup target directory | /backups/media |
| BACKUP_PREFIX | Backup filename prefix | beta_bos_media |

## Execution Order

Restore drill must follow this exact order:

1. **PostgreSQL backup**
   - Run `scripts/backup-postgres.sh`
   - Record start time
   - Verify backup file exists and is non-empty

2. **Redis backup**
   - Run `scripts/backup-redis.sh`
   - Record start time
   - Verify backup file exists and is non-empty

3. **Media backup**
   - Run `scripts/backup-media.sh`
   - Record start time
   - Verify backup file exists and is non-empty

4. **Simulate failure**
   - Stop application services
   - Drop target database
   - Flush Redis
   - Wipe target media directory

5. **PostgreSQL restore**
   - Run `scripts/restore-postgres.sh BACKUP_FILE=<postgres-backup>`
   - Record start time and end time
   - Verify tenant count matches backup

6. **Redis restore**
   - Run `scripts/restore-redis.sh BACKUP_FILE=<redis-backup>`
   - Record start time and end time
   - Verify key count matches backup

7. **Media restore**
   - Run `scripts/restore-media.sh BACKUP_FILE=<media-backup>`
   - Record start time and end time
   - Verify file count matches backup

8. **Verification**
   - Run application health check
   - Run smoke tests
   - Verify tenant isolation
   - Verify public catalog loads

## محیط restore-drill محلی

فایل `docker-compose.restore-drill.yml` یک stack مستقل با نام
`beta-bos-drill` می‌سازد. این stack به network، port یا volumeهای core و Store 1
متصل نیست.

این stack چهار service دارد:

- `postgres`: PostgreSQL 16 فقط برای drill.
- `redis`: Redis 7 فقط برای drill.
- `media-storage`: volume رسانهٔ drill.
- `postgres-tools`: ابزار backup، restore و validation.

فرمان اجرا از ریشهٔ repository:

```text
docker compose -f docker-compose.restore-drill.yml up -d --build
docker compose -f docker-compose.restore-drill.yml exec -T postgres-tools bash /workspace/scripts/run-restore-drill.sh
docker compose -f docker-compose.restore-drill.yml down
```

فرمان `down` volumeها را حذف نمی‌کند. `down -v` برای این task مجاز نیست.

runner ابتدا fixtureهای مجزای `tenant-alpha` و `tenant-bravo` را در PostgreSQL،
Redis و media ایجاد می‌کند. سپس با scriptهای رسمی backup می‌گیرد، failure را
داخل stack drill شبیه‌سازی می‌کند، restore را اجرا می‌کند و markerهای هر tenant
را بررسی می‌کند. گزارش timestamp و RPO/RTO در
`drill-work/<run-id>/report.txt` ساخته می‌شود. این مسیر در Git ثبت نمی‌شود.

این fixture فقط isolation دادهٔ restore را اثبات می‌کند. برای T-523، backupهای
واقعی، target عملیاتی و sign-off owner همچنان لازم هستند.

### proof اجرای محلی ۲۰۲۶-۰۹-۰۳

اجرای زیر در Docker Desktop محلی انجام شد. target، stack مستقل
`beta-bos-drill` بود. این stack به core و Store 1 متصل نبود.

| نقطهٔ زمانی | UTC |
|---|---|
| T0 شروع backup | `2026-09-03T16:49:42Z` |
| T1 پایان backup | `2026-09-03T16:49:45Z` |
| T2 شروع restore | `2026-09-03T16:49:45Z` |
| T3 پایان restore | `2026-09-03T16:49:48Z` |
| T4 پایان validation | `2026-09-03T16:49:48Z` |

نتیجهٔ ثبت‌شده توسط runner:

- PostgreSQL restore موفق بود. دو marker tenant بازگشتند.
- Redis restore موفق بود. تعداد key پس از restore برابر ۲ بود.
- media restore موفق بود. دو فایل marker بازگشتند.
- tenant isolation برای PostgreSQL، Redis و media تأیید شد.
- RPO برابر ۰ ثانیه است؛ خرابی بلافاصله پس از backup شبیه‌سازی شد.
- RTO برابر ۳ ثانیه است.

این اجرا نقص Docker volume mount را در `restore-media.sh` نشان داد. script قبلی
خود mountpoint را جابه‌جا می‌کرد و با `Resource busy` شکست می‌خورد. script اکنون
فقط محتوای media را به directory پشتیبان هم‌سطح منتقل می‌کند. mountpoint ثابت
می‌ماند و restore کامل می‌شود.

این proof فقط drill محلی است. T-523 هنوز target عملیاتی، backup واقعی و sign-off
owner ندارد.

## RPO and RTO Measurement

### Definitions

- **RPO (Recovery Point Objective):** Maximum acceptable data loss measured
  in time. For Beta BOS, the target is the time between the last successful
  backup and the simulated failure.

- **RTO (Recovery Time Objective):** Maximum acceptable downtime measured
  in time. For Beta BOS, the target is the time from simulated failure to
  verified service restoration.

### Measurement Method

1. Record `T0` = start of backup phase
2. Record `T1` = end of backup phase
3. Record `T2` = time of simulated failure
4. Record `T3` = end of restore phase (all three components restored)
5. Record `T4` = time of verified health check pass

```
RPO = T2 - T1
RTO = T4 - T2
Backup duration = T1 - T0
Restore duration = T3 - T2
Verification duration = T4 - T3
Total drill duration = T4 - T0
```

### Recording Template

| Component | Backup Start | Backup End | Restore Start | Restore End | Verification End |
|-----------|-------------|------------|---------------|-------------|------------------|
| PostgreSQL | | | | | |
| Redis | | | | | |
| Media | | | | | |
| **Total** | **T0** | **T1** | **T2** | **T3** | **T4** |

| Metric | Formula | Value |
|--------|---------|-------|
| RPO | T2 - T1 | |
| RTO | T4 - T2 | |
| Backup Duration | T1 - T0 | |
| Restore Duration | T3 - T2 | |
| Verification Duration | T4 - T3 | |

## Owner and Escalation

| Role | Name/Contact | Responsibility |
|------|--------------|----------------|
| Drill Owner | TBD | Executes drill, records timing, verifies success |
| Backup Verifier | TBD | Independently verifies backup integrity |
| Escalation | TBD | Escalates to platform team if drill fails |
| Release Manager | TBD | Signs off on pilot readiness after successful drill |

## Rollback Procedure

If the restore drill fails or corrupts data:

1. Stop all application services
2. Restore from the original production backup (not the drill target)
3. Verify health check passes
4. Notify escalation contact
5. Document failure reason and corrective action

## Safety Rules

- Do not execute restore scripts against production data
- Do not commit real credentials to the repository
- Do not delete production backups until pilot is signed off
- Always verify backup file integrity before restore
- Always back up current data before replacing it
- Exit immediately on first error (`set -e`)

## Script Guards

All restore scripts enforce the following guards:

1. **BACKUP_FILE required**: Script exits if BACKUP_FILE is not set
2. **Backup file existence**: Script exits if backup file does not exist
3. **Backup integrity**:
   - PostgreSQL: gzip integrity check (`gzip -t`)
   - Redis: file size check (must be > 0)
   - Media: tar.gz integrity check (`tar -tzf`)
4. **Production block**: Script exits if `TARGET_ENV=production`

## آخرین proof واقعی

در ۲۰۲۶-۰۸-۱۷ یک drill کامل در compose ایزولهٔ `beta-bos-drill` اجرا شد. این
محیط port عمومی نداشت و volumeهای آن با محیط core متفاوت بود.

| نقطهٔ زمانی | UTC |
|---|---|
| T0 شروع drill | `2026-08-17T23:15:34.366Z` |
| T1 پایان backup | `2026-08-17T23:16:14.190Z` |
| T2 شروع restore | `2026-08-17T23:17:48.598Z` |
| T3 پایان restore | `2026-08-17T23:20:23.160Z` |
| T4 پایان validation | `2026-08-17T23:20:23.766Z` |

نتیجه:

- `RPO = T2 - T1 = 1m 34.4s`
- `RTO = T4 - T2 = 2m 35.2s`
- کل زمان drill: `4m 49.4s`
- PostgreSQL marker: `postgres-marker-v1`
- Redis marker: `redis-marker-v1`
- media marker: `drill-media-v1`
- media SHA-256: `09217748C2D0759AE2A02147AC51B84E68CE0DF076102BDD8ABAFE1139A69B21`

backup و restore هر سه جزء با scriptهای رسمی پروژه اجرا شدند. خطاهای سازگاری
`redis-cli` و `psql` در جریان drill اصلاح شدند. compose قابل تکرار در
`docker-compose.restore-drill.yml` و ابزار آن در `docker/drill/Dockerfile` است.
5. **Interactive confirmation**: Script prompts for explicit target confirmation
6. **Target validation**: Script compares confirmed target against expected target

## Platform Notes

- Scripts are written for Linux/CI environments (bash, pg_dump, redis-cli, tar, gzip)
- On Windows, use WSL2 or Git Bash with equivalent tooling
- Ensure all required tools are installed and available in PATH before execution

## Post-Drill Actions

After successful drill:

1. Archive timing data and verification results
2. Update `docs/v1/09-quality-operations-release.md` with actual RPO/RTO
3. Update `AGENTS.md` T-507 status to `DONE`
4. Schedule periodic drill recurrence (monthly recommended)
