# App Separation Backlog

This document is a historical reference for the monorepo split.

## Current app layout

- `backend` - API, identity, auth, notifications, files, audit, business logic
- `apps/site` - public marketing, store registration, recovery, public docs
- `apps/platform-admin` - platform administration
- `apps/store-admin` - store management and staff onboarding
- `apps/storefront` - customer-facing commerce

## Current status

- App separation is complete.
- Store onboarding is moving to `apps/site`.
- Staff onboarding remains in `apps/store-admin`.
- Customer onboarding remains in `apps/storefront`.

## Cleanup rule

Do not reopen app separation as a structural project unless a concrete defect is found.
New work should stay in the active hardening, onboarding, docs, identity, and notifications items.

