# App Auth and Bootstrap Plan

## Goal

Separate app authentication from user authentication, keep onboarding predictable, and make route/menu behavior clear across `site`, `store-admin`, and `storefront`.

## Shared model

- App auth uses `slug + x-store-api-key`
- User auth uses session
- Store registration happens in `apps/site`
- Staff registration happens in `apps/store-admin`
- Customer registration happens in `apps/storefront`
- `store/info` is the bootstrap call for store-aware app flows

## Menu model

### Site

- Home
- Register store
- Recover store
- Docs
- Contact

### Store-admin

- Home
- Setup
- Login
- Register staff
- Forgot password
- Products
- Categories
- Media
- API Keys
- Orders
- Customers
- Profile
- Logout

### Storefront

- Home
- Products
- Categories
- Cart
- Checkout
- Orders
- Profile
- Login
- Register

## Route gate order

1. Setup gate
2. App-auth gate
3. Session gate
4. Role gate

## Implementation tasks

### Task 1: Bootstrap state

- Add a shared bootstrap state for `slug`, `api_key`, and `store/info`.

### Task 2: Site onboarding

- Build store registration and recovery in `apps/site`.
- Acceptance: store registration returns `slug + api_key`.

### Task 3: Staff onboarding

- Keep staff self-register and invitation/approval flows in `apps/store-admin`.

### Task 4: Customer onboarding

- Keep customer register/login in `apps/storefront`.

### Task 5: API docs

- Add a public docs entry point in `apps/site`.
- Keep Swagger/OpenAPI aligned with backend contracts.

### Task 6: Identity and notifications

- Introduce `user_identities` and deterministic `identity_key`.
- Add tenant-aware notification events for email and in-app delivery.

