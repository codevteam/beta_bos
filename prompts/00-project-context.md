# Project Context — Beta BOS (inject with every prompt)

## What we are building

Beta BOS is a **multi-tenant Commerce OS** for small Iranian businesses selling physical goods, who started on social media and want an independent sales channel.

The MVP must deliver: a store with a custom domain, product catalog, cart, order, payment, simple shipping, a store management panel, and basic SEO. The target architecture for the MVP is a **modular monolith, API-first**. The platform is multi-tenant and **each tenant's data must be hard-isolated**.

## Current execution priority (mandatory)

Foundation is verified. Catalog now has internal member APIs, owner acceptance,
negative isolation coverage, and controlled public/private media delivery. The current
full suite is 132 tests / 347 assertions and Pint is green. Catalog is **not yet
accepted**: audit rollback for create/update/detach/reorder and a storage write
returning false are covered, but the compensation test mocks deletion and does not
prove removal of the actual new object. Replace it with Storage fake for the local
disk plus assertMissing for the generated storage key. Do not start a later phase
until this failure-injection proof passes. Work must follow this order:

1. Finish and test Catalog + product media.
2. Build the minimal owner panel for Catalog.
3. Build read-only public Storefront only after CR-008 is accepted.
4. Build Cart → Checkout → Order → Payment.
5. Prepare pilot operations.

Read `docs/22-mvp-handoff.md` before implementing anything. Do not start a later stage while the preceding stage lacks its acceptance criteria.

## Hard rules (non-negotiable)

1. **The store owns its data and content.** Data export must always be possible; media files live on the store's own storage (see `docs/20-media-manager.md`).
2. **`tenant_id` is never trusted from user input** — not from request body, query string, or route parameter. It is resolved only from the host via `ResolveTenantFromHost` and stored in `TenantContext`. See decision `D-008` in `docs/18-decisions.md`.
3. **Tenant-owned models use the `BelongsToTenant` trait** with a global scope. Without a tenant context, queries return `WHERE 1 = 0`; `create()` throws unless `tenant_id` is pre-set or a context exists (`D-011`).
4. **Payment and order flows must be idempotent, audit-friendly, and testable.** Server-side pricing only; price/item snapshots at order time; signed, repeatable payment callbacks.
5. **Sensitive write operations are audit-logged** via `AuditLogger`, which redacts secrets and stamps `tenant_id`, `actor_id`, `ip`, `request_id` (`D-015`). High-integrity records are additionally SHA-256 digested and Ed25519-signed, with append-only hash-chained events.
6. **Out-of-MVP features may be proposed but must not be implemented without explicit approval.** State them as "Future" and move on.
7. **No public plugin system in the MVP.** Internal adapter interfaces only (`docs/09-plugin-system.md`).
8. **Future ideas are not implementation tasks.** Record out-of-stage ideas in `docs/23-future-considerations.md`; implement them only after explicit product-owner promotion into the roadmap.

## Workflow contract (the agent must follow this)

- **Before writing code**: read the current module/schema/tests, surface only genuine blocking questions. If none, state assumptions and proceed with a short design and phased plan. Do not redesign completed foundation code without a concrete defect.
- **For every write endpoint**, the agent must produce tests covering at minimum:
  - one **happy path**
  - one **security test** (tenant isolation / IDOR / privilege escalation)
  - one **edge case** (validation boundary, empty input, concurrent/duplicate request)
- **For every audited write**, the agent must also prove failure atomicity: an audit
  failure rolls back the business mutation; storage writes have narrowly scoped
  compensation if a later DB step fails.
- **Output language**: the design discussion and prose should be in **Persian**; all code identifiers, API names, migration names, and commit messages stay in **English**.
- **Documentation sync is the last step of every module**: update `docs/18-decisions.md` with any new decisions (give them IDs continuing the sequence) and append a status note to the relevant module doc.

## Stack (locked for the foundation)

- PHP 8.4.24, Laravel 12, Sanctum token auth, OTP via SmsProvider adapter
- PostgreSQL 16 (tenant-scoped tables, RLS planned), Redis 7 (predis on host, phpredis in Docker)
- Vue 3 + TypeScript + Vite (panel, future)
- PHPUnit for tests; in-memory SQLite for the test suite
- See `docs/19-foundation-design.md` for the full design and `docs/18-decisions.md` for all decisions.
