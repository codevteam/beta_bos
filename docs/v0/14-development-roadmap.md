# MVP Development Roadmap

This roadmap is a compact view of the current product order. The canonical
source of truth is `docs/22-mvp-handoff.md`.

| Priority | Stage | Outcome | Dependency |
|---|---|---|---|
| P0 | Catalog and media | Tenant-scoped catalog, delivery, and atomicity | Foundation complete |
| P0 | Owner panel | Minimal catalog management UI | Catalog API |
| P0 | Public storefront | Read-only product discovery | Catalog API and media |
| P0 | Checkout / order / payment | Customer purchase flow | Storefront and payment policy |
| P1 | Pilot operations | Release readiness and operational controls | Checkout / payment |
| Future | Expansion | Reporting, inventory ledger, AI, and integrations | Pilot evidence |

## Current status

- Foundation and Catalog are accepted.
- Public storefront read-only is accepted.
- Owner panel is accepted.
- Checkout / order / payment is accepted.
- Phase 9 hardening and pilot readiness is the active focus.

## Next work

1. Observability.
2. Runbook and rollback.
3. Backup / restore drill.
4. Security checklist.
5. Payment sandbox validation.

## Guardrails

- Keep all new work API-first and tenant-scoped.
- Do not trust `tenant_id` from request input.
- Do not introduce new MVP scope without an explicit product decision.
