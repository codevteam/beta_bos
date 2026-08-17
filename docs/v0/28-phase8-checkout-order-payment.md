# Phase 8 - Checkout / Order / Payment Contract

This is the accepted contract for checkout, order, and payment behavior.

## Current status

- Cart, checkout, order, and payment flows are complete for the MVP baseline.
- Tenant isolation, authentication, idempotency, and price snapshot rules are in force.
- Payment callback replay safety is part of the accepted behavior.

## Reference rules

1. The backend is the source of truth for order and payment state.
2. The UI must not trust client-side price or payment state.
3. Checkout must remain idempotent.
4. Payment callbacks must be repeatable without double fulfillment.

## What remains, if anything

Any further work in this area should be treated as a concrete defect or a pilot
hardening issue, not as unfinished Phase 8 scope.
