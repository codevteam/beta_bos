# Store Admin App

**Vue 3 + TypeScript + Vite** — Owner panel for managing catalog (products, variants, media, categories).

## Scope

- Login / Register (Sanctum session cookie + CSRF)
- Product CRUD (create, edit, list, publish/draft/archive)
- Variant management (SKU, price, compare-at price, stock, status)
- Media upload, list, detach, reorder (drag-and-drop up/down)
- API Key management (create, list, revoke with scopes)
- Category selection
- RTL Persian UI, mobile-responsive, Tailwind CSS

## Commands

```bash
cd apps/store-admin
npm install
npm run dev      # dev server on :5173 (proxies /api, /sanctum, /login to backend)
npm run build    # production build to dist/
npm run preview  # preview production build
```

## Structure

```
src/
├── main.ts           # App entry
├── App.vue           # Root component (header nav, RouterView)
├── router/index.ts   # Routes: /login, /register, /products, /products/new, /products/:id, /api-keys
├── http.ts           # Axios clients: api (/api/v1), webAuth (auth origin) for session auth
├── i18n/             # fa/en translation bundles
├── types.ts          # Product, Category, Variant, Media types
└── views/
    ├── LoginView.vue
    ├── RegisterView.vue
    ├── ProductsView.vue
    ├── ProductFormView.vue
    └── ApiKeysView.vue
```

## Auth

- **Session-based** (Sanctum cookie + CSRF). Uses `/sanctum/csrf-cookie`, `/login`, `/register`, `/logout` on web middleware.
- `api` client: `baseURL: /api/v1`, `withCredentials: true`, reads `XSRF-TOKEN` cookie.
- `webAuth` client: baseURL from `VITE_AUTH_BASE_URL` (empty = same-origin), same credentials, used for login/register/logout.
- Auth guard on `/products*`, `/api-keys` redirects to `/login` if unauthenticated.

## API Contract

Consumes **store admin endpoints** (tenant resolved from Host, requires active membership):

| Endpoint | Auth | Description |
|----------|------|-------------|
| `GET /api/v1/store/categories` | tenant.member | List categories |
| `POST /api/v1/store/categories` | owner,manager,editor | Create category |
| `GET /api/v1/store/products` | tenant.member | List products |
| `POST /api/v1/store/products` | owner,manager,editor | Create product |
| `PATCH /api/v1/store/products/{id}` | owner,manager,editor | Update product |
| `POST /api/v1/store/products/{id}/variants` | owner,manager,editor | Create variant |
| `PATCH /api/v1/store/products/{id}/variants/{vid}` | owner,manager,editor | Update variant |
| `DELETE /api/v1/store/products/{id}/variants/{vid}` | owner,manager,editor | Delete variant |
| `GET /api/v1/store/products/{id}/media` | tenant.member | List media |
| `POST /api/v1/store/products/{id}/media` | owner,manager,editor | Upload media |
| `DELETE /api/v1/store/products/{id}/media/{mid}` | owner,manager,editor | Detach media |
| `PATCH /api/v1/store/products/{id}/media/reorder` | owner,manager,editor | Reorder media |
| `GET /api/v1/store/api-keys` | owner | List API keys |
| `POST /api/v1/store/api-keys` | owner | Create API key (returns plain key once) |
| `DELETE /api/v1/store/api-keys/{id}` | owner | Revoke API key |

**Tenant identity** comes exclusively from request Host via `tenant.resolve`. Never send `tenant_id` from client.

## Routes

| Path | Component | Auth |
|------|-----------|------|
| `/` | Redirect → `/products` | — |
| `/login` | LoginView | public |
| `/register` | RegisterView | public |
| `/products` | ProductsView | required |
| `/products/new` | ProductFormView | required |
| `/products/:id` | ProductFormView | required |
| `/api-keys` | ApiKeysView | required |

## Localization

- No hardcoded Persian strings. All UI text via `t('key')` from `src/i18n/fa.ts` and `en.ts`.
- Add new keys to both files.

## Boundaries

- **Does not** handle orders (view-only in backend tests, not in UI yet).
- **Does not** send `tenant_id` from client.
- **Does not** execute pricing/inventory logic (backend only).
- **Does not** expose `storage_key`, tokens, or secrets in UI.

## Testing

Backend acceptance tests: `OwnerPanelTest` (17 tests), `AppSeparationAcceptanceTest` (29 tests), `LocalizationContractTest` (2 tests).

Run from backend:
```powershell
php artisan test --filter=OwnerPanelTest
php artisan test
vendor\bin\pint --test
```

## Deployment

Same-origin with Laravel backend under `/panel/`. Built assets served from `public/panel` or CDN. Vite dev proxy configured for local development (`base: '/panel/'`).

## Extending

- Add new pages under `src/views/` and register in `router/index.ts`.
- Add translation keys to `src/i18n/fa.ts` and `en.ts`.
- Keep components small and API-driven.
- All mutations go through `/api/v1/store/*` endpoints.