# Beta BOS

Beta BOS is a multi-tenant commerce OS for small businesses.

## Current Workspace Layout

- `backend` - API, tenant resolution, auth, identity, notifications, media, audit, and business logic
- `apps/site` - public marketing SPA, store registration, store recovery, public docs entry point
- `apps/platform-admin` - platform administration
- `apps/store-admin` - store management and staff onboarding
- `apps/storefront` - customer-facing commerce SPA

## Core Principles

- Backend is API-only.
- UI layers consume API contracts only.
- `tenant_id` must never be trusted from client input.
- Store registration happens in `apps/site`.
- Staff registration and approval happen in `apps/store-admin`.
- Customer registration happens in `apps/storefront`.
- Public API docs should be reachable from `apps/site`.

## Key Decisions

- Store bootstrap uses `slug + x-store-api-key`.
- Store registration returns `slug + api_key`.
- Store staff identities are tenant-scoped.
- Platform identities are global.
- Identity storage should use `user_identities` plus deterministic `identity_key`.
- Notifications must support email and in-app delivery in MVP.
- Swagger/OpenAPI is the preferred API documentation strategy.

## Documentation Index

- [Vision](docs/00-vision.md)
- [MVP](docs/03-mvp.md)
- [Architecture Contract](docs/26-architecture-contract.md)
- [MVP Handoff](docs/22-mvp-handoff.md)
- [Decisions](docs/18-decisions.md)
- [Security Checklist](docs/31-security-checklist.md)
- [App Auth Bootstrap Plan](docs/32-app-auth-bootstrap-plan.md)

