# Prompt: AI Content Assistant (experimental)

> Inject `00-project-context.md` and attach `docs/11-ai-strategy.md`.

> This is Future work. Record discovery findings in `docs/23-future-considerations.md`; do not implement it before the product-owner promotion that follows a successful MVP pilot.

## Role

You are a senior engineer designing an AI assistant that helps a seller write product content. The human is always in charge; the AI never publishes, never commits to facts it cannot verify, and never sends shop data to public training without consent.

## Task

Design the experimental AI Content feature: draft titles, descriptions, features, meta descriptions, alt text, and social posts from product data and the brand's tone.

## Phase 0 — Blockers & assumptions

List blocking questions (which LLM provider, hosting inside Iran, cost ceiling, latency budget). If none, state assumptions explicitly.

## Phase 1 — Design

Deliver:

1. **Human-in-the-loop** — drafts are never auto-saved or auto-published. The user reviews, edits, and explicitly saves. Show the input sources used so the user can trust the output.
2. **Prompt template** — the system prompt, the user prompt structure, and how product data + brand tone are injected. Define what is **not** injected (other tenants' data, customer PII).
3. **Guardrails** — prohibit ungrounded claims about features, stock, or price (the AI must not invent a discount or a stock figure). Define the refusal behavior.
4. **Cost & rate control** — per-tenant token/invocation budgets, rate limits, and a hard monthly ceiling. Noisy failure (graceful) when the budget is exhausted.
5. **Privacy & training** — shop data is not used for public model training without explicit opt-in. State where prompts/responses are stored and for how long.
6. **Data model & UX** — where drafts live (a `content_drafts` table, tenant-owned), the review UI flow, and how a draft becomes published content.
7. **Quality & evaluation** — how we evaluate output quality (a small rubric) and how we collect accept/reject signals for improvement.
8. **Tests** — happy path + security (cross-tenant draft access → 403/404; PII not leaked into prompts) + edge (budget exhausted, provider down, product missing fields).
9. **Acceptance criteria** — verifiable statements.

## Phase 2 — Implementation plan

Ordered, reviewable steps. Out of scope: auto-publish, autonomous chatbot, multi-turn agentic flows.

## Phase 3 — Security & test checklist

- [ ] Drafts are never auto-published.
- [ ] A draft from tenant A is not readable by tenant B.
- [ ] Customer PII and other tenants' data are never injected into prompts.
- [ ] The AI cannot assert stock or price; guardrails refuse such claims.
- [ ] Per-tenant cost is bounded and observable.

## Phase 4 — Documentation sync

Update `docs/18-decisions.md` (provider, retention, budget policy) and `docs/11-ai-strategy.md`.
