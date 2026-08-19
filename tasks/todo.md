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
- [x] Complete T-520 and keep T-521 as the active next task.
