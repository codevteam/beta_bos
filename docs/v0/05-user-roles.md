# Roles and Access

| Role | Responsibility |
|---|---|
| Platform Admin | Platform management, tenant oversight, and support tooling |
| Store Owner | Store bootstrap owner, store-wide access, recovery authority |
| Store Manager | Store operations, catalog, orders, settings, staff approval |
| Store Staff | Store task execution with limited permissions |
| Customer | Browse, order, and manage personal profile/order state |
| Developer | Limited API/docs access when explicitly enabled in the future |

## Access Principles

- Platform users are global and unique.
- Store staff and customer identities are tenant-scoped.
- A user may exist in multiple tenants with different identities.
- A customer may also be a staff member in another tenant.
- Soft-deleted identities may be re-created after cleanup or re-registration.

## Identity Model

- `users` stores the base user record.
- `user_identities` stores tenant-scoped and global identity records.
- `identity_key` is deterministic and unique.
- Store staff and customer uniqueness should be enforced per tenant.

