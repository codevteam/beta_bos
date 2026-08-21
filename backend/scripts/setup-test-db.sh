#!/bin/bash
# Setup the PostgreSQL test database for PHPUnit.
# Run from backend/ directory: bash scripts/setup-test-db.sh
#
# Environment variables (export or set before running):
#   DB_HOST       PostgreSQL host (default: 127.0.0.1)
#   DB_PORT       PostgreSQL port (default: 5432)
#   DB_USERNAME   PostgreSQL user (default: beta_bos)
#   DB_PASSWORD   PostgreSQL password (required, no default — will fail if unset)
#
# This script:
#   1. Enforces safety: DB_DATABASE must be beta_bos_test, APP_ENV must not be production
#   2. Creates beta_bos_test if it doesn't exist
#   3. Runs migrations against it
#   4. Reports the result

set -euo pipefail

# ── Safety checks ────────────────────────────────────────────────────────

# Must not run against production.
if [ "${APP_ENV:-}" = "production" ]; then
    echo "SAFETY: Refusing to run with APP_ENV=production."
    exit 1
fi

# Database name must be beta_bos_test — never allow beta_bos or arbitrary names.
TEST_DB="${DB_DATABASE:-beta_bos_test}"
if [ "${TEST_DB}" != "beta_bos_test" ]; then
    echo "SAFETY: DB_DATABASE must be beta_bos_test. Got: ${TEST_DB}"
    exit 1
fi

# ── Configuration ────────────────────────────────────────────────────────

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_USER="${DB_USERNAME:-beta_bos}"

# Password must be provided via environment — never hardcode.
if [ -z "${DB_PASSWORD:-}" ]; then
    echo "ERROR: DB_PASSWORD environment variable is required."
    echo "Export it before running: export DB_PASSWORD=<your-password>"
    exit 1
fi

export PGPASSWORD="${DB_PASSWORD}"

echo "Setting up test database: ${TEST_DB}"
echo "  Host: ${DB_HOST}:${DB_PORT}"
echo "  User: ${DB_USER}"

# ── Connectivity check ───────────────────────────────────────────────────

if ! psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -c "SELECT 1" > /dev/null 2>&1; then
    echo "ERROR: Cannot connect to PostgreSQL at ${DB_HOST}:${DB_PORT}"
    echo "Start Docker: docker compose -p beta-bos-core -f docker-compose.core.yml up -d postgres"
    exit 1
fi

# ── Create database if missing ──────────────────────────────────────────

DB_EXISTS=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -tAc \
    "SELECT 1 FROM pg_database WHERE datname='${TEST_DB}'" 2>/dev/null)

if [ "${DB_EXISTS}" != "1" ]; then
    echo "Creating database ${TEST_DB}..."
    psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres \
        -c "CREATE DATABASE ${TEST_DB} OWNER ${DB_USER}" > /dev/null
    echo "Database ${TEST_DB} created."
else
    echo "Database ${TEST_DB} already exists."
fi

# ── Run migrations ──────────────────────────────────────────────────────

echo "Running migrations against ${TEST_DB}..."
cd "$(dirname "$0")/.."
C:/php/php-8.4.24/php.exe -c ../.php/php.ini artisan migrate \
    --force --database=pgsql 2>&1

echo ""
echo "Test database ready: ${TEST_DB}"
echo "Run tests with:"
echo "  set DB_HOST=${DB_HOST}"
echo "  set DB_PORT=${DB_PORT}"
echo "  set DB_USERNAME=${DB_USER}"
echo "  set DB_PASSWORD=<your-password>"
echo "  C:\\php\\php-8.4.24\\php.exe -c ..\\.php\\php.ini vendor\\bin\\phpunit --configuration phpunit.pgsql.xml"
