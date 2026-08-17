# Catalog Acceptance

## Current status

Catalog, media, isolation, audit, and delivery are accepted. Failure-injection
coverage for atomicity is already part of the accepted baseline.

## Acceptance summary

- Category, product, and variant CRUD are tenant-scoped.
- Media upload, detach, reorder, public delivery, and signed private delivery
  are covered.
- Storage compensation and audit rollback behavior are already proven.
- Cross-tenant access returns 404.
- Sensitive identifiers are not exposed in public responses.

## What this document is for now

This document is now a stable reference for the accepted Catalog contract. It
should only change if a concrete defect is found in the accepted baseline.

## Related tests

- `CatalogAcceptanceTest`
- `CatalogAtomicityTest`
- `ProductMediaApiTest`
- `ProductVariantApiTest`
