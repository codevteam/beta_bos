# storefront

App storefront عمومی و read-only.

## Scope

- نمایش home، listing، product detail و صفحات SEO پایه
- مصرف API عمومی فقط‌خواندنی
- locale-aware rendering برای مشتری

## Boundary

- این app نباید cart/checkout/payment/order management را مالک باشد
- این app نباید به Blade داخل `backend/` وابسته باشد
- این app نباید `tenant_id` از client ارسال کند
- این app نباید price/inventory/payment logic را محاسبه کند

## Read first

- `docs/26-architecture-contract.md`
- `docs/27-app-separation-backlog.md`
- `docs/22-mvp-handoff.md`
- `docs/24-code-review-actions.md`
- `docs/25-catalog-acceptance.md`
- `prompts/05-storefront-theme.md`

## Skills

- `using-agent-skills`
- `spec-driven-development`
- `test-driven-development`
- `frontend-ui-engineering`
- `documentation-and-adrs`

## Initial tasks for the coding agent

1. Bootstrap a real Vue 3 + TypeScript app with its own entrypoint and build command.
2. Create a mobile-first read-only storefront shell for home, category, and product detail.
3. Wire public data only through backend public APIs.
4. Add translation bundles and locale-aware UI copy.
5. Add backend acceptance tests for visibility, tenant isolation, and absence of draft/private data.

## Acceptance tests

- app builds independently
- public pages render against backend public APIs
- no checkout/cart/payment behavior appears in this stage
- draft/private content never appears
- tenant isolation is covered by backend tests

## Done when

- the app is a real standalone frontend project
- the app owns storefront UI and localization
- storefront behavior is proven by backend acceptance tests
