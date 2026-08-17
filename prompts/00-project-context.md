# Project Context - Beta BOS

## What we are building

Beta BOS is a multi-tenant Commerce OS for small Iranian businesses selling physical goods.

## Current app layout

- `backend` for API, tenancy, auth, identity, notifications, media, audit, and business logic
- `apps/site` for public onboarding, store registration, recovery, and docs
- `apps/platform-admin` for platform administration
- `apps/store-admin` for store administration and staff onboarding
- `apps/storefront` for customer commerce

## Current execution priority

The core commerce, catalog, and checkout work are already accepted.
Current work now focuses on onboarding, identity, notifications, public docs, and pilot hardening.

1. Harden observability, runbooks, backup/restore, security, and release readiness.
2. Finish onboarding and bootstrap contracts across `site`, `store-admin`, and `storefront`.
3. Keep new product ideas outside MVP unless explicitly promoted.

## Auth model

- App auth = API access.
- User auth = session access.
- Store app auth uses `slug + x-store-api-key`.
- Store registration happens in `apps/site`.
- Staff registration happens in `apps/store-admin`.
- Customer registration happens in `apps/storefront`.
- `store/info` is the bootstrap entry point for store-aware apps.
- `setup` must capture `slug` and `api_key` and persist them locally.
- `/me` must only run after bootstrap when a session is expected.

## Identity model

- `users` stores the base record.
- `user_identities` stores platform, store staff, and customer identities.
- `identity_key` is deterministic and unique.
- Platform identities are global.
- Store staff and customer identities are tenant-scoped.
- `tenant_id` is never trusted from user input.

## Notifications

- MVP notification channels are email and in-app.
- Notifications must be tenant-aware.
- Notification templates and delivery records should be manageable.

## Docs

- Swagger/OpenAPI is the preferred public API documentation strategy.
- `apps/site` is the public entry point for docs.

## Hard rules

1. `tenant_id` is never trusted from user input.
2. Tenant-owned models use `BelongsToTenant`.
3. Sensitive write operations are audit-logged and redacted.
4. Payment and order flows must be idempotent, audit-friendly, and testable.
5. Future ideas are not implementation tasks.

## Workflow contract

- Before writing code: read the current module, schema, and tests.
- For every write endpoint: happy path, security test, and edge case.
- For every audited write: prove failure atomicity.
- Update `docs/18-decisions.md` with any new durable decisions.
- After focused tests, run the full suite and formatter.

## Stack

- PHP 8.4.24
- Laravel 12
- PostgreSQL 16
- Redis 7
- Vue 3 + TypeScript + Vite
- PHPUnit and Pint
