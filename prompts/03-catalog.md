# Prompt: Catalog & Media

> Inject `00-project-context.md` and attach `docs/20-media-manager.md`,
> `docs/22-mvp-handoff.md`, `docs/25-catalog-acceptance.md`, and the current catalog
> migrations/models/tests. The internal API, `product_media`, media delivery and
> ordinary acceptance cases already exist; do not redesign them. Close only CR-008:
> transactional consistency of Catalog writes, audit records and storage compensation.

## Role

You are a senior backend engineer. You design a tenant-scoped product catalog that is honest about stock and auditable on price/publish changes.

## Task

Design the MVP Catalog module: categories, products, variants, pricing, optional SKU, publish status, images, and basic stock visibility. Also define how media integrates with the Control-Plane/Data-Plane split.

## Phase 0 — Blockers & assumptions

List blocking questions. If none, state assumptions explicitly.

## Phase 1 — Design

Deliver:

1. **Current-state audit first** — verify existing behavior and CR-008. Do not repeat
   resolved media delivery or validation work. Identify every Catalog mutation and
   its audit side effect; design a single, minimal transaction boundary for its DB
   work and a narrow compensation rule for a newly written storage object.
2. **Pricing & stock honesty** — use existing integer-rial variant price and controlled `stock_quantity` for MVP. The server is the only source of price; stock changes only through authorized server workflows. Full inventory ledger is Future, but stock changes are audited.
3. **Publish lifecycle** — preserve the existing `draft`/`active`/`archived` vocabulary. An active product requires an active purchasable variant. Price and publish changes are audit-logged.
4. **Media integration** — how a product references `media_assets`; how the media layer (`docs/20-media-manager.md`) validates hash/signature/visibility; how public vs private images are served (short-lived URLs for private).
5. **Endpoints** — list routes, middleware (`tenant.member` for reads, `tenant.role:owner,manager,content_editor` for writes), and authorization.
6. **Panel & storefront flows** — what the operator does vs what the customer sees (read-only published catalog).
7. **Validation & error flows** — input limits, invalid category loops, duplicate SKU, orphaned variants.
8. **Tests** — preserve all passing acceptance tests. Add failure injection for audit
   failure on create **and update** of Category/Product/Variant plus media attach,
   detach and reorder. Cover both thrown storage failures and `Storage::put() === false`.
   For DB failure after a new object is written, use `Storage::fake()->assertMissing()`
   to prove actual deletion. Do not accept a method-call expectation or a happy path as
   proof of consistency.
9. **Acceptance criteria** — verifiable statements.

## Phase 2 — Implementation plan

Ordered, reviewable steps. Out of scope: advanced inventory, multi-warehouse, complex pricing rules, bundle/kit pricing.

## Phase 3 — Security & test checklist

- [ ] Cross-tenant product/category/media resource IDs return 404 from the other tenant host.
- [ ] Client-supplied `tenant_id` is ignored; price/stock changes are accepted only through explicit, authorized server-side fields and are audited.
- [ ] Price and publish changes produce an audit-log entry.
- [ ] Unpublished products are invisible to storefront queries.
- [ ] Public media is delivered only through a controlled route; private media requires authorization or a documented signed-expiry policy.
- [ ] Audit and business records commit or roll back together for every Catalog write.
- [ ] A failed upload leaves neither DB records nor an orphaned object in storage.

## Phase 4 — Documentation sync

Update `docs/18-decisions.md` (new decision IDs) and create or extend the catalog module doc.
