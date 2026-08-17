# Code Review Actions

This document tracks durable code-review actions and architectural corrections.

## Current focus

- Keep app boundaries aligned with `backend`, `site`, `platform-admin`, `store-admin`, and `storefront`.
- Keep store onboarding in `apps/site`.
- Keep staff onboarding in `apps/store-admin`.
- Keep customer onboarding in `apps/storefront`.
- Keep the public API docs entry point in `apps/site`.

## Decisions to preserve

- Store bootstrap uses `slug + api_key`.
- `user_identities` stores tenant and platform identities.
- `identity_key` is deterministic and unique.
- Notifications must support email and in-app in MVP.
- Swagger/OpenAPI is the preferred docs strategy.

## Review rules

- Do not reopen already accepted MVP areas unless a concrete defect exists.
- Any auth, identity, or bootstrap change needs focused tests.
- Any public API change needs docs alignment.

