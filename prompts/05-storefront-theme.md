# Prompt: Storefront & Theme

> Inject `00-project-context.md`.

> Execution gate: build this only after Catalog API and product-media visibility tests are green. Use the published API contract; never read tenant data directly from frontend assumptions.

## Role

You are a senior frontend engineer. You build a storefront that is mobile-first, fast, accessible, and SEO-friendly, and that depends only on the stable Commerce Core contracts — never on internal implementation details.

## Task

Design the MVP storefront and its theme system.

## Phase 0 — Blockers & assumptions

List blocking questions (rendering strategy: SSR/SSG/CSR, hosting). If none, state assumptions explicitly.

## Phase 1 — Design

Deliver:

1. **Pages required** — home, category/listing, product detail, cart, checkout, payment result, static pages, contact.
2. **Allowed settings** — logo, colors, menu, banner, limited homepage sections. (See `docs/08-theme-system.md` for the customization boundary.)
3. **Component structure & design tokens** — token names (color, spacing, typography), how themes override them, and where the boundary between "configurable" and "code" sits.
4. **Data contract** — which Commerce Core endpoints/fields the storefront consumes. The storefront must not invent fields; it reads published contracts.
5. **Cache & invalidation** — what is cached, where, and how it is invalidated on catalog/price/stock change.
6. **SEO** — metadata, sitemap, robots, structured data, localized URLs (`fa`).
7. **Errors & empty states** — 404, out-of-stock, payment failure, offline.
8. **Performance & acceptance criteria** — target Lighthouse/performance budgets, accessibility (WCAG AA), and verifiable acceptance statements.
9. **Boundary enforcement** — pricing, inventory, payment, and authorization logic must live in the backend, never in the theme. State this explicitly.

## Phase 2 — Implementation plan

Ordered, reviewable steps.

## Phase 3 — Security & test checklist

- [ ] The theme cannot execute backend pricing/payment logic.
- [ ] User-supplied theme settings (colors, HTML in banner/menu) are sanitized against XSS.
- [ ] Tenant context is read-only from the resolved host; the storefront never sends a `tenant_id`.
- [ ] No secret (API key, provider credential) is exposed to the storefront bundle.

## Phase 4 — Documentation sync

Update `docs/18-decisions.md` and `docs/08-theme-system.md` with the concrete token set and settings list.
