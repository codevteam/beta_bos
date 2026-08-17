# ADR-033: Identity Model

## Status
Accepted

## Date
2026-08-17

## Context

Beta BOS now has multiple apps and multiple user classes:

- Platform users must be unique globally.
- Store staff must be unique per tenant.
- Customers must be unique per tenant.
- A single person may belong to more than one tenant and may also be both staff and customer in different stores.
- Store onboarding happens in `apps/site`.
- Staff onboarding happens in `apps/store-admin`.
- Customer onboarding happens in `apps/storefront`.

## Decision

### Identity storage

Use a dedicated `user_identities` table for all platform, tenant staff, and customer identities.

Keep `users` as the base user record, and use `user_identities` for scoped login and ownership records.

### Deterministic identity key

Use a human-readable deterministic `identity_key` instead of a hash-based uniqueness surrogate.

Recommended patterns:

- `customer:{tenant_id}:{mobile}`
- `store_admin:{tenant_id}:{email}`
- `platform:{email}`

### Uniqueness policy

- Platform identities are globally unique.
- Store staff and customer identities are unique within a tenant.
- Soft-deleted identities may be re-created after cleanup or re-registration, but the active identity record must remain unique.

## Consequences

- Identity lookup becomes explicit and debuggable.
- A single user can participate in multiple tenants without losing separation.
- Recovery and onboarding flows can reference tenant-scoped identity records.

## Alternatives Considered

### MD5-based uniqueness key

- Pros: compact
- Cons: opaque, harder to debug, unnecessary collision risk, harder to evolve
- Rejected in favor of readable deterministic keys

### Global user table only

- Pros: simpler initially
- Cons: poor fit for multi-tenant staff/customer overlap and per-tenant uniqueness
- Rejected in favor of `user_identities`

## Related Documents

- [Architecture Contract](./26-architecture-contract.md)
- [App Auth and Bootstrap Plan](./32-app-auth-bootstrap-plan.md)
- [Decisions](./18-decisions.md)
