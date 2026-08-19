#!/usr/bin/env bash
# backup-postgres.sh
#
# Non-destructive PostgreSQL backup script for Beta BOS.
# Creates a compressed SQL dump of the tenant database.
#
# Preconditions:
#   - pg_dump is installed and available in PATH
#   - Database user has CONNECT and SELECT privileges on all tenant tables
#   - Target directory exists and is writable
#
# Environment variables:
#   PGHOST          PostgreSQL host (default: 127.0.0.1)
#   PGPORT          PostgreSQL port (default: 5432)
#   PGUSER          PostgreSQL user (default: beta_bos)
#   PGDATABASE      PostgreSQL database name (default: beta_bos)
#   BACKUP_DIR      Target directory for backup files (default: ./backups/postgres)
#   BACKUP_PREFIX   Filename prefix (default: beta_bos)
#
# Output:
#   Compressed SQL dump in BACKUP_DIR with timestamp
#
# Example:
#   PGHOST=postgres PGPORT=5432 PGUSER=beta_bos PGDATABASE=beta_bos \
#     BACKUP_DIR=/backups/postgres ./scripts/backup-postgres.sh

set -euo pipefail

trap 'printf "[backup-postgres] status=failed\n" >&2' ERR

PGHOST="${PGHOST:-127.0.0.1}"
PGPORT="${PGPORT:-5432}"
PGUSER="${PGUSER:-beta_bos}"
PGDATABASE="${PGDATABASE:-beta_bos}"
BACKUP_DIR="${BACKUP_DIR:-./backups/postgres}"
BACKUP_PREFIX="${BACKUP_PREFIX:-beta_bos}"

TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_FILE="${BACKUP_DIR}/${BACKUP_PREFIX}-${TIMESTAMP}.sql.gz"

mkdir -p "${BACKUP_DIR}"

echo "[backup-postgres] target=${PGHOST}:${PGPORT}/${PGDATABASE}"
echo "[backup-postgres] output=${BACKUP_FILE}"

pg_dump \
  --host="${PGHOST}" \
  --port="${PGPORT}" \
  --username="${PGUSER}" \
  --dbname="${PGDATABASE}" \
  --format=plain \
  --no-owner \
  --no-acl \
  --verbose \
  | gzip > "${BACKUP_FILE}"

echo "[backup-postgres] completed: ${BACKUP_FILE}"
echo "[backup-postgres] size=$(du -h "${BACKUP_FILE}" | cut -f1)"
