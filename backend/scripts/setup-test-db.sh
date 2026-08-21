#!/bin/bash
# Setup the PostgreSQL test database for PHPUnit.
# Run from backend/ directory: bash scripts/setup-test-db.sh
#
# Requirements:
#   - PostgreSQL running on 127.0.0.1:5432 (docker-compose.core.yml)
#   - pdo_pgsql PHP extension installed
#
# This script:
#   1. Creates beta_bos_test database if it doesn't exist
#   2. Runs migrations against it
#   3. Reports the result

set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_USER="${DB_USER:-beta_bos}"
DB_PASS="${DB_PASS:-change-me-local-only}"
TEST_DB="beta_bos_test"

echo "Setting up test database: ${TEST_DB}"

# Check PostgreSQL connectivity.
export PGPASSWORD="${DB_PASS}"
if ! psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -c "SELECT 1" > /dev/null 2>&1; then
    echo "ERROR: Cannot connect to PostgreSQL at ${DB_HOST}:${DB_PORT}"
    echo "Start Docker: docker compose -p beta-bos-core -f docker-compose.core.yml up -d postgres"
    exit 1
fi

# Create test database if it doesn't exist.
DB_EXISTS=$(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='${TEST_DB}'" 2>/dev/null)
if [ "${DB_EXISTS}" != "1" ]; then
    echo "Creating database ${TEST_DB}..."
    psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d postgres -c "CREATE DATABASE ${TEST_DB} OWNER ${DB_USER}" > /dev/null
    echo "Database ${TEST_DB} created."
else
    echo "Database ${TEST_DB} already exists."
fi

# Run migrations.
echo "Running migrations..."
cd "$(dirname "$0")/.."
C:/php/php-8.4.24/php.exe -c ../.php/php.ini artisan migrate --force --database=pgsql 2>&1

echo ""
echo "Test database ready: ${TEST_DB}"
echo "Run tests with: C:\\php\\php-8.4.24\\php.exe -c ..\\.php\\php.ini vendor\\bin\\phpunit --configuration phpunit.pgsql.xml"
