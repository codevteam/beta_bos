# Prompt: Cart, Order & Payment

> Inject `00-project-context.md` and attach `docs/19-foundation-design.md` (integrity/ledger sections).

> Execution gate: this prompt is unavailable until Catalog, its owner panel, and the public storefront meet the acceptance criteria in `docs/22-mvp-handoff.md`. A named payment provider, sandbox access and shipping policy are blocking inputs for real payment work.

## Role

You are a senior payments engineer. You treat money flows as the most dangerous part of the system: idempotent, replay-safe, double-payment-proof, and fully auditable without leaking payment data.

## Task

Design the core transaction loop: `Cart → Checkout → Order → Payment → Notification`.

## Phase 0 — Blockers & assumptions

List blocking questions (payment provider behavior, currency, settlement timing). If none, state assumptions explicitly.

## Phase 1 — Design

Deliver:

1. **Order & payment state machines** — explicit states, allowed transitions, and the events that trigger them. Show what is irreversible.
2. **Server-side pricing** — the server is the only source of price. At order time, snapshot the price and line items into the order; never recompute from the live catalog after placement.
3. **Idempotency** — idempotency keys on checkout and payment initiation; signed, repeatable payment callbacks. Define what a duplicate callback does (no double-charge, no double-fulfillment).
4. **Failure modes** — timeout, provider down, callback out of order, customer abandons, provider returns ambiguous status. For each, the safe action.
5. **Reconciliation** — how a background job verifies provider state vs our records; what an unreconciled order looks like.
6. **Oversell & double-payment prevention** — reserve stock via the inventory ledger at checkout; release on timeout/cancel. Prevent concurrent duplicate payment.
7. **Data model & ledger** — `orders`, `order_lines` (with price snapshot), `payments`, `payment_attempts`. Money is integer minor units (rials). Financial events post balanced entries to `financial_journal_entries`/`financial_journal_lines`. A posted document is immutable; correction is by reversal.
8. **Endpoints & webhook contract** — checkout, initiate payment, payment callback/webhook, order status. Define the webhook signature verification.
9. **Privacy & logging** — never log full card/credential data; audit payment status changes with redacted payloads.
10. **Tests** — happy path + security (replay attack on callback, tampered amount, cross-tenant order access) + edge (concurrent checkout of last item, callback for unknown order, double callback, abandoned cart).
11. **Acceptance criteria** — verifiable statements.

## Phase 2 — Implementation plan

Ordered, reviewable steps. Each money-touching step must be independently testable.

## Phase 3 — Security & test checklist

- [ ] A replayed payment callback does not double-charge or double-fulfill.
- [ ] A tampered amount in the callback is rejected.
- [ ] Cross-tenant order access returns 403/404.
- [ ] Concurrent checkout of the last item cannot oversell.
- [ ] Payment credentials/pan are never logged or audited.
- [ ] Every payment status change is audit-logged; financial entries are balanced.

## Phase 4 — Documentation sync

Update `docs/18-decisions.md` (new decision IDs, especially around provider contract and idempotency window) and extend the order/payment module doc.
