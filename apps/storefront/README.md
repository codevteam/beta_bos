# Storefront App

**Vue 3 + TypeScript + Vite** — Public read-only storefront for customers.

## Scope

- Home page with featured products & categories
- Products listing with search & category filter
- Product detail page (variants, media, price, stock)
- Categories listing
- SEO: sitemap.xml, robots.txt (served by backend)
- RTL Persian UI, mobile-first, Tailwind CSS

## Commands

```bash
cd apps/storefront
npm install
npm run dev      # dev server on :5175 (proxies /api to backend)
npm run build    # production build to dist/
npm run preview  # preview production build
```

## Structure

```
src/
├── main.ts           # App entry
├── App.vue           # Root component (header, footer, RouterView)
├── router/index.ts   # Routes: /, /products, /products/:slug, /categories
├── http.ts           # Axios clients: api (/api/v1, no auth), webAuth (auth origin) for session auth
├── format.ts         # formatPrice() locale-aware helper (toman, Intl)
├── i18n/             # fa/en translation bundles
├── types.ts          # Product, Category, Variant, Media types
└── views/
    ├── HomeView.vue
    ├── ProductsView.vue
    ├── ProductDetailView.vue
    └── CategoriesView.vue
```

## API Contract

Consumes **public read-only endpoints** (tenant resolved from Host):

| Endpoint | Description |
|----------|-------------|
| `GET /api/v1/public/products` | List active products with variants & public media |
| `GET /api/v1/public/products/{slug}` | Product detail (active only) |
| `GET /api/v1/public/categories` | Active categories with products |
| `GET /api/v1/media/{id}` | Public media delivery |
| `GET /sitemap.xml` | SEO sitemap (backend-served) |
| `GET /robots.txt` | SEO robots (backend-served) |

**No auth required.** Tenant identity comes exclusively from the request Host via `tenant.resolve` middleware.

## Localization

- No hardcoded Persian strings. All UI text via `t('key')` from `src/i18n/fa.ts` and `en.ts`.
- Add new keys to both files.

## Boundaries

- **Does not** handle cart, checkout, or payment.
- **Does not** send `tenant_id` from client.
- **Does not** execute pricing/inventory logic (backend only).
- **Does not** expose secrets or API keys.

## Testing

Backend acceptance tests: `CatalogAcceptanceTest` (6 tests), `AppSeparationAcceptanceTest` (29 tests), `LocalizationContractTest` (2 tests).

Run from backend:
```powershell
php artisan test --filter=CatalogAcceptanceTest
php artisan test
vendor\bin\pint --test
```

## Deployment

Same-origin with Laravel backend. Built assets served from `public/panel` or CDN. Vite dev proxy configured for local development.

## Extending

- Add new pages under `src/views/` and register in `router/index.ts`.
- Add translation keys to `src/i18n/fa.ts` and `en.ts`.
- Keep components small and API-driven.