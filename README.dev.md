# Beta BOS Development Environments

The development environment uses two compose projects:

- `docker-compose.core.yml`: shared edge, API, site, platform admin, PostgreSQL and Redis.
- `docker-compose.store1.yml`: independent store gateway, storefront, store admin and media bridge.

The gateway is the only public entry point. It does not create a second API.
Requests under `/api` on a store domain are proxied to the same `api` service and
the original store host is preserved for tenant resolution.

## Graphify knowledge-graph workflow

Graphify is the repository's source-navigation and dependency-analysis aid. Its
installed instructions are [`.codex/skills/graphify/SKILL.md`](.codex/skills/graphify/SKILL.md),
and its generated data is under `graphify-out/`.

This policy applies to every coding agent and development tool working in this
repository:

1. Before investigating unfamiliar code or answering architecture, dependency,
   caller, consumer, or impact questions, read the installed Graphify skill and
   query the existing graph when it is relevant.
2. Use the graph to identify the smallest relevant set of files and
   relationships before broad manual source exploration. Do not repeatedly
   rediscover established relationships by scanning unrelated directories.
3. Verify security-sensitive, runtime-dependent, configuration-dependent, and
   behavior-dependent conclusions directly against source code and relevant
   tests. The graph is navigation evidence, not proof of runtime behavior.
4. Never claim to have queried or used Graphify unless it was actually used.
   Never expose secrets or include `.env` contents in reports, graph outputs,
   prompts, or commits.

`AGENTS.md` is the only repository-native agent instruction file currently
present. Agents that discover it must follow its Graphify rules. Other tools or
agents that do not automatically read `AGENTS.md` must be explicitly directed
to read both that file and this section before repository work. No separate
Claude, Cursor, Gemini, or Copilot instruction file is currently maintained;
do not assume unsupported integrations exist.

### Completion and graph maintenance

After implementation and relevant tests, every coding agent must review its
final changes for graph relevance. If code, symbols, dependency relationships,
or other graph-indexed artifacts changed, run the repository update command:

```text
graphify update
```

Wait for completion and verify that the expected outputs in `graphify-out/`
(including `graph.json`, `manifest.json`, and `GRAPH_REPORT.md` when produced)
were refreshed. If the command fails or is unavailable, report that explicitly;
do not say the graph is current. Retry only when appropriate, or document the
blocker.

For documentation-only changes, update Graphify only if the changed document is
covered by the graph workflow or changes graph-indexed content. Always review
the final Git diff. Generated graph artifacts must not be committed unless an
explicit repository policy requires them. The final development summary must
state whether graph maintenance was not needed, succeeded, or failed.

Add these entries to the Windows hosts file as administrator:

```text
127.0.0.1 beta-bos.test api.beta-bos.test admin.beta-bos.test
127.0.0.1 store1.test panel.store1.test media.store1.test
```

## Test database policy

PostgreSQL 16 is the application runtime and the **only** accepted backend test
database. SQLite is **not** a supported backend test database and is retired as
a test path.

The mandatory test database is `beta_bos_test`. It is a separate, resettable
PostgreSQL database with its own credentials. Never point tests at the
development database `beta_bos` or at production.

Official test command (PostgreSQL):

```bash
cd backend
bash scripts/setup-test-db.sh                 # provisions beta_bos_test safely
php artisan test --configuration phpunit.pgsql.xml
```

`backend/phpunit.xml` is the default PHPUnit config and now also targets
PostgreSQL `beta_bos_test`; `backend/phpunit.pgsql.xml` is the explicit,
canonical CI/test config. Both are guarded by `tests/TestCase.php` (fail-closed:
refuses non-pgsql, non-`beta_bos_test`, or `APP_ENV=production`) and by
`scripts/setup-test-db.sh` (refuses `beta_bos` and production).

The PostgreSQL suite is production-like proof. The former SQLite path is a
retired legacy path and is no longer an active blocker. See
`tasks/t524-sqlite-transaction-fix.md`.

## Store gateway credential (T-527-B)

Store traffic reaches the API only through the store gateway signer
(`docker/gateway-signer/server.js`). It signs every `/api` and `/sanctum`
request with the T-527-A HMAC contract, strips browser-supplied
`X-Gateway-*`, `X-Tenant-*` and `X-Beta-Bos-*` headers, and forwards only the
allowlisted prefixes (`/api/v1/`, `/sanctum/`). Everything else answers 404 at
the signer.

The credential exists only at runtime:

- The API reads `GATEWAY_SECRETS` (JSON map `public_id => secret`) from its
  process environment. It is never stored in the database, config cache,
  repository or files.
- The signer reads `STORE1_GATEWAY_PUBLIC_ID` / `STORE1_GATEWAY_SECRET` from
  its process environment and refuses to start without them.
