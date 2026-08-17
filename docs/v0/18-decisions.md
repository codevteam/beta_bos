# Decisions

This file records durable architectural decisions for Beta BOS.

## Identity

- `users` stores the base user record.
- `user_identities` stores platform, store staff, and customer identities.
- `identity_key` is deterministic and unique.
- Platform identities are global.
- Tenant identities are tenant-scoped.

## Store onboarding

- Store registration happens in `apps/site`.
- Store registration returns `slug + api_key`.
- Store recovery can rotate a new `api_key` after security verification.

## Staff onboarding

- Store staff onboarding happens in `apps/store-admin`.
- Staff registration must support self-register and invitation/approval flows.

## Customer onboarding

- Customer onboarding happens in `apps/storefront`.

## Notifications

- MVP channels are email and in-app.
- Notifications must be tenant-aware.

## API docs

- Swagger/OpenAPI is the preferred public API documentation strategy.
- `apps/site` exposes the public docs entry point.

