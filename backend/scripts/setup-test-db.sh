#!/bin/bash
# Setup the PostgreSQL test database for PHPUnit.
# Run from backend/ directory: bash scripts/setup-test-db.sh
#
# Environment variables (export or set before running):
#   DB_HOST       PostgreSQL host (default: 127.0.0.1)
#   DB_PORT       PostgreSQL port (default: 5432)
#   DB_USERNAME   PostgreSQL user (default: beta_bos)
#   DB_PASSWORD   PostgreSQL password (REQUIRED — no default)
#
# This script:
#   1. Enforces safety: DB_DATABASE must be beta_bos_test, APP_ENV must not be production
#   2. Creates beta_bos_test if it doesn't exist
#   3. Exports all DB variables so Laravel resolves them (not .env)
#   4. Runs migrations against beta_bos_test
#   5. Verifies via PostgreSQL that the migration targeted the correct database
#   6. Verifies beta_bos was NOT touched

set -euo pipefail

# ── Locate PHP binary (portable: Linux runner, macOS, Windows Git Bash) ──
#
# Resolution order:
#   1. Explicit $PHP_BIN (configurable for any environment).
#   2. `php` on PATH (GitHub Actions Linux runner, local Linux/macOS).
#   3. Common Windows dev locations (C:/... and /mnt/c/... mount styles).
#
# Every candidate is VERIFIED by actually executing it (`php -v`). This works on
# CI Linux (php on PATH), on real Windows Git Bash (C:/php/...), and safely
# rejects a Windows .exe that cannot run under a Linux shell (e.g. WSL without
# binfmt) instead of selecting a broken binary.

PHP_BIN="${PHP_BIN:-}"
if [ -z "$PHP_BIN" ]; then
    _candidates=()
    if command -v php >/dev/null 2>&1; then
        _candidates+=("$(command -v php)")
    fi
    _candidates+=(
        "C:/php/php-8.4.24/php.exe"
        "/mnt/c/php/php-8.4.24/php.exe"
    )
    PHP_BIN=""
    for _c in "${_candidates[@]}"; do
        if [ -n "$_c" ] && "$_c" -v >/dev/null 2>&1; then
            PHP_BIN="$_c"
            break
        fi
    done
    if [ -z "$PHP_BIN" ]; then
        echo "ERROR: PHP binary not found on PATH or at C:/php/php-8.4.24/php.exe." >&2
        echo "Install PHP 8.4 or set PHP_BIN to the php executable." >&2
        exit 1
    fi
fi

# Fail clearly if the resolved PHP binary cannot run.
if ! "$PHP_BIN" -v >/dev/null 2>&1; then
    echo "ERROR: Resolved PHP binary is not executable: $PHP_BIN" >&2
    exit 1
fi

# PHP ini: use the project ini when present, otherwise rely on PHP defaults.
# This keeps the script working in minimal CI containers that lack the file.
PHP_INI="${PHP_INI:-../.php/php.ini}"
if [ -n "$PHP_INI" ] && [ ! -r "$PHP_INI" ]; then
    PHP_INI=""
fi

# Build the php invocation so it optionally applies the project ini.
php_cmd() {
    if [ -n "$PHP_INI" ]; then
        "$PHP_BIN" -c "$PHP_INI" "$@"
    else
        "$PHP_BIN" "$@"
    fi
}

# ── Safety checks ───────────────────────────────────────────────────────

# Must not run against production.
if [ "${APP_ENV:-}" = "production" ]; then
    echo "SAFETY: Refusing to run with APP_ENV=production."
    exit 1
fi

# Database name must be beta_bos_test — never allow beta_bos or arbitrary names.
TEST_DB="${DB_DATABASE:-beta_bos_test}"
if [ "$TEST_DB" != "beta_bos_test" ]; then
    echo "SAFETY: DB_DATABASE must be beta_bos_test. Got: $TEST_DB"
    exit 1
fi

# ── Configuration ───────────────────────────────────────────────────────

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

# PostgreSQL client must be available to provision the database.
if ! command -v psql >/dev/null 2>&1; then
    echo "ERROR: psql (PostgreSQL client) not found on PATH." >&2
    echo "Install it (e.g. 'sudo apt-get install -y postgresql-client') before running this script." >&2
    exit 1
fi

echo "Setting up test database: ${TEST_DB}"
echo "  Host: ${DB_HOST}:${DB_PORT}"
echo "  User: ${DB_USER}"
echo "  (password not shown)"

# ── Connectivity check ──────────────────────────────────────────────────

if ! psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres \
    -c "SELECT 1" > /dev/null 2>&1; then
    echo "ERROR: Cannot connect to PostgreSQL at ${DB_HOST}:${DB_PORT}"
    echo "Start Docker: docker compose -p beta-bos-core -f docker-compose.core.yml up -d postgres"
    exit 1
fi

# ── Create database if missing ──────────────────────────────────────────

DB_EXISTS=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -tAc \
    "SELECT 1 FROM pg_database WHERE datname='${TEST_DB}'" 2>/dev/null)

if [ "$DB_EXISTS" != "1" ]; then
    echo "Creating database ${TEST_DB}..."
    psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres \
        -c "CREATE DATABASE ${TEST_DB} OWNER ${DB_USER}" > /dev/null
    echo "Database ${TEST_DB} created."
else
    echo "Database ${TEST_DB} already exists."
fi

# ── Verify beta_bos still exists and was not touched ────────────────────

DEV_DB_EXISTS=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -tAc \
    "SELECT 1 FROM pg_database WHERE datname='beta_bos'" 2>/dev/null)

if [ "$DEV_DB_EXISTS" != "1" ]; then
    echo "WARNING: Development database beta_bos does not exist."
fi

# Count existing tables in beta_bos BEFORE migration (to compare after)
DEV_TABLE_COUNT=0
if [ "$DEV_DB_EXISTS" = "1" ]; then
    DEV_TABLE_COUNT=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d beta_bos -tAc \
        "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'" 2>/dev/null || echo "0")
fi

# ── Export all database variables for Laravel ────────────────────────────
# Laravel reads config/database.php which resolves from env.
# We MUST export these so artisan migrate uses beta_bos_test, not .env's beta_bos.

export APP_ENV=testing
export DB_CONNECTION=pgsql
export DB_HOST="${DB_HOST}"
export DB_PORT="${DB_PORT}"
export DB_DATABASE="${TEST_DB}"
export DB_USERNAME="${DB_USER}"
export DB_PASSWORD="${DB_PASSWORD}"

# ── Pre-migration verification ──────────────────────────────────────────

PRE_MIGRATION_DB=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d "${TEST_DB}" -tAc \
    "SELECT current_database()" 2>/dev/null)

if [ "$PRE_MIGRATION_DB" != "${TEST_DB}" ]; then
    echo "ERROR: Pre-migration check failed. Connected to: ${PRE_MIGRATION_DB}"
    exit 1
fi

# ── Run migrations ──────────────────────────────────────────────────────

echo "Running migrations against ${TEST_DB}..."
cd "$(dirname "$0")/.."

php_cmd artisan migrate \
    --force --database=pgsql 2>&1

# ── Post-migration verification ─────────────────────────────────────────

# 1. Verify the test database still exists and was the target
POST_DB=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d "${TEST_DB}" -tAc \
    "SELECT current_database()" 2>/dev/null)

if [ "$POST_DB" != "${TEST_DB}" ]; then
    echo "ERROR: Post-migration verification failed. Database is: ${POST_DB}"
    exit 1
fi

# 2. Verify migrations table exists in beta_bos_test
HAS_MIGRATIONS=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d "${TEST_DB}" -tAc \
    "SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'migrations'" 2>/dev/null)

if [ "$HAS_MIGRATIONS" != "1" ]; then
    echo "ERROR: migrations table not found in ${TEST_DB}. Migration may have failed."
    exit 1
fi

MIGRATION_COUNT=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d "${TEST_DB}" -tAc \
    "SELECT count(*) FROM public.migrations" 2>/dev/null)

# 3. Verify beta_bos was NOT touched
if [ "$DEV_DB_EXISTS" = "1" ]; then
    POST_DEV_TABLE_COUNT=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d beta_bos -tAc \
        "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'" 2>/dev/null || echo "0")

    if [ "$POST_DEV_TABLE_COUNT" != "$DEV_TABLE_COUNT" ]; then
        echo "ERROR: beta_bos was modified during setup! Before: ${DEV_TABLE_COUNT} tables, After: ${POST_DEV_TABLE_COUNT}"
        exit 1
    fi
fi

echo ""
echo "Test database ready: ${TEST_DB}"
echo "  Migrations applied: ${MIGRATION_COUNT}"
echo "  Driver: pgsql"
echo "  Environment: testing"
echo "  beta_bos: not modified"
echo ""
echo "Run tests with (official PostgreSQL path):"
echo "  php artisan test --configuration phpunit.pgsql.xml"

unset PGPASSWORD
