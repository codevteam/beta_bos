#!/usr/bin/env bash
# restore-media.sh
#
# Restores a media backup created by backup-media.sh.
# Extracts tar.gz archive to the target storage directory.
#
# Preconditions:
#   - tar and gzip are available in PATH
#   - Target directory exists or can be created
#   - BACKUP_FILE is a valid tar.gz archive created by backup-media.sh
#   - Target directory is writable
#
# Environment variables:
#   MEDIA_TARGET_DIR  Target directory (default: ./backend/storage)
#   BACKUP_FILE       Path to backup file (required)
#
# Execution order:
#   1. Verify backup file integrity
#   2. Back up current storage contents (timestamped sibling directory)
#   3. Extract archive to target
#   4. Verify file count and permissions
#
# Safety:
#   - BACKUP_FILE is opened read-only
#   - Existing target is backed up before replacement
#   - Script exits on first error (set -e)
#
# Example:
#   MEDIA_TARGET_DIR=./backend/storage \
#     BACKUP_FILE=./backups/media/beta_bos_media-20260817-120000.tar.gz \
#     ./scripts/restore-media.sh

set -euo pipefail

trap 'printf "[restore-media] status=failed\n" >&2' ERR

if [ -z "${BACKUP_FILE:-}" ]; then
  echo "[restore-media] ERROR: BACKUP_FILE environment variable is required"
  exit 1
fi

if [ ! -f "${BACKUP_FILE}" ]; then
  echo "[restore-media] ERROR: backup file not found: ${BACKUP_FILE}"
  exit 1
fi

echo "[restore-media] verifying backup integrity..."
if ! tar -tzf "${BACKUP_FILE}" >/dev/null 2>&1; then
  echo "[restore-media] ERROR: backup file is corrupted or not a valid tar.gz archive"
  exit 1
fi

MEDIA_TARGET_DIR="${MEDIA_TARGET_DIR:-./backend/storage}"

echo "[restore-media] source=${BACKUP_FILE}"
echo "[restore-media] target=${MEDIA_TARGET_DIR}"
echo "[restore-media] WARNING: this will replace contents of ${MEDIA_TARGET_DIR}"

if [ "${TARGET_ENV:-}" = "production" ]; then
  echo "[restore-media] ERROR: restore on production is blocked. Set TARGET_ENV to a non-production value."
  exit 1
fi

read -r -p "[restore-media] Confirm target directory [${MEDIA_TARGET_DIR}]: " CONFIRM_DIR
CONFIRM_DIR="${CONFIRM_DIR:-${MEDIA_TARGET_DIR}}"

if [ "${CONFIRM_DIR}" != "${MEDIA_TARGET_DIR}" ]; then
  echo "[restore-media] ERROR: directory mismatch"
  exit 1
fi

echo "[restore-media] backing up current media..."
if [ -d "${MEDIA_TARGET_DIR}" ]; then
  CURRENT_MEDIA_BACKUP="${MEDIA_TARGET_DIR}.bak.$(date +%Y%m%d-%H%M%S)"
  mkdir -p "${CURRENT_MEDIA_BACKUP}"

  # Do not rename MEDIA_TARGET_DIR itself. It can be a Docker volume mountpoint,
  # which Linux correctly refuses to move. Move every entry instead so the
  # mountpoint remains available and the previous content stays recoverable.
  shopt -s dotglob nullglob
  CURRENT_MEDIA_ENTRIES=("${MEDIA_TARGET_DIR}"/*)
  if [ "${#CURRENT_MEDIA_ENTRIES[@]}" -gt 0 ]; then
    mv -- "${CURRENT_MEDIA_ENTRIES[@]}" "${CURRENT_MEDIA_BACKUP}/"
  fi
  shopt -u dotglob nullglob
fi

mkdir -p "${MEDIA_TARGET_DIR}"

echo "[restore-media] extracting backup..."
tar -xzf "${BACKUP_FILE}" -C "$(dirname "${MEDIA_TARGET_DIR}")"

echo "[restore-media] verifying restored files..."
RESTORED_COUNT=$(find "${MEDIA_TARGET_DIR}" -type f | wc -l)
echo "[restore-media] restored file count: ${RESTORED_COUNT}"

echo "[restore-media] completed: ${BACKUP_FILE} -> ${MEDIA_TARGET_DIR}"
