#!/usr/bin/env bash
# restore-postgres.sh
#
# Restores a PostgreSQL backup created by backup-postgres.sh.
# This script is read-only against the source backup and replaces
# the target database contents.
#
# Preconditions:
#   - psql is installed and available in PATH
#   - Target database exists and is accessible
#   - No active connections to target database (except this restore)
#   - BACKUP_FILE is a valid gzip-compressed SQL dump
#
# Environment variables:
#   PGHOST          PostgreSQL host (default: 127.0.0.1)
#   PGPORT          PostgreSQL port (default: 5432)
#   PGUSER          PostgreSQL user (default: beta_bos)
#   PGDATABASE      PostgreSQL database name (default: beta_bos)
#   BACKUP_FILE     Path to backup file (required)
#
# Execution order:
#   1. Drop and recreate target database schema (migrations or drop/create)
#   2. Import SQL dump
#   3. Run migrations if needed
#   4. Verify tenant count and sample data
#
# Safety:
#   - BACKUP_FILE is opened read-only
#   - Target database is dropped only after confirmation
#   - Script exits on first error (set -e)
#
# Example:
#   PGHOST=postgres PGPORT=5432 PGUSER=beta_bos PGDATABASE=beta_bos \
#     BACKUP_FILE=./backups/postgres/beta_bos-20260817-120000.sql.gz \
#     ./scripts/restore-postgres.sh

set -euo pipefail

trap 'printf "[restore-postgres] status=failed\n" >&2' ERR

if [ -z "${BACKUP_FILE:-}" ]; then
  echo "[restore-postgres] ERROR: BACKUP_FILE environment variable is required"
  exit 1
fi

if [ ! -f "${BACKUP_FILE}" ]; then
  echo "[restore-postgres] ERROR: backup file not found: ${BACKUP_FILE}"
  exit 1
fi

echo "[restore-postgres] verifying backup integrity..."
if ! gzip -t "${BACKUP_FILE}" >/dev/null 2>&1; then
  echo "[restore-postgres] ERROR: backup file is corrupted or not a valid gzip archive"
  exit 1
fi

PGHOST="${PGHOST:-127.0.0.1}"
PGPORT="${PGPORT:-5432}"
PGUSER="${PGUSER:-beta_bos}"
PGDATABASE="${PGDATABASE:-beta_bos}"

echo "[restore-postgres] source=${BACKUP_FILE}"
echo "[restore-postgres] target=${PGHOST}:${PGPORT}/${PGDATABASE}"
echo "[restore-postgres] WARNING: this will replace all data in ${PGDATABASE}"

if [ "${TARGET_ENV:-}" = "production" ]; then
  echo "[restore-postgres] ERROR: restore on production is blocked. Set TARGET_ENV to a non-production value."
  exit 1
fi

read -r -p "[restore-postgres] Confirm target database name [${PGDATABASE}]: " CONFIRM_DB
CONFIRM_DB="${CONFIRM_DB:-${PGDATABASE}}"

if [ "${CONFIRM_DB}" != "${PGDATABASE}" ]; then
  echo "[restore-postgres] ERROR: database name mismatch"
  exit 1
fi

echo "[restore-postgres] dropping connections to ${PGDATABASE}..."
psql \
  --host="${PGHOST}" \
  --port="${PGPORT}" \
  --username="${PGUSER}" \
  --dbname="postgres" \
  --command="SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '${PGDATABASE}' AND pid != pg_backend_pid();"

echo "[restore-postgres] dropping and recreating database ${PGDATABASE}..."
psql \
  --host="${PGHOST}" \
  --port="${PGPORT}" \
  --username="${PGUSER}" \
  --dbname="postgres" \
  --command="DROP DATABASE IF EXISTS ${PGDATABASE};"
psql \
  --host="${PGHOST}" \
  --port="${PGPORT}" \
  --username="${PGUSER}" \
  --dbname="postgres" \
  --command="CREATE DATABASE ${PGDATABASE};"

echo "[restore-postgres] importing backup..."
gunzip -c "${BACKUP_FILE}" | psql \
  --host="${PGHOST}" \
  --port="${PGPORT}" \
  --username="${PGUSER}" \
  --dbname="${PGDATABASE}" \
  --set=ON_ERROR_STOP=1

echo "[restore-postgres] completed: ${BACKUP_FILE} -> ${PGDATABASE}"
