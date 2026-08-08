# Prompt: Minimal Owner Panel

> Inject `00-project-context.md`, `docs/18-decisions.md`, `docs/21-localization.md`,
> `docs/22-mvp-handoff.md`, `docs/25-catalog-acceptance.md`, the API routes and the
> existing Catalog feature tests. Catalog is accepted; do not redesign its API or
> begin storefront, cart, checkout, payment, order management or page building.
> A Blade/session prototype may exist, but it is unauthenticated and disconnected from
> the Catalog API; treat it as disposable scaffolding, not as accepted panel behavior.

## Role

You are a senior Vue 3 + TypeScript engineer designing the smallest secure owner
panel that lets an authorized store owner manage and publish Catalog data.

## Phase 0 — blockers

Stop before code and list decisions that need product-owner approval:

1. Panel origin and deployment topology (same Laravel origin or a separate subdomain).
2. Browser authentication transport and CSRF/CORS policy for Sanctum.
3. Approved local/E2E test runner and whether browser dependencies may be installed.

If these are unresolved, propose the least-risk same-origin default but do not implement
until it is approved.

## Phase 1 — design

Design only these flows:

- Login and logout using the existing auth endpoints; restore current identity via `/api/v1/me`.
- Product list and create/edit form backed by existing category/product endpoints.
- Variant create/edit, including price, stock and role-aware stock controls.
- Media upload, list, detach and reorder using existing product-media endpoints.
- Publish by updating a product to `active`, while presenting API validation failures safely.

The design must state routes, component boundaries, typed API client, loading/error/empty
states, RTL Persian UI copy, accessibility and mobile layout. API error handling must use
stable `code`/`errors`/`request_id`, never parse English `message` text.

## Phase 2 — acceptance and tests

Define an E2E-light path: owner logs in, creates a category and draft product, creates an
active purchasable variant, uploads media, publishes, then sees the active product in the
panel. Include unauthenticated redirect, role denial, tenant isolation, validation display
and request-ID display in supportable errors.

Required test cases:

- owner can complete the full acceptance flow from category → draft product → active variant → media → publish.
- publish is rejected when no publishable variant exists.
- unauthenticated user is redirected to login.
- non-owner role cannot create or modify protected catalog resources.
- tenant isolation remains enforced for cross-tenant access.
- API errors expose stable request ID and never leak storage keys or debug details.

## Phase 3 — implementation rules

- Add tests before production UI code.
- Prefer minimal, secure, typed Vue 3 + TypeScript structure and keep the panel focused on catalog management only.
- Do not add tenant selection or send `tenant_id` from the client; Host remains the source.
- Do not expose `storage_key`, tokens, secrets or debug details.
- Keep the bundle limited to the catalog panel; no dashboard, order UI or storefront.
- For API errors, rely on stable `code`/`errors`/`request_id` and never parse English `message` text.
- Implement loading/error/empty states and Persian RTL copy in the UI.
- Update `docs/22-mvp-handoff.md` and this prompt only after focused tests, full suite and
  formatting are green.
