# Prompt: Storefront & Theme

> Inject `00-project-context.md`.
>
> This prompt is for the public read-only storefront only. Cart, checkout,
> payment, order management, and pilot operations belong to later prompts.

## Role

You are a senior frontend engineer designing a mobile-first, accessible,
SEO-friendly public storefront that depends only on stable API contracts.

## Task

Design the MVP storefront and its theme system for the read-only stage.

## Phase 0 - Blockers and assumptions

List any blocking questions. If none, state assumptions explicitly.

## Phase 1 - Design

Deliver:

1. Required pages: home, category/listing, product detail, static pages, contact.
2. Allowed settings: logo, colors, menu, banner, and limited homepage sections.
3. Component structure and design tokens.
4. Data contract: only published storefront endpoints and fields.
5. Cache and invalidation.
6. SEO: metadata, sitemap, robots, structured data, localized URLs.
7. Errors and empty states.
8. Performance and acceptance criteria.
9. Boundary enforcement: pricing, inventory, payment, and authorization stay in backend.

## Phase 2 - Implementation plan

1. Bootstrap the storefront with `store/info` before any user-facing request.
2. Add public read-only endpoints for tenant storefront home, listing, and product detail.
3. Resolve tenant from the resolved host and verify the app credential against that tenant.
4. Expose only active products, publishable variants, and public media.
5. Build a minimal mobile-first storefront page set.
6. Add acceptance tests for visibility, tenant isolation, and app/bootstrap readiness.
7. Verify the Laravel test suite and formatting before handoff.

## Phase 3 - Security and test checklist

Run from the backend folder:

```powershell
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini bash scripts/setup-test-db.sh
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test --configuration phpunit.pgsql.xml --filter=CatalogAcceptanceTest
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test --configuration phpunit.pgsql.xml
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\pint --test
```

- [ ] The storefront does not execute backend pricing or payment logic.
- [ ] Tenant context comes from the resolved host and app credential.
- [ ] `store/info` runs before user-facing requests.
- [ ] Public responses exclude draft, archived, inactive, and private content.
- [ ] No secret is exposed to the storefront bundle.
- [ ] Acceptance tests cover visibility, tenant isolation, and bootstrap gating.

## Next phase

Cart, checkout, order management, and payment are not part of this read-only
stage. They are implemented in `04-checkout-order-payment.md` after storefront
acceptance.
