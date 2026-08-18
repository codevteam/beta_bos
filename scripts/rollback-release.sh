#!/usr/bin/env bash
set -euo pipefail

: "${ROLLBACK_VERSION:?ROLLBACK_VERSION is required}"
: "${DEPLOY_TARGET:?DEPLOY_TARGET is required}"
: "${ROLLBACK_ADAPTER:?ROLLBACK_ADAPTER is required}"

# Accept only an immutable commit SHA or a simple release/tag identifier.
# The allow-list rejects whitespace, control bytes, paths, shell metacharacters,
# leading dashes, and option-like values before the value reaches the adapter.
if [[ ! "${ROLLBACK_VERSION}" =~ ^[0-9a-fA-F]{40}$ && ! "${ROLLBACK_VERSION}" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$ ]] || [[ "${ROLLBACK_VERSION}" == *..* ]]; then
  echo "[rollback-release] invalid rollback version" >&2
  exit 2
fi

if [[ ! -x "${ROLLBACK_ADAPTER}" ]]; then
  echo "[rollback-release] external rollback adapter is unavailable; configure a protected runner adapter" >&2
  exit 3
fi

# The adapter must restore the previous immutable release, then run health and
# smoke checks. It must not run an irreversible migration rollback by default.
exec "${ROLLBACK_ADAPTER}" rollback \
  --environment production \
  --target "${DEPLOY_TARGET}" \
  --version "${ROLLBACK_VERSION}"
