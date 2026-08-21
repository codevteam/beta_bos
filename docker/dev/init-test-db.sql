-- Initialize test database for PHPUnit (idempotent).
-- Runs automatically on first PostgreSQL container start via docker-compose.
-- Does NOT touch the development database (beta_bos).

-- Guard: skip if the database already exists.
SELECT 'CREATE DATABASE beta_bos_test OWNER beta_bos'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'beta_bos_test')\gexec
