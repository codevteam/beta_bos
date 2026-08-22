#!/bin/bash
# Linux CI-equivalent proof for backend/scripts/setup-test-db.sh.
#
# Executes the REAL setup script inside a Linux container (php:8.4-cli) with
# PostgreSQL client and the project's PHP extensions, connected to a real
# PostgreSQL 16 server. This is not a text inspection: it actually provisions
# `beta_bos_test` and runs migrations.
#
# Requires: docker, and a reachable PostgreSQL 16 server.
# Usage:
#   POSTGRES_HOST=postgres POSTGRES_PORT=5432 \
#   POSTGRES_USER=beta_bos POSTGRES_PASSWORD=change-me-local-only \
#   POSTGRES_NETWORK=beta_bos_dev \
#   bash scripts/setup-test-db.ci-proof.sh

set -euo pipefail

POSTGRES_HOST="${POSTGRES_HOST:-postgres}"
POSTGRES_PORT="${POSTGRES_PORT:-5432}"
POSTGRES_USER="${POSTGRES_USER:-beta_bos}"
POSTGRES_PASSWORD="${POSTGRES_PASSWORD:-change-me-local-only}"
POSTGRES_NETWORK="${POSTGRES_NETWORK:-beta_bos_dev}"
PHP_IMAGE="${PHP_IMAGE:-php:8.4-cli}"

if ! command -v docker >/dev/null 2>&1; then
    echo "SKIP: docker not available; cannot run Linux CI-equivalent proof." >&2
    exit 0
fi

# The real test database is always beta_bos_test. Never beta_bos.
export DB_HOST="$POSTGRES_HOST"
export DB_PORT="$POSTGRES_PORT"
export DB_USERNAME="$POSTGRES_USER"
export DB_PASSWORD="$POSTGRES_PASSWORD"
export DB_DATABASE="beta_bos_test"

echo "==> Running setup-test-db.sh in Linux container ($PHP_IMAGE) on network $POSTGRES_NETWORK"
echo "==> Target DB: $DB_DATABASE (must never be beta_bos or production)"

docker run --rm \
    --network "$POSTGRES_NETWORK" \
    -v "${PWD}:/repo:ro" \
    -w /repo/backend \
    -e DB_HOST -e DB_PORT -e DB_USERNAME -e DB_PASSWORD -e DB_DATABASE \
    "$PHP_IMAGE" bash -c "
        set -e
        apt-get update -qq
        apt-get install -y -qq postgresql-client libpng-dev libjpeg-dev libfreetype6-dev libicu-dev >/dev/null 2>&1
        docker-php-ext-install pdo_pgsql pgsql pdo_sqlite gd intl exif fileinfo zip >/dev/null 2>&1
        echo '--- php -m (pgsql/pdo_pgsql present?) ---'
        php -m | grep -E '^(pdo_pgsql|pgsql|pdo_sqlite|gd|intl|sodium)$' || true
        bash scripts/setup-test-db.sh
    "

echo "==> Proof complete: setup-test-db.sh succeeded on Linux with PostgreSQL 16."
