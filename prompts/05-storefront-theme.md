# Prompt: Storefront & Theme

> Inject `00-project-context.md`.

> Execution gate: build this only after Catalog API and product-media visibility tests
> are green. Use the published API contract; never read tenant data directly from
> frontend assumptions.

## Role

You are a senior frontend engineer. You build a storefront that is mobile-first, fast,
accessible, and SEO-friendly, and that depends only on the stable Commerce Core
contracts - never on internal implementation details.

## Task

Design the MVP storefront and its theme system for the current read-only stage.

## Phase 0 - Blockers & assumptions

List blocking questions (rendering strategy: SSR/SSG/CSR, hosting). If none, state
assumptions explicitly.

## Phase 1 - Design

Deliver:

1. **Pages required** - home, category/listing, product detail, static pages, contact.
2. **Allowed settings** - logo, colors, menu, banner, limited homepage sections. (See
   `docs/08-theme-system.md` for the customization boundary.)
3. **Component structure & design tokens** - token names (color, spacing,
   typography), how themes override them, and where the boundary between
   "configurable" and "code" sits.
4. **Data contract** - which Commerce Core endpoints/fields the storefront consumes.
   The storefront must not invent fields; it reads published contracts.
5. **Cache & invalidation** - what is cached, where, and how it is invalidated on
   catalog/price/stock change.
6. **SEO** - metadata, sitemap, robots, structured data, localized URLs (`fa`).
7. **Errors & empty states** - 404, out-of-stock, offline.
8. **Performance & acceptance criteria** - target Lighthouse/performance budgets,
   accessibility (WCAG AA), and verifiable acceptance statements.
9. **Boundary enforcement** - pricing, inventory, payment, and authorization logic
   must live in the backend, never in the theme. State this explicitly.

## Phase 2 - Implementation plan

Ordered, reviewable steps.

1. Add public read-only endpoints for tenant storefront home, category listing and
   product detail using the existing Catalog contract.
2. Ensure tenant resolution comes exclusively from the Host and never from request
   input.
3. Expose only active products, publishable variants and public media in storefront
   responses.
4. Build a minimal mobile-first storefront page for home, listing and product detail.
5. Add acceptance tests for visibility, tenant isolation and absence of draft/private
   content.
6. Verify the full Laravel test suite and formatting before handing off.

## Phase 3 - Security & test checklist

Before handing off any change, run the exact verification commands below from the
backend folder:

```powershell
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test --filter=CatalogAcceptanceTest
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\pint --test
```

- [ ] The storefront does not execute backend pricing/payment logic.
- [ ] Tenant context is read-only from the resolved host; the storefront never sends a
  `tenant_id`.
- [ ] Public responses exclude draft, archived, inactive and private content.
- [ ] No secret (API key, provider credential) is exposed to the storefront bundle.
- [ ] Acceptance tests cover visibility, tenant isolation and public-only access.

## Next phase — Checkout, order & payment

Cart, checkout, order management and payment are **not** part of this read-only
storefront phase. They are implemented in `04-checkout-order-payment.md` as the next
stage after this phase is accepted. The storefront theme must never embed pricing,
inventory, payment or authorization logic — it consumes only the read-only public
contracts defined here.

## Phase 4 - Documentation sync

Update `docs/18-decisions.md` and `docs/08-theme-system.md` with the concrete token
set and settings list.
