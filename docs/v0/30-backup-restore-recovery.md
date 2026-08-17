# Backup / Restore and Recovery Drill

**Version:** 1.1.0
**Date:** 2026-08-16

This document is the recovery reference for the current MVP baseline.

## Current status

- PostgreSQL backup policy documented
- Redis backup policy documented
- Media backup policy documented
- Restore procedures documented
- Recovery drill sequence documented

## Remaining Phase 9 verification

1. Run a production-like restore drill in the chosen environment.
2. Confirm the actual RPO and RTO with a full recovery test.
3. Confirm secret backup handling matches the deployment target.

## Recovery rule

Recovery should favor the last known good backup and a clean restore path over
manual database repair unless the incident is explicitly scoped and safe.
