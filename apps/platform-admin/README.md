# Platform Admin App

**Vue 3 + TypeScript + Vite** — Platform-wide administration (tenant management).

## Scope

- Login (Sanctum session cookie + CSRF, platform admin only)
- Tenants list (GET `/api/v1/platform/tenants`)
- Create tenant with owner, store, subdomain (POST `/api/v1/platform/tenants`)
- RTL Persian UI, Tailwind CSS

## Commands

```bash
cd apps/platform-admin
npm install
npm run dev      # dev server on :5174 (proxies /api, /sanctum, /login to backend)
npm run build    # production build to dist/
npm run preview  # preview production build
```

## Structure

```
src/
├── main.ts           # App entry
├── App.vue           # Root component (header nav, RouterView)
├── router/index.ts   # Routes: /login, /tenants
├── http.ts           # Axios clients: api (/api/v1), webAuth (auth origin) for session auth
├── i18n/             # fa/en translation bundles
├── types.ts          # Tenant, User types
└── views/
    ├── LoginView.vue
    └── TenantsView.vue
```

## Auth

- **Session-based** (Sanctum cookie + CSRF). Uses `/sanctum/csrf-cookie`, `/login`, `/logout` on web middleware.
- `api` client: `baseURL: /api/v1`, `withCredentials: true`, reads `XSRF-TOKEN` cookie.
- `webAuth` client: baseURL from `VITE_AUTH_BASE_URL` (empty = same-origin), same credentials, used for login/logout.
- Platform admin routes require `is_platform_admin` user flag (checked by `RequirePlatformAdmin` middleware).
- Auth guard on `/tenants` redirects to `/login` if unauthenticated.

## API Contract

Consumes **platform admin endpoints** (no tenant context, platform admin only):

| Endpoint | Auth | Description |
|----------|------|-------------|
| `GET /api/v1/platform/tenants` | platform.admin | List all tenants |
| `POST /api/v1/platform/tenants` | platform.admin | Create tenant (slug, name, owner_email, store_name, timezone, locale) |

**No tenant resolution** — platform admin operates outside any tenant context.

## Routes

| Path | Component | Auth |
|------|-----------|------|
| `/` | Redirect → `/tenants` | — |
| `/login` | LoginView | public |
| `/tenants` | TenantsView | required (platform admin) |

## Localization

- No hardcoded Persian strings. All UI text via `t('key')` from `src/i18n/fa.ts` and `en.ts`.
- Add new keys to both files.

## Boundaries

- **Does not** access store/admin endpoints.
- **Does not** send `tenant_id` from client.
- Platform admin cannot access store routes (enforced by middleware).

## Testing

Backend acceptance tests: `PlatformTenantTest` (4 tests), `AppSeparationAcceptanceTest` (29 tests), `LocalizationContractTest` (2 tests).

Run from backend:
```powershell
php artisan test --filter=PlatformTenantTest
php artisan test
vendor\bin\pint --test
```

## Deployment

Same-origin with Laravel backend under `/admin/`. Built assets served from `public/admin` or CDN. Vite dev proxy configured for local development (`base: '/admin/'`).

## Extending

- Add new pages under `src/views/` and register in `router/index.ts`.
- Add translation keys to `src/i18n/fa.ts` and `en.ts`.
- Keep components small and API-driven.
- All platform admin mutations go through `/api/v1/platform/*` endpoints.