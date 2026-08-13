# Backup / Restore و Recovery Drill

**نسخه:** ۱.۰.۰  
**تاریخ:** ۲۰۲۶-۰۸-۱۳  
**مالک:** تیم پایه Beta BOS

## ۱. استراتژی پشتیبان‌گیری

| منبع | فرکانس | نگهداری | روش |
|-------|--------|---------|-----|
| PostgreSQL (production) | روزانه + transaction log مداوم | ۳۰ روز | pg_dump + WAL archiving |
| Redis (session/cache) | روزانه | ۷ روز | RDB snapshot |
| فایل‌های رسانه (S3-compatible) | دائمی | ۳۰ روز | versioning + lifecycle |
| `.env` و secrets | بعد از هر تغییر | ۳۰ روز | encrypted git (git-crypt) |
| migrations | هر بار | دائمی | git history |

## ۲. فرآیند پشتیبان‌گیری

### ۲.۱ پشتیبان‌گیری کامل PostgreSQL

```bash
#!/bin/bash
# scripts/backup-postgres.sh
set -euo pipefail

DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/var/backups/beta-bos"
DB_NAME="beta_bos"
DB_USER="beta_bos"
DB_HOST="127.0.0.1"

mkdir -p "$BACKUP_DIR"

# Schema + data
pg_dump -h "$DB_HOST" -U "$DB_USER" -d "$DB_NAME" \
  --format=custom --compress=9 \
  --file="$BACKUP_DIR/${DB_NAME}_${DATE}.dump"

# Retention: نگهداری ۳۰ روز
find "$BACKUP_DIR" -name "*.dump" -mtime +30 -delete

echo "Backup completed: ${DB_NAME}_${DATE}.dump"
```

### ۲.۲ پشتیبان‌گیری Redis

```bash
#!/bin/bash
# scripts/backup-redis.sh
set -euo pipefail

DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/var/backups/beta-bos"
REDIS_HOST="127.0.0.1"

mkdir -p "$BACKUP_DIR"

redis-cli -h "$REDIS_HOST" BGSAVE
sleep 5
cp /var/lib/redis/dump.rdb "$BACKUP_DIR/redis_${DATE}.rdb"

find "$BACKUP_DIR" -name "redis_*.rdb" -mtime +7 -delete

echo "Redis backup completed: redis_${DATE}.rdb"
```

### ۲.۳ پشتیبان‌گیری فایل‌های رسانه

```bash
#!/bin/bash
# scripts/backup-media.sh
set -euo pipefail

DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/var/backups/beta-bos"
MEDIA_DIR="/var/www/beta-bos/storage/app/media"

mkdir -p "$BACKUP_DIR"

tar -czf "$BACKUP_DIR/media_${DATE}.tar.gz" -C "$(dirname "$MEDIA_DIR")" "$(basename "$MEDIA_DIR")"

find "$BACKUP_DIR" -name "media_*.tar.gz" -mtime +30 -delete

echo "Media backup completed: media_${DATE}.tar.gz"
```

## ۳. بازیابی (Restore)

### ۳.۱ بازیابی PostgreSQL

```bash
#!/bin/bash
# scripts/restore-postgres.sh
set -euo pipefail

BACKUP_FILE="$1"
DB_NAME="beta_bos"
DB_USER="beta_bos"
DB_HOST="127.0.0.1"

if [ -z "$BACKUP_FILE" ]; then
  echo "Usage: $0 <backup-file.dump>"
  exit 1
fi

echo "Restoring $BACKUP_FILE into $DB_NAME..."

# Disconnect all users
psql -h "$DB_HOST" -U postgres -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$DB_NAME';"

# Drop and recreate
psql -h "$DB_HOST" -U postgres -c "DROP DATABASE IF EXISTS $DB_NAME;"
psql -h "$DB_HOST" -U postgres -c "CREATE DATABASE $DB_NAME OWNER $DB_USER;"

# Restore
pg_restore -h "$DB_HOST" -U "$DB_USER" -d "$DB_NAME" "$BACKUP_FILE"

echo "Restore completed."
```

### ۳.۲ بازیابی Redis

```bash
#!/bin/bash
# scripts/restore-redis.sh
set -euo pipefail

BACKUP_FILE="$1"
REDIS_DIR="/var/lib/redis"

if [ -z "$BACKUP_FILE" ]; then
  echo "Usage: $0 <backup-file.rdb>"
  exit 1
fi

systemctl stop redis-server
cp "$BACKUP_FILE" "$REDIS_DIR/dump.rdb"
systemctl start redis-server

echo "Redis restore completed."
```

## ۴. Recovery Drill

### ۴.۱ برنامه drill

| نوع drill | فرکانس | مسئول |
|-----------|--------|-------|
| PostgreSQL restore | ماهانه | تیم فنی |
| Redis restore | ماهانه | تیم فنی |
| Full system restore | ربع‌ساله | تیم فنی + مالک |

### ۴.۲ سناریوی drill

```bash
# 1. Backup فعلی را بگیرید (برای safety)
scripts/backup-postgres.sh

# 2. یک دیتابیس تست ایجاد کنید
createdb beta_bos_drill

# 3. Backup قدیمی را در دیتابیس تست restore کنید
scripts/restore-postgres.sh /var/backups/beta-bos/beta_bos_20260101_000000.dump

# 4.Integrity را بررسی کنید
psql -U beta_bos -d beta_bos_drill -c "SELECT count(*) FROM orders;"
psql -U beta_bos -d beta_bos_drill -c "SELECT count(*) FROM audit_logs;"

# 5. تست smoking را اجرا کنید
cd /var/www/beta-bos/backend
php artisan test --filter=HealthEndpointTest

# 6. دیتابیس تست را حذف کنید
dropdb beta_bos_drill
```

### ۴.۳ گزارش drill

- تاریخ و زمان drill.
- نسخهٔ restore شده.
- نتیجهٔ integrity check.
- مشکلات برخورد کرده و راه حل.
- زمان کل drill.

## ۵. Politique ان僵尸 (RPO/RTO)

| معیار | هدف |
|-------|-----|
| RPO (نقطه بازیابی) | حداکثر ۱ ساعت |
| RTO (زمان بازیابی) | حداکثر ۴ ساعت |
| نسخهٔ نگهداری | ۳۰ روز |

## ۶. اتصال به Incident Response

در صورت inability بازیابی:
1. به #beta-bos-incident اطلاع دهید.
2. last known good backup را شناسایی کنید.
3. rollback به نسخهٔ قبلی codebase را در نظر بگیرید.
4. customer را از delay مطلع کنید.
