# T-518 Checklist

- [x] Add focused deployment configuration tests.
- [x] Add deployment configuration validator.
- [x] Add CI quality and security gates.
- [x] Add staged deployment workflow.
- [x] Add rollback workflow.
- [x] Update production deployment documentation after proof.
- [x] Run focused and full verification commands.
- [x] Complete repository-owned pipeline; external production adapter remains an operational prerequisite.
- [x] Review, commit, and push only T-518 files.

# T-519 Checklist

- [x] Add focused health, monitoring, queue-failure and safe callback-log tests.
- [x] Add dependency health endpoint and scheduled monitoring command.
- [x] Monitor active queue backlog, failed jobs, stale payments, failed notifications and backup freshness.
- [x] Validate backup integrity and fail closed on Redis restore command errors.
- [x] Harden request IDs, operational logs and backup Redis credential handling.
- [x] Run focused tests, full backend suite, Pint, four frontend builds and security/config checks.
- [x] Document proof and external APM, alert-channel and operational-restore prerequisites.
- [x] Complete repository-owned T-519 and hand off to T-520.

# T-520 Checklist

- [x] Add focused UI contract tests for translations, state semantics, mobile navigation and accessibility.
- [x] Polish site, store-admin and storefront loading, empty, error and not-found states.
- [x] Add translated responsive navigation, form semantics, retry actions and keyboard focus treatment.
- [x] Preserve API-driven tenant boundaries and avoid new commerce functionality.
- [x] Run focused UI tests, full backend suite, Pint, four frontend builds, preview checks and secret scan.
- [x] Record proof and update the roadmap after verification.
- [x] Fix untranslated error messages in all affected views (ProductFormView, ApiKeysView, ProductsView, CategoriesView, RegisterView, LoginView, CartView, CheckoutView, OrdersView, OrderDetailView).
- [x] Add translateBackendMessage to storefront http.ts for consistent error key mapping.
- [x] Add missing i18n keys (auth.register.success, auth.reset_password.token, nav.profile, auth.access_denied, rate_limited, validation.generic).
- [x] Add regression tests proving error states render translated text, not raw keys.
- [x] Run focused UI tests (16/16 pass), four frontend builds, full backend suite (411 tests), Pint, secret scan, git diff --check.
- [x] Verify built output contains aria-controls, aria-expanded, aria-busy, role, focus-visible and reduced-motion.
- [x] Complete T-520 and keep T-521 as the active next task.

> Archive rule: T-501 through T-520 are archived in `tasks/archive.md`. Do not
> reopen them unless a regression, security issue, contract change, or product
> decision is recorded.

# T-521 Checklist — Active

- [ ] Read `tasks/t521-slices.md`; current slice is T-521-A only.
- [ ] Read `docs/v1/19-t521-security-review-plan.md` and record the baseline.
- [ ] T-521-A: detect installed Chrome/Edge and run real Playwright browser tests.
- [ ] T-521-A: report passed, failed, skipped, duration and exact command.
- [ ] T-521-A: do not rework completed auth/media/CSP/rate-limit code without a regression.
- [ ] T-521-F: after A passes, perform one final closeout and full verification.
- [ ] Add regression tests before security fixes.
- [ ] Review auth, session, CSRF, CORS, CSP, rate limit and API-key boundaries.
- [ ] Review media bridge signed URL, replay, traversal and tenant isolation.
- [ ] Run automated component/browser smoke and E2E coverage where repeatable.
- [ ] Give the owner the manual checklist for real browser, provider and device tests.
- [ ] Run focused tests, full backend suite, Pint, four builds and security scans.
- [ ] Update roadmap, AGENTS.md and task proof; commit and push only T-521 files.

# Next gated work

- T-522: pilot tenant, seed data, domain-like topology and automated acceptance.
- T-523: operational restore drill with real target, RPO/RTO and owner sign-off.
- F-001/F-002/F-003 are proposed follow-up items in `tasks/plan.md` and
  `docs/v1/10-future-and-decisions.md`; they are not active yet.

`.php/php.ini` remains the user's unrelated unstaged local change. It must not
be staged, committed, reset or deleted by an agent.

## T-524 — PostgreSQL test environment

### T-524-A — Provisioning and safety (DONE)

- [x] Create isolated `beta_bos_test` PostgreSQL database.
- [x] Fail closed if test configuration targets `beta_bos` or production.
- [x] Safety checks: driver=pgsql, database=beta_bos_test, APP_ENV=testing.
- [x] Runtime proof: 544 tests, 0 PDO errors, 295 passed on PostgreSQL.

### T-524-B — Test-only domain config (DONE, 1 bug remains)

- [x] Add PLATFORM_BASE_DOMAIN and domain vars to phpunit.pgsql.xml.
- [x] Add CORS_ALLOWED_ORIGINS and SANCTUM_STATEFUL_DOMAINS.
- [x] Reduce failures from 249 to 1 (234 env-only failures resolved).
- [x] Proof: 544 tests, 2382 assertions, 543 passed.

### T-524-C — Audit log subject_id fix (DONE)

- [x] Fix SettingsController: composite string → numeric tenant_id.
- [x] Add regression tests: numeric subject_id, key in metadata, tenant isolation, no secrets.
- [x] Proof: 548 tests, 2403 assertions, 0 failures, PostgreSQL suite GREEN.
