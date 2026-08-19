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
- [x] Complete repository-owned T-519 and keep T-520 as the next task.
