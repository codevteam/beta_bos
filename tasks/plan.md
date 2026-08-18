# T-518 Deployment Pipeline Plan

## Overview

Add a repository-owned CI quality gate and a guarded deployment workflow for the
Laravel API, site, store-admin, storefront, and tenant media bridge. The
workflow builds immutable artifacts, validates deployment boundaries, separates
staging from production, deploys in dependency order, and exposes a manual
rollback path without placing secrets in the repository or frontend bundles.

## Architecture decisions

- GitHub Actions is the pipeline entry point because the repository already has
  a GitHub remote and an existing workflow.
- CI creates artifacts only. Production deployment is manual and requires an
  environment named `production` plus an external deployment command supplied by
  the operator. The repository cannot prove a real host or secret store.
- A checked-in Node validation script tests workflow invariants without adding a
  YAML parser dependency.
- Frontend artifacts use the four existing workspace builds. The deploy target
  includes the three requested frontend apps; `platform-admin` remains in CI
  because it is a supported repository app and is not a new product feature.
- The media bridge is a separate artifact and receives its secret only from the
  deployment environment. The browser never receives bridge credentials.

## Task list

1. Add failing deployment-config tests and the validator.
2. Add CI quality gates, secret scanning, artifact validation, and environment
   separation.
3. Add guarded deployment and rollback workflows with explicit ordering.
4. Document variables, order, rollback, boundaries, blockers, and proof.

## Verification checkpoints

- Focused Node deployment-config tests pass.
- Backend focused test, full test suite, Pint, and all four frontend builds pass.
- Workflow/config validation and secret scan pass.
- Git diff, status, branch, remote, commit, and push are verified.

## Risks

| Risk | Mitigation |
|---|---|
| Production target is not configured | Keep deploy manual and fail closed when required variables are absent. |
| Secret leakage in logs or bundles | Use GitHub environment secrets, masked variables, and a bundle scan. |
| Cross-tenant media access | Keep one bridge boundary per tenant and validate bridge endpoint policy. |
| Migration failure | Run migrations before application traffic and document rollback preconditions. |

## External blockers

- A real production runner/host, registry, DNS/TLS, and secret store are not
  present in the repository. The workflow can validate and package the release,
  but a real deployment remains blocked until the operator configures these.
