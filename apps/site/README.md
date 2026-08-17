# Site App

`apps/site` is the public first-party SPA for Beta BOS.

## Purpose

- Present the product, pricing, FAQ, help, and contact pages.
- Register new stores.
- Recover a store with owner verification and rotate the store API key.
- Provide a public entry point to Swagger/OpenAPI documentation.
- Render a public Swagger UI for the backend contract.

## Core responsibilities

- Store registration creates the owner and the initial management access.
- Store registration returns `slug + api_key`.
- Store recovery can mint a replacement `api_key` after security verification.
- The site is the public home of Beta BOS and must remain usable without auth.

## Suggested route structure

| Route | Purpose |
|------|---------|
| `/` | Landing page |
| `/pricing` | Pricing |
| `/features` | Product features |
| `/faq` | FAQ |
| `/contact` | Contact |
| `/store-register` | Store registration |
| `/store-recover` | Store recovery |
| `/docs` | Public API documentation landing |
| `/docs/openapi` | Swagger/OpenAPI UI entry point |

## Suggested navigation

- Home
- Pricing
- Features
- FAQ
- Contact
- Register store
- Recover store
- Docs

## Suggested page structure

```text
src/
├── main.ts
├── App.vue
├── router/
│   └── index.ts
├── http.ts
├── i18n/
├── types.ts
└── views/
    ├── LandingView.vue
    ├── PricingView.vue
    ├── FeaturesView.vue
    ├── FaqView.vue
    ├── ContactView.vue
    ├── StoreRegisterView.vue
    ├── StoreRecoverView.vue
    ├── DocsIndexView.vue
    └── OpenApiView.vue
```

## Architecture notes

- Keep the app first-party.
- Keep onboarding here so store registration avoids cross-site cookie problems.
- Keep public docs reachable from this app.
- Do not put store staff onboarding here.
- Do not put customer checkout here.
- The docs route should render a usable Swagger UI, not just a text page.

## API expectations

- Store registration and recovery must be backed by explicit backend contracts.
- The backend is authoritative for tenant creation, identity checks, and API key rotation.
- The docs pages should eventually reflect Swagger/OpenAPI output from the backend.
- The store registration flow should return `slug + api_key`.

## Future extensions

- Developer portal
- Status page
- Changelog
- Trial onboarding
- Email preference center
