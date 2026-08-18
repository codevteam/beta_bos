#!/usr/bin/env bash
set -euo pipefail

: "${DEPLOY_ENV:?DEPLOY_ENV is required}"
: "${RELEASE_BUNDLE:?RELEASE_BUNDLE is required}"
: "${DEPLOY_TARGET:?DEPLOY_TARGET is required}"
: "${DEPLOY_ADAPTER:?DEPLOY_ADAPTER is required}"
: "${MEDIA_BRIDGE_TENANT:?MEDIA_BRIDGE_TENANT is required}"
: "${MEDIA_BRIDGE_SECRET:?MEDIA_BRIDGE_SECRET must come from the protected environment}"

case "${DEPLOY_ENV}" in
  staging|production) ;;
  *) echo "[deploy-release] invalid environment" >&2; exit 2 ;;
esac

if [[ ! -f "${RELEASE_BUNDLE}" ]]; then
  echo "[deploy-release] release bundle not found" >&2
  exit 2
fi

if [[ ! "${MEDIA_BRIDGE_TENANT}" =~ ^[a-z0-9][a-z0-9-]{0,62}$ ]]; then
  echo "[deploy-release] media bridge tenant scope is invalid" >&2
  exit 2
fi

if [[ ! -x "${DEPLOY_ADAPTER}" ]]; then
  echo "[deploy-release] external deployment adapter is unavailable; configure a protected runner adapter" >&2
  exit 3
fi

# The adapter owns the target-specific transport. Secrets stay in the process
# environment and are never passed as command-line arguments or printed.
exec "${DEPLOY_ADAPTER}" deploy \
  --environment "${DEPLOY_ENV}" \
  --target "${DEPLOY_TARGET}" \
  --media-tenant "${MEDIA_BRIDGE_TENANT}" \
  --bundle "${RELEASE_BUNDLE}"
