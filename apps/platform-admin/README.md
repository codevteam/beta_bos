# Platform Admin App

`apps/platform-admin` is the internal SPA for managing the Beta BOS platform.

## Purpose

- Manage tenants and platform-wide operations.
- Provide platform-only access to administrative tooling.

## Scope

- Login
- Tenants list
- Tenant creation
- Platform-level oversight and support tools

## Out of Scope

- Store management
- Storefront browsing
- Customer checkout

## Commands

```bash
cd apps/platform-admin
npm install
npm run dev
npm run build
npm run preview
```

## Architecture Notes

- This app uses session-based auth with Sanctum and CSRF.
- Platform admin access is separate from tenant-owned access.
- Do not send `tenant_id` from the client.

## API Contract

| Endpoint | Auth | Purpose |
|----------|------|---------|
| `GET /api/v1/platform/tenants` | platform admin | List tenants |
| `POST /api/v1/platform/tenants` | platform admin | Create tenant |

## Routes

| Path | Purpose |
|------|---------|
| `/` | Redirect to `/tenants` |
| `/login` | Login |
| `/tenants` | Tenant list |

## Localization

- All user-facing text must come from translation keys.

## Testing

- Backend feature tests must cover tenant creation and platform access control.

## Extending

- Add pages under `src/views/`.
- Keep changes platform-only.