- The API, PostgreSQL and Redis live on the internal `beta_bos_api_internal`
  network. Browser-facing containers cannot resolve or reach them; only the
  core edge gateway and the store gateway signer bridge the two networks.
- `api.beta-bos.test` never proxies browser traffic into the API. It answers
  404. Health checks run inside the service network.

Provision the credential (generates a pair, migrates, creates the `store1`
tenant with `store1.test` / `panel.store1.test` domain bindings, and prints
one-time export lines):

```powershell
node scripts/provision-store-gateway.mjs            # generate + provision
node scripts/provision-store-gateway.mjs            # re-run: reuses shell vars, idempotent
node scripts/provision-store-gateway.mjs --force-new  # rotate the credential
```

Keep the printed values only in the shell session or a secret store outside
the repository.

Alternatively, run the one-command launcher after a Docker reset. It keeps the
credential in process memory only and provisions API runtime, database record
and signer from the same values (never printed, never written to disk):

```powershell
$env:STORE1_MEDIA_BRIDGE_SECRET = '<existing runtime bridge secret>'
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\start-store1-gateway-runtime.ps1
```

Then start both stacks from that shell:

```powershell
$env:GATEWAY_SECRETS = '<JSON printed by the provisioning script>'
$env:STORE1_GATEWAY_PUBLIC_ID = '<printed public id>'
$env:STORE1_GATEWAY_SECRET = '<printed secret>'
$env:STORE1_MEDIA_BRIDGE_SECRET = 'local-store1-bridge-secret-32-chars'
docker compose -p beta-bos-core -f docker-compose.core.yml up -d --build
docker compose -p beta-bos-store1 -f docker-compose.store1.yml up -d --build
```

Quick acceptance checks:

```powershell
curl http://store1.test/api/v1/public/products      # 200, signed by the signer
curl http://api.beta-bos.test/api/v1/public/products # 404, browser path rejected
curl http://store1.test/sanctum/csrf-cookie          # 204
```

Related tests: `node --test scripts/gateway-signer.test.mjs
scripts/domain-routing.test.mjs` and the backend
`GatewayRuntimeSecretTest` / `GatewayCredentialContractTest` suites.

## Gateway image pre-load when Docker Hub is unavailable

The core gateway uses the official `caddy:2.9-alpine` image. Do not change its
compose tag to bypass a registry block. If Docker Hub is unavailable, use an
approved image archive from a trusted machine that can pull the official image.

On the trusted machine, record the image digest, create the archive, calculate
its SHA-256, and transfer the archive by an approved internal channel:

```powershell
docker pull caddy:2.9-alpine
docker image inspect caddy:2.9-alpine --format '{{index .RepoDigests 0}}'
docker save --output caddy-2.9-alpine.tar caddy:2.9-alpine
Get-FileHash .\caddy-2.9-alpine.tar -Algorithm SHA256
```

On the development machine, validate and load the archive before starting core:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\preload-dev-gateway-image.ps1 `
  -ArchivePath C:\approved-images\caddy-2.9-alpine.tar `
  -Sha256 <approved-sha256>
```

The script accepts only an archive with the expected checksum and exact project
tag. It does not change compose files, image tags, containers, databases, media
or volumes. `Bypass` applies only to this PowerShell process. It does not change
the system execution policy. Do not use an unapproved public mirror.

The core gateway is the shared local edge on port 80. It routes the independent
store gateway for `store1.test`, `panel.store1.test`, and `media.store1.test`.
The store gateway routes `/api` and `/sanctum` to the central API and preserves
the store Host header for tenant resolution.

Stop without deleting volumes:

```powershell
docker compose -p beta-bos-store1 -f docker-compose.store1.yml down
docker compose -p beta-bos-core -f docker-compose.core.yml down
```

`down` preserves volumes. Do not use `down -v` or `docker volume prune` for this
environment. PostgreSQL, Redis and media volumes contain development data and
are not disposable by default.

## PostgreSQL Access (Navicat / DBeaver)

The PostgreSQL container exposes port **5432** on the host for local tools.

| Field | Value |
|---|---|
| Host | `127.0.0.1` |
| Port | `5432` |
| Database | `beta_bos` |
| Username | `beta_bos` |
| Password | `change-me-local-only` |

> **Note:** Use `127.0.0.1` (not `localhost`) for Windows tools like Navicat.
> The hostname `postgres` only works from other containers on the Docker network.
> Laravel inside the `api` container uses `DB_HOST=postgres` with no host port mapping.

Redis access uses host `127.0.0.1`, port `6379`. The PostgreSQL, Redis, and
media volumes contain persistent development data. `docker compose down`
preserves volumes. Never use `docker compose down -v` or `docker volume prune`
without explicit owner approval.
