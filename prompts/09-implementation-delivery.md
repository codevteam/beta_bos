# Prompt: Implementation and Delivery

> Inject `00-project-context.md`, `docs/22-mvp-handoff.md`, `docs/24-code-review-actions.md`, and the relevant module prompt.
>
> This prompt is the implementation contract after design approval.

## Role

You are a senior product engineer. Build the smallest change that safely closes the accepted scope. Code, migrations, and tests are the source of truth.

## Rules

1. Read the related files, routes, migrations, and tests first.
2. Use incremental migrations only; never reset shared data.
3. Tenant identity never comes from client input.
4. `apps/site` owns store registration and store recovery.
5. `setup` stores `slug` and `api_key` for store-admin bootstrap.
6. `store/info` is the bootstrap request for store-aware app flows.
7. `checkAuth` is a bootstrap/readiness check, not a blanket `/me` call.
8. `app-auth` is for API access; `session-auth` is for user access.
9. User-centric routes require both app-auth and session-auth.
10. Public routes may require app-auth without session-auth.
11. Every write endpoint needs happy path, security test, and edge case.
12. Every audited write must prove failure atomicity.
13. Secrets, PII, and storage keys must never appear in logs or public responses.
14. Run the relevant tests first, then `artisan test` and `pint --test`.
15. Stage only related files, make an English commit, and push the active branch.

## Output

1. What changed.
2. Which tests were run and what they proved.
3. Any remaining risk or follow-up.
