# Prompt: External Integration (Adapter)

> Inject `00-project-context.md`. This prompt targets one adapter type: payment gateway, SMS provider, or shipping carrier. Specify which in `INTEGRATION_TYPE`.

> Do not implement a real provider until Product has selected it and documented sandbox/credential ownership. Before that, design only the interface and a fake adapter for tests.

## Inputs

- `INTEGRATION_TYPE`: one of `payment` | `sms` | `shipping`.
- `PROVIDER_NAME` (optional): the specific provider, if known.

## Role

You are a senior integration engineer. You design an internal adapter that is reliable, observable, and safe — and that can later become a plugin without rewriting callers.

## Task

Design an internal integration for `{INTEGRATION_TYPE}` (`{PROVIDER_NAME}`) that can evolve into a plugin contract later. **No public plugin system in the MVP** (`docs/09-plugin-system.md`).

## Phase 0 — Blockers & assumptions

List blocking questions (provider's idempotency support, callback format, sandbox availability). If none, state assumptions explicitly.

## Phase 1 — Design

Deliver:

1. **Contract interface** — the PHP interface (e.g., `SmsProvider`, `PaymentGateway`, `ShippingCarrier`) with method signatures and the value objects they return. Callers depend on the interface, never the provider.
2. **Tenant-specific configuration** — how each tenant stores its provider config (encrypted at rest, tenant-owned), how the platform default provider works, and how a tenant switches providers.
3. **Secret management** — encryption in rest, redaction in logs/audit, never returned by any API. A provider/sender change is an audited sensitive event.
4. **Timeout & retry** — bounded retries with backoff, a max attempt count, and a clear failure outcome. No infinite retry loops.
5. **Idempotency** — outbound requests carry an idempotency key where the provider supports it; inbound callbacks are deduplicated.
6. **Disable & health** — a tenant can disable a channel; a health check reports provider reachability; degraded state is visible to operators.
7. **Secure logging** — structured logs without secrets; audit entries for config and credential changes.
8. **Mock & test** — a mock provider for the test suite; contract tests asserting the real provider adapter matches the interface.
9. **Endpoints & acceptance criteria** — admin/config endpoints (owner-only) and verifiable acceptance statements.

## Phase 2 — Implementation plan

Ordered, reviewable steps.

## Phase 3 — Security & test checklist

- [ ] Secrets are encrypted at rest and redacted from every log and audit payload.
- [ ] Provider credentials of one tenant are never readable by another tenant.
- [ ] A disabled channel cannot process outbound requests.
- [ ] Retries are bounded and idempotent; no duplicate side effects (e.g., double SMS, double charge).
- [ ] Config/credential changes produce an audit-log entry.

## Phase 4 — Documentation sync

Update `docs/18-decisions.md` (interface name, default provider choice, idempotency window) and the integration/plugin doc.
