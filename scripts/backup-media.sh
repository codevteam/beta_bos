#!/usr/bin/env bash
# backup-media.sh
#
# Non-destructive media backup script for Beta BOS.
# Creates a tar.gz archive of storage directories.
#
# Preconditions:
#   - tar and gzip are available in PATH
#   - Source directories exist and are readable
#   - Target directory exists and is writable
#
# Environment variables:
#   MEDIA_SOURCE_DIR  Source directory (default: ./backend/storage)
#   BACKUP_DIR        Target directory for backup files (default: ./backups/media)
#   BACKUP_PREFIX     Filename prefix (default: beta_bos_media)
#
# Output:
#   Compressed tar.gz archive in BACKUP_DIR with timestamp
#
# Example:
#   MEDIA_SOURCE_DIR=./backend/storage BACKUP_DIR=/backups/media ./scripts/backup-media.sh

set -euo pipefail

trap 'printf "[backup-media] status=failed\n" >&2' ERR

MEDIA_SOURCE_DIR="${MEDIA_SOURCE_DIR:-./backend/storage}"
BACKUP_DIR="${BACKUP_DIR:-./backups/media}"
BACKUP_PREFIX="${BACKUP_PREFIX:-beta_bos_media}"

if [ ! -d "${MEDIA_SOURCE_DIR}" ]; then
  echo "[backup-media] ERROR: source directory not found: ${MEDIA_SOURCE_DIR}"
  exit 1
fi

TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_FILE="${BACKUP_DIR}/${BACKUP_PREFIX}-${TIMESTAMP}.tar.gz"

mkdir -p "${BACKUP_DIR}"

echo "[backup-media] source=${MEDIA_SOURCE_DIR}"
echo "[backup-media] output=${BACKUP_FILE}"

tar -czf "${BACKUP_FILE}" \
  --exclude='*.tmp' \
  --exclude='*.log' \
  -C "$(dirname "${MEDIA_SOURCE_DIR}")" \
  "$(basename "${MEDIA_SOURCE_DIR}")"

echo "[backup-media] completed: ${BACKUP_FILE}"
echo "[backup-media] size=$(du -h "${BACKUP_FILE}" | cut -f1)"
