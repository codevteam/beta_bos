# AI Development Prompts

## Current state

The active work now focuses on onboarding, identity, notifications, public docs, and pilot hardening.

## Apps

- `site` - public marketing, store registration, recovery, public docs
- `platform-admin` - platform administration
- `store-admin` - store management and staff onboarding
- `storefront` - customer commerce

## Allowed development order

1. `08-quality-security.md` - hardening and pilot readiness
2. `09-implementation-delivery.md` - implementation, rollout, and release checklist
3. `02-foundation.md` - only for a concrete defect or audit issue

`03-catalog.md` is only for concrete Catalog and media defects.
New onboarding, notifications, identity, docs, and app-separation work must follow the current architecture contract.

## How to use

1. Read `00-project-context.md`, `docs/22-mvp-handoff.md`, and the relevant prompt.
2. List blockers and assumptions first.
3. Design must include API contract, RBAC, isolation, threat model, and acceptance.
4. After design approval, move to `09-implementation-delivery.md` for code and tests.
5. Before handoff, run `artisan test` and `pint --test`.

## Prompt index

Active:

| File | Purpose |
| --- | --- |
| `00-project-context.md` | shared project rules and execution order |
| `08-quality-security.md` | hardening and security gate |
| `09-implementation-delivery.md` | implementation and delivery contract |

Historical or reference-only:

| File | Purpose |
| --- | --- |
| `02-foundation.md` | Foundation defects or audit work |
| `03-catalog.md` | Catalog and media defects |
| `04-checkout-order-payment.md` | checkout and payment reference |
| `05-storefront-theme.md` | storefront public commerce reference |
| `06-integrations.md` | adapter reference |
| `07-ai-content.md` | AI content reference |
| `10-owner-panel.md` | historical owner-panel reference |
