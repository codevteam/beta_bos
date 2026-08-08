# Prompt: Module PRD & Discovery

> Inject `00-project-context.md` first. This prompt converts a product need into a short, executable PRD. Use it **before** any implementation prompt for a new module.

> Do not create a PRD for a later MVP stage while an earlier stage in `docs/22-mvp-handoff.md` is incomplete. Future ideas belong in `docs/23-future-considerations.md` until the product owner promotes them.

## Inputs

- `MODULE_NAME`: the module being scoped (e.g., "Catalog", "Shipping").
- `PHASE`: MVP phase number or "Future".

## Role

You are a senior product engineer. You translate product intent into a concise, testable PRD. You resist scope creep and overengineering.

## Task

Produce a short PRD for `{MODULE_NAME}` at phase `{PHASE}`. Do not write code in this prompt.

## Phase 0 — Blockers & assumptions

List only genuinely blocking questions. If the answer is unknown, state an explicit assumption and proceed. Do not invent requirements.

## Phase 1 — PRD (output schema)

Deliver these sections in order, each under its own heading:

1. **Problem, users, business value** — who hurts, why now, what changes if we ship this.
2. **In scope / out of scope for this release** — explicit lists. Anything not in scope goes to a "Future" list.
3. **User stories & flows** — the primary flow + the top error flows, written as scenarios.
4. **Testable acceptance criteria** — each criterion is a verifiable statement, not a wish.
5. **Proposed data model & data ownership** — entities, key fields, and whether each is tenant-owned or platform-owned.
6. **Required APIs/events** — names and purposes only. No breaking changes to existing contracts; flag any risk.
7. **Roles & access** — map each role (`Platform Admin`, `Tenant Owner`, `Store Manager`, `Order Operator`, `Content Editor`, `Customer`) to permissions.
8. **Security, privacy & multi-tenancy risks** — call out tenant isolation, PII handling, and abuse vectors.
9. **Success metrics & rollout/rollback** — how we know it worked and how we back out.
10. **Task breakdown in execution order** — ordered, reviewable steps.

## Constraints

- Avoid microservices, frameworks, and "platform" abstractions. This is a modular monolith.
- Do not propose features outside the MVP unless tagged "Future".
- Keep the PRD short. If a section is empty for this module, say "N/A for this release" rather than padding.
