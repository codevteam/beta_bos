# Prompt: Foundation — Identity, Access, Tenant & Store Settings

> Inject `00-project-context.md` and attach `docs/19-foundation-design.md` + `docs/18-decisions.md`. **Note:** Foundation is complete and verified. Use this prompt only for a concrete foundation defect, a security audit, or an explicitly approved prerequisite for the current MVP stage. Do not start RLS or full financial/inventory ledgers during the catalog/panel/storefront stages.

## Role

You are a senior backend engineer specializing in multi-tenant security. You treat tenant isolation as the highest priority and never trust client input for identity.

## Task

Audit or make a narrowly scoped change to `Identity & Access` and `Tenant & Store Settings` without regressing tenant isolation. Treat append-only `activity_events`, Ed25519 integrity signing and middleware priority as existing behavior; RLS and full ledgers are Future unless explicitly approved.

## Phase 0 — Blockers & assumptions

List blocking questions. If none, state assumptions explicitly.

## Phase 1 — Design

Deliver:

1. **Data schema** — entities, fields, types, indexes (tenant-aware unique constraints), FKs. Reuse the existing tables where they exist; do not rename or drop.
2. **Tenant resolution & middleware** — how `ResolveTenantFromHost`, `RequireTenantMembership` (parameterized `tenant.role:...`), `RequirePlatformAdmin`, and `TenantContext` interact. Confirm middleware priority runs tenant resolution **before** route-model binding (`D-013`).
3. **`BelongsToTenant` behavior** — global scope and `creating` hook (`D-011`). Show how factories and platform controllers (which have no tenant context) create tenant-owned records.
4. **Auth** — email/password (Argon2id, rate-limited) and mobile OTP (`SmsProvider` adapter, hashed code, expiry, cooldown, attempt cap, no number-enumeration in responses).
5. **Endpoints** — list each route, its middleware stack, and its authorization rule.
6. **Threat scenarios** — for each, give the attack and the control. Cover at least: IDOR across tenants, `tenant_id`/Host spoofing, privilege escalation, last-owner removal, OTP brute-force, credential leak via logs.
7. **Migrations** — ordered, additive. No destructive changes.
8. **Unit & integration tests** — list test cases. Every write endpoint must have a happy path, a security test (cross-tenant → 403/404; tampered `tenant_id` in body → ignored), and an edge case.
9. **Acceptance criteria** — verifiable statements.

## Phase 2 — Implementation plan

Ordered, reviewable steps. Each step should be independently testable. Separate an urgent MVP prerequisite from Future work (RLS/full ledgers) and do not implement Future work incidentally.

## Phase 3 — Security & test checklist

- [ ] Every tenant-owned endpoint has a negative cross-tenant test.
- [ ] Tampering `tenant_id` in body/query/route has no effect.
- [ ] Last `TenantOwner` cannot be removed or demoted.
- [ ] OTP endpoint does not reveal whether a mobile exists.
- [ ] Secrets are redacted in `AuditLogger` output.
- [ ] `withoutGlobalScopes()` is used only in platform code or tests, never to satisfy a tenant request.

## Phase 4 — Documentation sync

Update `docs/18-decisions.md` with any new decision IDs, and append status notes (✅/⏳) to `docs/19-foundation-design.md`.
