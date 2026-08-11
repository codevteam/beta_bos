# store-admin

App مدیریت فروشگاه.

## Scope

- مدیریت catalog, media, settings و publish flow
- auth مخصوص store admin
- مصرف APIهای backend برای داده و mutation

## Boundary

- این app نباید storefront عمومی یا checkout/payment را مالک باشد
- این app نباید به Blade داخل `backend/` وابسته باشد
- این app نباید `tenant_id` از client ارسال کند

## Read first

- `docs/26-architecture-contract.md`
- `docs/27-app-separation-backlog.md`
- `docs/22-mvp-handoff.md`
- `docs/24-code-review-actions.md`
- `docs/25-catalog-acceptance.md`
- `prompts/10-owner-panel.md`

## Skills

- `using-agent-skills`
- `spec-driven-development`
- `test-driven-development`
- `frontend-ui-engineering`
- `documentation-and-adrs`
- `debugging-and-error-recovery`

## Initial tasks for the coding agent

1. Bootstrap a real Vue 3 + TypeScript app with its own entrypoint and build command.
2. Create the catalog management shell: product list, product form, variant form, media section.
3. Wire the shell to existing backend API contracts only.
4. Add localization bundles and keep all UI copy localizable.
5. Add backend acceptance tests for store-admin boundaries, tenant isolation, and publish validation.

## Acceptance tests

- app builds independently
- catalog shell works against backend APIs
- no product flow depends on backend Blade
- tenant isolation and RBAC are enforced
- publish actions are covered by backend tests

## Done when

- the app is a real standalone frontend project
- the app owns catalog-management UI
- store-admin behavior is proven by backend acceptance tests
