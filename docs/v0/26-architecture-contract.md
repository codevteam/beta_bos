# Architecture Contract

This document is the source of truth for the current implementation architecture.

## Workspaces

1. `backend` for API, tenant resolution, auth, identity, notifications, files, audit, and business logic.
2. `apps/site` for the public marketing and onboarding SPA.
3. `apps/platform-admin` for platform administration.
4. `apps/store-admin` for store administration and staff onboarding.
5. `apps/storefront` for customer-facing commerce.

## Core rules

- Backend is API-only.
- UI layers only consume API contracts.
- Deployment may be same-domain, but the contract remains API-only.
- Each app has independent build and release boundaries.
- `tenant_id` is never trusted from client input.

## Auth model

- App auth uses `slug + x-store-api-key`.
- User auth uses session auth.
- Store registration happens in `apps/site`.
- Staff registration happens in `apps/store-admin`.
- Customer registration happens in `apps/storefront`.
- User-centric routes require the relevant app bootstrap plus session auth.

## Identity model

- `users` stores the base user record.
- `user_identities` stores platform, tenant staff, and customer identities.
- `identity_key` is deterministic and unique.
- Platform identities are global.
- Tenant staff and customer identities are tenant-scoped.

## Store setup

- `site` stores `slug` and `api_key` locally.
- `store-admin` stores `slug` and `api_key` locally for bootstrap.
- `store/info` is the first bootstrap request for app flows that need store context.
- Store registration returns `slug + api_key`.

## API rules

- Public storefront endpoints do not require `api_key`.
- Store-admin, customer, and private-media endpoints require store app auth when applicable.
- Backend validates that the api key belongs to the tenant identified by the bootstrap contract.
- `X-Tenant-Host` may carry app context, but tenant trust remains server-side.

## Notifications

- MVP channels: email and in-app.
- Notification history and delivery status must be tenant-aware.
- Notification management belongs in the product architecture from day one.

## API docs

- Swagger/OpenAPI is the preferred public API documentation strategy.
- `apps/site` must expose a public documentation entry point.

## Localization

- Backend returns `code`, `params`, and `request_id`.
- Frontend translates.
- No hardcoded Persian copy in forms, labels, placeholders, or validation hints.

## Verification

- Every write endpoint needs happy path, security test, and edge case.
- Audited writes need failure atomicity.
- Every accepted stage should be reflected in docs and prompts.
