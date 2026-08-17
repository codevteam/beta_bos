# Store Admin App

`apps/store-admin` is the authenticated management SPA for a single store.

## Purpose

- Manage catalog, media, API keys, orders, settings, and members.
- Support staff self-register and invitation/approval onboarding.
- Use store app bootstrap before user session routes.

## Core Model

- App bootstrap uses `slug + x-store-api-key`.
- User auth uses Sanctum session cookie + CSRF.
- User-centric routes require both app bootstrap and user session.
- `store/info` is the first bootstrap call after local setup.

## Staff Access

- Staff registration belongs here, not in the site app.
- New staff starts as staff/pending until approved by owner or manager.
- Invitation-based onboarding must be supported alongside self-register.

## Scope

- Login / logout
- Staff register / invitation acceptance
- Products, categories, variants
- Media upload, list, reorder, detach
- API keys
- Orders
- Store settings
- Profile

## Out of Scope

- Store creation
- Public marketing pages
- Customer storefront shopping

## Commands

```bash
cd apps/store-admin
npm install
npm run dev
npm run build
npm run preview
```

## Architecture Notes

- Do not send `tenant_id` from the client.
- Prefer API-driven route guards based on bootstrap and session state.
- Store creation and recovery belong in `apps/site`.
- Do not rely on `X-Tenant-Host` unless the backend contract explicitly requires it.

## API Contract

| Endpoint | Auth | Purpose |
|----------|------|---------|
| `GET /api/v1/store/info` | api key | Bootstrap store context |
| `GET /api/v1/store/products` | app + session | List products |
| `POST /api/v1/store/products` | owner/manager/editor | Create product |
| `GET /api/v1/store/categories` | app + session | List categories |
| `POST /api/v1/store/categories` | owner/manager/editor | Create category |
| `GET /api/v1/store/members` | app + session | List members |
| `POST /api/v1/store/members` | owner | Invite or create member |
| `GET /api/v1/store/api-keys` | owner | List API keys |
| `POST /api/v1/store/api-keys` | owner | Create API key |
| `GET /api/v1/store/orders` | app + session | List orders |

## Routes

| Path | Purpose |
|------|---------|
| `/home` | Auth-aware dashboard shell |
| `/setup` | Store bootstrap with slug + api_key |
| `/login` | Staff login |
| `/register` | Staff self-register |
| `/forgot-password` | Password reset request |
| `/reset-password` | Password reset |
| `/products` | Product list |
| `/categories` | Category list |
| `/profile` | Current user profile |

## Localization

- All user-facing text must come from translation keys.
- Avoid hardcoded Persian text in markup.

## Testing

- Backend feature tests must cover bootstrap order, session gating, validation, and tenant isolation.
- Keep frontend route guards aligned with backend auth flow.

## Extending

- Add pages under `src/views/`.
- Keep menu visibility tied to auth/bootstrap state.
- Add translation keys in both language bundles.
