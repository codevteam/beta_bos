-- Initialize test database for PHPUnit.
-- This script runs automatically when the PostgreSQL container starts
-- for the first time (via docker-compose volume mount).
-- It does NOT touch the production or development database.

CREATE DATABASE beta_bos_test
    OWNER = beta_bos
    ENCODING = 'UTF8'
    LC_COLLATE = 'en_US.utf8'
    LC_CTYPE = 'en_US.utf8'
    TEMPLATE = template0;
