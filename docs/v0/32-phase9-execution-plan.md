# Phase 9 Execution Plan

## Goal

Turn the accepted MVP into a pilot-ready release by closing the remaining
operational gaps: observability, runbooks, backup/restore, security polish, and
auth/bootstrap coherence across the three apps.

## Priority Order

### P0 - Auth/bootstrap correctness

1. Make `setup` collect and persist `slug` + `api_key`.
2. Bootstrap each app with `store/info` before any user-bound request.
3. Keep app-auth and session-auth separate in router guards and API clients.

**Acceptance**
- `store-admin` and `storefront` do not call `/me` before setup is complete.
- Public routes can load after `setup` and `store/info` without session.
- User routes require both app-auth and session.

### P0 - Observability

1. Verify request IDs, error paths, and logs across backend and all apps.
2. Make smoke checks visible and repeatable.

**Acceptance**
- Request ID is present in backend responses.
- Observability checks cover the active app flows.

### P0 - Runbook and rollback

1. Align deployment and rollback docs with the real release path.
2. Validate escalation and ownership notes.

**Acceptance**
- A release engineer can follow the runbook without guessing.

### P1 - Backup and restore drill

1. Run a production-like restore drill.
2. Record practical RPO/RTO expectations.

**Acceptance**
- Restore path is proven, not only documented.

### P1 - Security checklist cleanup

1. Reconfirm auth, headers, logging, and rate-limit baseline.
2. Mark only truly remaining items as follow-up improvements.

**Acceptance**
- The checklist matches the current code and docs.

### P1 - Release readiness

1. Sync docs, prompts, and backlog wording.
2. Confirm no stale “in progress” wording remains for accepted phases.

**Acceptance**
- All canonical docs describe the same project state.

## Checkpoints

- After P0 auth/bootstrap correctness
- After observability
- Before pilot release

## Notes

- Do not reopen storefront, owner panel, or checkout scope unless a concrete
  defect is discovered.
- Do not introduce new MVP scope during Phase 9.
