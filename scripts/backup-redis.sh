#!/usr/bin/env bash
# backup-redis.sh
#
# Non-destructive Redis backup script for Beta BOS.
# Creates an RDB snapshot of all Redis databases.
#
# Preconditions:
#   - redis-cli is installed and available in PATH
#   - Redis user has CONFIG and SAVE privileges
#   - Target directory exists and is writable
#
# Environment variables:
#   REDIS_HOST       Redis host (default: 127.0.0.1)
#   REDIS_PORT       Redis port (default: 6379)
#   REDIS_PASSWORD   Redis password (default: empty)
#   BACKUP_DIR       Target directory for backup files (default: ./backups/redis)
#   BACKUP_PREFIX    Filename prefix (default: beta_bos_redis)
#
# Output:
#   Binary RDB dump in BACKUP_DIR with timestamp
#
# Example:
#   REDIS_HOST=redis REDIS_PORT=6379 BACKUP_DIR=/backups/redis ./scripts/backup-redis.sh

set -euo pipefail

trap 'printf "[backup-redis] status=failed\n" >&2' ERR

REDIS_HOST="${REDIS_HOST:-127.0.0.1}"
REDIS_PORT="${REDIS_PORT:-6379}"
REDIS_PASSWORD="${REDIS_PASSWORD:-}"
BACKUP_DIR="${BACKUP_DIR:-./backups/redis}"
BACKUP_PREFIX="${BACKUP_PREFIX:-beta_bos_redis}"

REDIS_CLI_ARGS=(-h "${REDIS_HOST}" -p "${REDIS_PORT}")
if [ -n "${REDIS_PASSWORD}" ]; then
  export REDISCLI_AUTH="${REDIS_PASSWORD}"
fi

TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_FILE="${BACKUP_DIR}/${BACKUP_PREFIX}-${TIMESTAMP}.rdb"

mkdir -p "${BACKUP_DIR}"

echo "[backup-redis] target=${REDIS_HOST}:${REDIS_PORT}"

redis-cli "${REDIS_CLI_ARGS[@]}" BGSAVE

sleep 2

REDIS_DIR="${REDIS_DIR:-/data}"
if [ -f "${REDIS_DIR}/dump.rdb" ]; then
  cp "${REDIS_DIR}/dump.rdb" "${BACKUP_FILE}"
  echo "[backup-redis] completed: ${BACKUP_FILE}"
  echo "[backup-redis] size=$(du -h "${BACKUP_FILE}" | cut -f1)"
else
  echo "[backup-redis] ERROR: dump.rdb not found at ${REDIS_DIR}"
  exit 1
fi
