# T-521-A Agent Prompt

```text
Execute only T-521-A from tasks/t521-slices.md: real browser execution.
Do not redo or redesign auth, rate limits, CSP, CORS, request IDs, or media
isolation unless a reproducible regression appears.

Read:
- tasks/t521-slices.md
- backend/playwright.config.ts
- backend/tests/e2e/security-smoke.spec.ts
- AGENTS.md

1. Check whether Chrome or Edge is already installed. Prefer an installed
   browser channel or executable path. Do not download Chromium if a usable
   browser already exists.
2. Start the required Laravel and Vite servers with a repeatable configuration.
3. Run the real page-based Playwright suite. Report the exact command and the
   exact passed, failed, skipped, and duration values.
4. Verify SPA DOM rendering, redirects, console errors, CSP violations, and
   browser CSRF cookie flow. API request-only tests must be reported separately.
5. Do not accept weak results such as status < 500 or [200, 404].
6. If execution is blocked because no browser exists, report BLOCKED with the
   exact missing dependency. Do not claim tests passed and do not perform broad
   code changes.
7. Preserve .php/php.ini as the user's unstaged local change.
8. Update only T-521-A documentation/config if needed, then commit and push.
   Do not run T-521-F yet.
```
