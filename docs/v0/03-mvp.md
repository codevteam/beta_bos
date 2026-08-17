# MVP

## Goal

Beta BOS MVP helps small businesses launch a public store, onboard the store owner, manage staff, and serve customers with a clear tenant-aware architecture.

## In Scope

- `apps/site` for public marketing, store registration, store recovery, and public docs entry point
- `apps/platform-admin` for platform operations
- `apps/store-admin` for store management and staff onboarding
- `apps/storefront` for customer commerce
- backend API for auth, tenancy, identity, notifications, media, orders, and audit

## MVP Rules

- Store registration happens in `apps/site` and returns `slug + api_key`.
- Staff registration happens in `apps/store-admin` and supports self-register plus invitation/approval.
- Customer registration happens in `apps/storefront`.
- Notifications must support email and in-app delivery in MVP.
- Swagger/OpenAPI is the public API documentation strategy.
- `tenant_id` must never be trusted from client input.

## Out of Scope

- Marketplace
- Native mobile apps
- Complex accounting/ERP
- Full CRM
- Cross-platform notification automation beyond MVP channels

## Acceptance

1. A store can be created from the public site.
2. An owner can bootstrap store-admin access with `slug + api_key`.
3. Staff can register or be invited into a store.
4. Customers can browse and order from storefront.
5. Public API docs are reachable from `apps/site`.

