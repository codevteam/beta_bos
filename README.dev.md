# Beta BOS Development Environments

The development environment uses two compose projects:

- `docker-compose.core.yml`: gateway, API, site, platform admin, PostgreSQL and Redis.
- `docker-compose.store1.yml`: the first store storefront, store admin and media bridge.

The gateway is the only public entry point. It does not create a second API.
Requests under `/api` on a store domain are proxied to the same `api` service and
the original store host is preserved for tenant resolution.

Add these entries to the Windows hosts file as administrator:

```text
127.0.0.1 beta-bos.test api.beta-bos.test admin.beta-bos.test
127.0.0.1 store-1.beta-bos.test panel.store-1.beta-bos.test
```

## Test database policy

The application runtime uses PostgreSQL 16. PHPUnit currently forces SQLite
in-memory in `backend/phpunit.xml`; this is a test-only setting and is not the
application database.

The target test setup is a separate PostgreSQL database such as
`beta_bos_test`. Never point tests at the development database `beta_bos` or
production. Use separate credentials and allow the test database to be reset.

Until this setup is implemented, the full backend suite is not production-like
proof. See `tasks/t524-sqlite-transaction-fix.md` and `tasks/plan.md`.

Start core first, then store1:

```powershell
$env:STORE1_MEDIA_BRIDGE_SECRET = 'local-store1-bridge-secret-32-chars'
docker compose -p beta-bos-core -f docker-compose.core.yml up -d --build
docker compose -p beta-bos-store1 -f docker-compose.store1.yml up -d --build
```

Stop without deleting volumes:

```powershell
docker compose -p beta-bos-store1 -f docker-compose.store1.yml down
docker compose -p beta-bos-core -f docker-compose.core.yml down
```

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
