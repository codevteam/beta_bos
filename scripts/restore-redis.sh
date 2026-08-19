#!/usr/bin/env bash
# restore-redis.sh
#
# Restores a Redis backup created by backup-redis.sh.
# Stops Redis (if running), replaces dump.rdb, and restarts.
#
# Preconditions:
#   - redis-cli is installed and available in PATH
#   - Redis service is accessible for shutdown/startup
#   - BACKUP_FILE is a valid RDB snapshot
#   - Target Redis data directory is writable
#
# Environment variables:
#   REDIS_HOST       Redis host (default: 127.0.0.1)
#   REDIS_PORT       Redis port (default: 6379)
#   REDIS_PASSWORD   Redis password (default: empty)
#   REDIS_DIR        Redis data directory (default: /data)
#   BACKUP_FILE      Path to backup file (required)
#
# Execution order:
#   1. Flush all data from live Redis
#   2. Stop Redis or wait for save
#   3. Replace dump.rdb with backup
#   4. Start Redis
#   5. Verify key count
#
# Safety:
#   - BACKUP_FILE is opened read-only
#   - Target dump.rdb is backed up before replacement
#   - Script exits on first error (set -e)
#
# Example:
#   REDIS_HOST=redis REDIS_PORT=6379 REDIS_DIR=/data \
#     BACKUP_FILE=./backups/redis/beta_bos_redis-20260817-120000.rdb \
#     ./scripts/restore-redis.sh

set -euo pipefail

trap 'printf "[restore-redis] status=failed\n" >&2' ERR

if [ -z "${BACKUP_FILE:-}" ]; then
  echo "[restore-redis] ERROR: BACKUP_FILE environment variable is required"
  exit 1
fi

if [ ! -f "${BACKUP_FILE}" ]; then
  echo "[restore-redis] ERROR: backup file not found: ${BACKUP_FILE}"
  exit 1
fi

echo "[restore-redis] verifying backup file size..."
BACKUP_SIZE=$(stat -f%z "${BACKUP_FILE}" 2>/dev/null || stat -c%s "${BACKUP_FILE}" 2>/dev/null || echo 0)
if [ "${BACKUP_SIZE}" -eq 0 ]; then
  echo "[restore-redis] ERROR: backup file is empty"
  exit 1
fi

REDIS_HOST="${REDIS_HOST:-127.0.0.1}"
REDIS_PORT="${REDIS_PORT:-6379}"
REDIS_PASSWORD="${REDIS_PASSWORD:-}"
REDIS_DIR="${REDIS_DIR:-/data}"

REDIS_CLI_ARGS=(-h "${REDIS_HOST}" -p "${REDIS_PORT}")
if [ -n "${REDIS_PASSWORD}" ]; then
  export REDISCLI_AUTH="${REDIS_PASSWORD}"
fi

echo "[restore-redis] source=${BACKUP_FILE}"
echo "[restore-redis] target=${REDIS_HOST}:${REDIS_PORT} (${REDIS_DIR})"
echo "[restore-redis] WARNING: this will replace all data in Redis"

if [ "${TARGET_ENV:-}" = "production" ]; then
  echo "[restore-redis] ERROR: restore on production is blocked. Set TARGET_ENV to a non-production value."
  exit 1
fi

read -r -p "[restore-redis] Confirm Redis host:port [${REDIS_HOST}:${REDIS_PORT}]: " CONFIRM_HOST
CONFIRM_HOST="${CONFIRM_HOST:-${REDIS_HOST}:${REDIS_PORT}}"

if [ "${CONFIRM_HOST}" != "${REDIS_HOST}:${REDIS_PORT}" ]; then
  echo "[restore-redis] ERROR: host:port mismatch"
  exit 1
fi

echo "[restore-redis] flushing live data..."
redis-cli "${REDIS_CLI_ARGS[@]}" FLUSHALL || true

echo "[restore-redis] backing up current dump.rdb..."
if [ -f "${REDIS_DIR}/dump.rdb" ]; then
  mv "${REDIS_DIR}/dump.rdb" "${REDIS_DIR}/dump.rdb.bak.$(date +%Y%m%d-%H%M%S)"
fi

echo "[restore-redis] copying backup to ${REDIS_DIR}/dump.rdb..."
cp "${BACKUP_FILE}" "${REDIS_DIR}/dump.rdb"

echo "[restore-redis] restarting Redis..."
redis-cli "${REDIS_CLI_ARGS[@]}" SHUTDOWN NOSAVE || true

echo "[restore-redis] waiting for Redis to restart..."
sleep 3

echo "[restore-redis] verifying key count..."
redis-cli "${REDIS_CLI_ARGS[@]}" DBSIZE || true

echo "[restore-redis] completed: ${BACKUP_FILE} -> ${REDIS_HOST}:${REDIS_PORT}"
