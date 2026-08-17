# MVP Handoff

## Current status

The backend, catalog, media, auth separation, localization contract, validation duality, media lifecycle, page error collection, checkout/order/payment, and core hardening work are already accepted.

The current active focus is operational hardening and architecture cleanup around onboarding, notifications, identity, and public docs.

## Current architecture

- `backend` is API-only.
- `apps/site` is the public marketing and onboarding SPA.
- `apps/platform-admin` is the platform admin app.
- `apps/store-admin` is the store admin app.
- `apps/storefront` is the public customer commerce app.

## App and auth model

- Store registration happens in `apps/site`.
- Store staff registration and approval happen in `apps/store-admin`.
- Customer registration happens in `apps/storefront`.
- Store bootstrap uses `slug + api_key`.
- User auth is session-based.
- `store/info` is the bootstrap entry point for store-aware apps.

## Identity model

- `users` stores the base user record.
- `user_identities` stores platform, store staff, and customer identities.
- `identity_key` is deterministic and unique.
- Platform identities are global.
- Tenant identities are tenant-scoped.

## Acceptance reminders

- Each write path needs happy path, isolation, and edge-case tests.
- Audited writes must prove failure atomicity.
- Sensitive data must never appear in logs, responses, or frontend bundles.
- Public docs should remain reachable from `apps/site`.

## Next execution phases

### Phase 10 - Public Site and Store Onboarding

- Deliver `apps/site` as the public first-party SPA.
- Move store registration and store recovery there.
- Publish public docs and Swagger UI from the site.

### Phase 11 - Identity Model

- Introduce `user_identities`.
- Enforce deterministic `identity_key` rules.
- Keep platform identities global and store/customer identities tenant-scoped.

### Phase 12 - Notifications

- Add tenant-aware email and in-app notifications.
- Track templates, delivery records, and preferences.

### Phase 13 - API Docs

- Publish the public Swagger/OpenAPI UI from `apps/site`.
- Keep examples and contract docs aligned with backend behavior.

### Phase 14 - Hardening and Release Readiness

- Finish observability, runbooks, backup/restore, security checklist, and release readiness.
