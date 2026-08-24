# Beta BOS Development Environments

The development environment uses two compose projects:

- `docker-compose.core.yml`: shared edge, API, site, platform admin, PostgreSQL and Redis.
- `docker-compose.store1.yml`: independent store gateway, storefront, store admin and media bridge.

The gateway is the only public entry point. It does not create a second API.
Requests under `/api` on a store domain are proxied to the same `api` service and
the original store host is preserved for tenant resolution.

Add these entries to the Windows hosts file as administrator:

```text
127.0.0.1 beta-bos.test api.beta-bos.test admin.beta-bos.test
127.0.0.1 store1.test panel.store1.test media.store1.test
```

## Test database policy

PostgreSQL 16 is the application runtime and the **only** accepted backend test
database. SQLite is **not** a supported backend test database and is retired as
a test path.

The mandatory test database is `beta_bos_test`. It is a separate, resettable
PostgreSQL database with its own credentials. Never point tests at the
development database `beta_bos` or at production.

Official test command (PostgreSQL):

```bash
cd backend
bash scripts/setup-test-db.sh                 # provisions beta_bos_test safely
php artisan test --configuration phpunit.pgsql.xml
```

`backend/phpunit.xml` is the default PHPUnit config and now also targets
PostgreSQL `beta_bos_test`; `backend/phpunit.pgsql.xml` is the explicit,
canonical CI/test config. Both are guarded by `tests/TestCase.php` (fail-closed:
refuses non-pgsql, non-`beta_bos_test`, or `APP_ENV=production`) and by
`scripts/setup-test-db.sh` (refuses `beta_bos` and production).

The PostgreSQL suite is production-like proof. The former SQLite path is a
retired legacy path and is no longer an active blocker. See
`tasks/t524-sqlite-transaction-fix.md`.

Start core first, then store1:

```powershell
$env:STORE1_MEDIA_BRIDGE_SECRET = 'local-store1-bridge-secret-32-chars'
docker compose -p beta-bos-core -f docker-compose.core.yml up -d --build
docker compose -p beta-bos-store1 -f docker-compose.store1.yml up -d --build
```

The core gateway is the shared local edge on port 80. It routes the independent
store gateway for `store1.test`, `panel.store1.test`, and `media.store1.test`.
The store gateway routes `/api` and `/sanctum` to the central API and preserves
the store Host header for tenant resolution.

Stop without deleting volumes:

```powershell
docker compose -p beta-bos-store1 -f docker-compose.store1.yml down
docker compose -p beta-bos-core -f docker-compose.core.yml down
```

`down` preserves volumes. Do not use `down -v` or `docker volume prune` for this
environment. PostgreSQL, Redis and media volumes contain development data and
are not disposable by default.

## PostgreSQL Access (Navicat / DBeaver)

The PostgreSQL container exposes port **5432** on the host for local tools.

| Field | Value |
|---|---|
| Host | `127.0.0.1` |
| Port | `5432` |
| Database | `beta_bos` |
| Username | `beta_bos` |
| Password | `change-me-local-only` |

> **Note:** Use `127.0.0.1` (not `localhost`) for Windows tools like Navicat.
> The hostname `postgres` only works from other containers on the Docker network.
> Laravel inside the `api` container uses `DB_HOST=postgres` with no host port mapping.

Redis access uses host `127.0.0.1`, port `6379`. The PostgreSQL, Redis, and
media volumes contain persistent development data. `docker compose down`
preserves volumes. Never use `docker compose down -v` or `docker volume prune`
without explicit owner approval.
