#!/usr/bin/env bash
# Runs an isolated, fixture-based restore drill inside docker-compose.restore-drill.yml.
# It never connects to the core or store compose projects.

set -euo pipefail

if [ "${TARGET_ENV:-}" != "restore-drill" ]; then
  echo "[restore-drill] ERROR: TARGET_ENV must be restore-drill" >&2
  exit 1
fi

RUN_ID="${DRILL_RUN_ID:-$(date -u +%Y%m%dT%H%M%SZ)}"
RUN_DIR="/workspace/drill-work/${RUN_ID}"
BACKUP_ROOT="${RUN_DIR}/backups"
REPORT_FILE="${RUN_DIR}/report.txt"
MEDIA_ROOT="${MEDIA_TARGET_DIR:?MEDIA_TARGET_DIR is required}"

mkdir -p "${BACKUP_ROOT}/postgres" "${BACKUP_ROOT}/redis" "${BACKUP_ROOT}/media"

timestamp() { date -u +%Y-%m-%dT%H:%M:%SZ; }
epoch() { date -u +%s; }
record() { printf '%s\n' "$1" | tee -a "${REPORT_FILE}"; }

verify_fixture() {
  local expected_alpha="$1"
  local expected_bravo="$2"

  test "$(psql -Atqc "SELECT marker FROM drill_tenant_markers WHERE tenant_slug = 'tenant-alpha'")" = "${expected_alpha}"
  test "$(psql -Atqc "SELECT marker FROM drill_tenant_markers WHERE tenant_slug = 'tenant-bravo'")" = "${expected_bravo}"
  test "$(redis-cli -h "${REDIS_HOST}" -p "${REDIS_PORT}" GET drill:tenant-alpha)" = "${expected_alpha}"
  test "$(redis-cli -h "${REDIS_HOST}" -p "${REDIS_PORT}" GET drill:tenant-bravo)" = "${expected_bravo}"
  test "$(cat "${MEDIA_ROOT}/tenant-alpha/marker.txt")" = "${expected_alpha}"
  test "$(cat "${MEDIA_ROOT}/tenant-bravo/marker.txt")" = "${expected_bravo}"
}

ALPHA_MARKER="alpha-${RUN_ID}"
BRAVO_MARKER="bravo-${RUN_ID}"

record "run_id=${RUN_ID}"
record "target=beta-bos-drill (isolated Docker Compose project)"
record "scope=PostgreSQL,Redis,tenant-media-fixtures"

psql --set=ON_ERROR_STOP=1 <<SQL
CREATE TABLE IF NOT EXISTS drill_tenant_markers (tenant_slug text PRIMARY KEY, marker text NOT NULL);
INSERT INTO drill_tenant_markers (tenant_slug, marker) VALUES
  ('tenant-alpha', '${ALPHA_MARKER}'),
  ('tenant-bravo', '${BRAVO_MARKER}')
ON CONFLICT (tenant_slug) DO UPDATE SET marker = EXCLUDED.marker;
SQL
redis-cli -h "${REDIS_HOST}" -p "${REDIS_PORT}" SET drill:tenant-alpha "${ALPHA_MARKER}" >/dev/null
redis-cli -h "${REDIS_HOST}" -p "${REDIS_PORT}" SET drill:tenant-bravo "${BRAVO_MARKER}" >/dev/null
mkdir -p "${MEDIA_ROOT}/tenant-alpha" "${MEDIA_ROOT}/tenant-bravo"
printf '%s\n' "${ALPHA_MARKER}" > "${MEDIA_ROOT}/tenant-alpha/marker.txt"
printf '%s\n' "${BRAVO_MARKER}" > "${MEDIA_ROOT}/tenant-bravo/marker.txt"
verify_fixture "${ALPHA_MARKER}" "${BRAVO_MARKER}"

T0="$(timestamp)"; T0_EPOCH="$(epoch)"
record "T0_backup_start=${T0}"
BACKUP_DIR="${BACKUP_ROOT}/postgres" BACKUP_PREFIX="drill-postgres" /workspace/scripts/backup-postgres.sh
BACKUP_DIR="${BACKUP_ROOT}/redis" BACKUP_PREFIX="drill-redis" /workspace/scripts/backup-redis.sh
MEDIA_SOURCE_DIR="${MEDIA_ROOT}" BACKUP_DIR="${BACKUP_ROOT}/media" BACKUP_PREFIX="drill-media" /workspace/scripts/backup-media.sh
T1="$(timestamp)"; T1_EPOCH="$(epoch)"
record "T1_backup_end=${T1}"

POSTGRES_BACKUP="$(find "${BACKUP_ROOT}/postgres" -type f -name '*.sql.gz' -print -quit)"
REDIS_BACKUP="$(find "${BACKUP_ROOT}/redis" -type f -name '*.rdb' -print -quit)"
MEDIA_BACKUP="$(find "${BACKUP_ROOT}/media" -type f -name '*.tar.gz' -print -quit)"
test -n "${POSTGRES_BACKUP}" && test -n "${REDIS_BACKUP}" && test -n "${MEDIA_BACKUP}"

T2="$(timestamp)"; T2_EPOCH="$(epoch)"
record "T2_restore_start=${T2}"
psql --set=ON_ERROR_STOP=1 --command='DROP TABLE drill_tenant_markers;'
redis-cli -h "${REDIS_HOST}" -p "${REDIS_PORT}" FLUSHALL >/dev/null
rm -rf "${MEDIA_ROOT}/tenant-alpha" "${MEDIA_ROOT}/tenant-bravo"

printf '%s\n' "${PGDATABASE}" | BACKUP_FILE="${POSTGRES_BACKUP}" /workspace/scripts/restore-postgres.sh
printf '%s:%s\n' "${REDIS_HOST}" "${REDIS_PORT}" | BACKUP_FILE="${REDIS_BACKUP}" /workspace/scripts/restore-redis.sh
printf '%s\n' "${MEDIA_ROOT}" | BACKUP_FILE="${MEDIA_BACKUP}" /workspace/scripts/restore-media.sh
T3="$(timestamp)"; T3_EPOCH="$(epoch)"
record "T3_restore_end=${T3}"

verify_fixture "${ALPHA_MARKER}" "${BRAVO_MARKER}"
T4="$(timestamp)"; T4_EPOCH="$(epoch)"
record "T4_validation_end=${T4}"
record "rpo_seconds=$((T2_EPOCH - T1_EPOCH))"
record "rto_seconds=$((T4_EPOCH - T2_EPOCH))"
record "backup_duration_seconds=$((T1_EPOCH - T0_EPOCH))"
record "restore_duration_seconds=$((T3_EPOCH - T2_EPOCH))"
record "verification=passed"
record "tenant_isolation=passed (distinct PostgreSQL, Redis, and media markers)"
record "[restore-drill] completed"
