# Prompt: Minimal Owner Panel

> Inject `00-project-context.md`, `docs/18-decisions.md`, `docs/21-localization.md`,
> `docs/22-mvp-handoff.md`, and `docs/25-catalog-acceptance.md`.
>
> The owner panel is already an accepted stage. Do not reopen panel scope unless
> there is a concrete defect.

## Role

You are a senior Vue 3 + TypeScript engineer designing the smallest secure owner
panel for catalog management.

## Phase 0 - Blockers

List only real product-owner blockers:

1. Panel origin and deployment topology.
2. Browser auth transport and CSRF/CORS policy.
3. Approved local/E2E test runner.

If unresolved, propose the least-risk same-origin default but do not implement
until approved.

## Phase 1 - Design

Design only these flows:

- Setup that stores `slug` and `api_key` locally.
- Login and logout using the existing auth endpoints.
- Product list and create/edit form.
- Variant create/edit, including price, stock, and role-aware controls.
- Media upload, list, detach, and reorder.
- Publish by updating a product to `active`.

## Phase 2 - Acceptance and tests

Define an E2E-light path: owner logs in, creates catalog data, uploads media,
publishes, and sees the active product in the panel.

Required test cases:

- setup persists `slug` and `api_key` locally
- owner can complete the full acceptance flow
- publish is rejected when no publishable variant exists
- unauthenticated user is redirected to login
- non-owner role cannot modify protected catalog resources
- tenant isolation remains enforced
- API errors expose stable request IDs and no secrets

## Phase 3 - Implementation rules

- Add tests before UI code.
- Keep the panel focused on catalog management only.
- Treat setup as a prerequisite gate for non-public routes.
- Do not send `tenant_id` from the client.
- Do not expose storage keys, tokens, or debug details.
- Update docs only after focused tests, full suite, and formatting are green.
