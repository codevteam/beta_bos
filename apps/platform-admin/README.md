# platform-admin

App مدیریت کل سیستم.

## Scope

- مدیریت tenantها، فروشگاه‌ها و دسترسی‌های سطح بالا
- auth مخصوص platform admin
- تعامل فقط از طریق API

## Boundary

- این app نباید catalog/storefront/cart/checkout/payment را مالک باشد
- این app نباید به Blade داخل `backend/` وابسته باشد
- این app نباید `tenant_id` از client ارسال کند

## Read first

- `docs/26-architecture-contract.md`
- `docs/27-app-separation-backlog.md`
- `docs/22-mvp-handoff.md`
- `docs/24-code-review-actions.md`
- `docs/18-decisions.md`

## Skills

- `using-agent-skills`
- `spec-driven-development`
- `test-driven-development`
- `frontend-ui-engineering`
- `documentation-and-adrs`

## Initial tasks for the coding agent

1. Bootstrap a real Vue 3 + TypeScript app with its own entrypoint and build command.
2. Add login/logout and current-identity shell using the platform auth flow.
3. Create a minimal navigation shell and placeholder dashboard.
4. Add a translation bundle and keep all labels localizable.
5. Add backend acceptance tests for platform/admin boundaries and denied cross-tenant access.

## Acceptance tests

- app builds independently
- login/logout path works against backend APIs
- no product flow depends on backend Blade
- no tenant selection is sent from the client

## Done when

- the app is a real standalone frontend project
- the app owns its own UI shell and translation bundle
- platform admin behavior is proven by backend acceptance tests
