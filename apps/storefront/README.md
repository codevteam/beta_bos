# Storefront App

`apps/storefront` is the customer-facing read-only commerce SPA.

## Purpose

- Show products, categories, and public media.
- Support cart, checkout, orders, and customer account flows.
- Keep customer auth separate from store-admin auth.

## Core Model

- App bootstrap uses `slug + x-store-api-key` when required.
- Public browsing should remain read-only.
- Customer auth uses session-based routes, separate from store-admin.

## Scope

- Home
- Product listing and detail
- Category listing
- Cart
- Checkout
- Orders
- Customer profile
- Customer login / register

## Out of Scope

- Store management
- Staff onboarding
- API key management
- Platform administration

## Commands

```bash
cd apps/storefront
npm install
npm run dev
npm run build
npm run preview
```

## Architecture Notes

- Keep this app tenant-aware and read-only by default.
- Do not expose storage keys or backend secrets.
- Do not trust `tenant_id` from client input.
- Any customer auth flow must remain separate from store-admin auth.

## API Contract

| Endpoint | Purpose |
|----------|---------|
| `GET /api/v1/public/products` | Public product listing |
| `GET /api/v1/public/products/{slug}` | Public product detail |
| `GET /api/v1/public/categories` | Public category listing |
| `GET /api/v1/media/{id}` | Public media delivery |
| `POST /api/v1/cart/items` | Add to cart |
| `POST /api/v1/checkout` | Create order |
| `GET /api/v1/orders` | Customer orders |

## Routes

| Path | Purpose |
|------|---------|
| `/` | Home |
| `/products` | Products |
| `/products/:slug` | Product detail |
| `/categories` | Categories |
| `/cart` | Cart |
| `/checkout` | Checkout |
| `/orders` | Customer orders |

## Localization

- All user-facing text must come from translation keys.
- No hardcoded Persian text in markup.

## Testing

- Backend tests must cover public visibility, tenant isolation, checkout, and customer auth.

## Extending

- Add pages under `src/views/`.
- Keep UI API-driven and tenant-aware.
