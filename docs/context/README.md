# Agent Management App — Documentation Index

## Current continuation — Phase4R / limited Phase5A (2026-12-08)

Product redesign and resource registries implemented;60 Laravel/703 assertions,48 Python pass/1 Windows skip,2 Markdown and all app gates pass. Approved additive registry migration applied locally after snapshot;15 Ran. Browser desktop/tablet/mobile screenshots verified. Phase4I still pending; only limited Phase5A explicitly authorized, not routing/memory/full Phase5. See [owning checkpoint](checkpoint/personal-ai-os.md) and [independent owner operations](../../connector/OWNER_GUIDE.md); this supersedes older phase/count statements below.


## Latest targeted usability/reliability — 2026-12-08

Devices onboarding/revocation UI, independent connector status/STOP/process lock, distinct heartbeat/permission/Hermes/provider observations, safe429 classification, compact composer6000 chars/7000 UTF-8 bytes implemented/tested. Owner instructions: [runbook](../../connector/OWNER_GUIDE.md). Laravel53/605 assertions; Python48 pass/1 Windows skip; Markdown2 and app gates pass. No provider requests or live enrollment. Phase4I remains pending; Phase5 not started. See current owning checkpoint.


## Latest Phase4I probe — 2026-12-08

One new owner-authorized browser→connector→Hermes admission failed terminal: `auth_permanent`, error contains429, api_calls0, usage unavailable. No inference retry/fallback/OAuth; temporary device revoked/token401 and token removed, runner disabled. Successful real inference/multi-turn/streaming/long-response/cancellation acceptance remains pending. See [current checkpoint](checkpoint/personal-ai-os.md). Phase5 not started.


## Latest continuation — Phase4D–4H, 2026-12-08

Implementation advanced through activity/durable incremental transport, cancellation/recovery UI, projects/context, private file/artifact foundations, preference/device controls, responsive Personal AI OS branding and chat-first routing. All14 local migrations Ran after authorized snapshots; no production changes. Laravel50/569 assertions, Python42 pass/1 Windows skip, Bun2 Markdown tests and app gates pass. No new inference; real streaming/multi-turn/cancellation/long-response Phase4I remains pending. See current [checkpoint](checkpoint/personal-ai-os.md); historical stop-at4C instruction superseded by explicit owner authorization. Phase5 not started.


## Current Phase 4 continuation — 2026-12-08

Owner accepted Phase3 Linux bounded PoC and authorized Phase4. 4A/B foundation and 4C chat UI implemented; successful live response acceptance is BLOCKED by original Hermes/Codex HTTP429 rate_limit (one request,0 reported tokens). Reported reset14:40:21 Asia/Jakarta, not a promise. Real browser conversation creation/submission/persistence/mobile/copy/archive verified; real execution failure shown honestly. No prompt retry or paid fallback. Temporary device revoked/token401 and token removed; runner disabled. 4D–I pending; Phase4 NOT complete. Laravel44/522 assertions, Python41 pass/1 Windows skip, Bun2 Markdown tests and app gates pass. See [current checkpoint](checkpoint/personal-ai-os.md) for exact evidence, durable rollback and continuation. Historical “do not enter Phase4” text below is superseded by owner authorization.


## Current Linux PoC checkpoint — 2026-12-08

Real authenticated browser→Laravel→explicit target HTTPS connector→isolated Hermes→persisted result→browser succeeded. Actual tokens 590 input/12 output/602 total; quota and charged cost unavailable. Original completion recovery replay passed without resubmission. Separate real cancellation reached acknowledged interrupt + terminal/interrupted; stale-generation retry is deterministic-test evidence. Temporary device revoked/token401 and private token file removed. Monitoring remains execution-disabled by default.

Final checks: 37 Laravel tests/421 assertions; Python31 pass/1 Windows skip; Pint/typecheck/build/diff pass. See [Phase 3 acceptance evidence](../PHASE3_ACCEPTANCE.md) for §35 mapping, diagnostics and explicit limitations. Final events-panel addition has automated checks, not final browser QA. Lost create/settled-submit receipt recovery can still require manual review; never retry unknown prompts. Windows deferred. Do not automatically enter Phase4. No commit/push performed.

## Historical baseline

Latest verified: durable connector result journal/re-delivery slice; 34 Laravel tests/406 assertions and Python 23 passed/1 Windows skip; app gates pass. User seed existence/password match previously checked, no seed rerun. Phase 3 still incomplete; current checkpoint/handover owns next session-identity recovery and browser/cancellation gates.

Latest 2026-12-08: local-only configurable UserSeeder added/tested; bounded Hermes pipe capture tested. Laravel 34/406 assertions; Python 19 passed/1 Windows skip; app gates pass. No live seed or model prompt. See current handover for setup and remaining browser/recovery/cancellation gates.

## Current continuation — 2026-12-08

Phase 3 Linux remains IN PROGRESS, not full PoC acceptance. Latest verified slice: authenticated web submission (`GET /tasks/create`, `POST /tasks`) queues through the existing owner-scoped idempotent Foundation service and redirects to the existing owner-only result view. Sidebar exposes New task. Session/CSRF, HTTPS, no-store, bounded payload and 5/min throttle remain enforced; no connector or model starts from the form. Original recovered Hermes task is not replayed.

Verification: 31 Laravel tests / 394 assertions; Python 17 passed / 1 Windows-native skipped; typecheck, build and Pint pass. Existing >500kB build warning remains. Live unauthenticated HTTPS GET redirects 302 to login. Authenticated browser interaction/responsive QA and successful live submission profiling remain unverified (optimize_route returned zero samples). No migration, installation, provider prompt, credential changes, production change or additional expense.

Next: use an owner-authorized browser session to verify submission→pending/result at mobile and desktop widths and capture request lenses/profiling. Then complete bounded streaming capture, durable automatic original-session recovery, usage and acknowledged cancellation before declaring §35 accepted. Windows vault/runtime/ACL remains separately deferred. Do not advance Phase 4 or repeat original execution.


Last reconciled: 2026-12-07 (blueprint alignment: Laravel controller/strict-model structure + shadcn `base-nova` / `@base-ui/react` UI blueprint).

This file is the canonical index for current project state. Module checkpoints own current capability, constraints, operational readiness, and remaining work. Dated plans or reports are historical references, not authoritative status sources.

## Current working-tree reconciliation — 2026-12-07

- [Platform Checkpoint](checkpoint/platform.md) owns Laravel backend blueprint (`HomeController`, `DashboardController`, `Model::shouldBeStrict`, `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets`, `FortifyServiceProvider`, `User` 2FA/Passkey traits, `routes/web.php`) and Lerd site runtime (`agent-management-app.test`).
- [Database Checkpoint](checkpoint/database.md) owns the MySQL schema (`agent_management_app`), PHPUnit SQLite `:memory:` test configuration, and all 5 applied migrations (`0001_01_01_000000` through `2026_12_07_045439`).
- [Frontend Checkpoint](checkpoint/frontend.md) owns the `shadcn` `base-nova` (`@base-ui/react`) UI blueprint (`components.json`, `app.css` + `web-theme.css`, `components/ui/*`, `components/sidebar/*`, `PageHeader`, `SummaryCard`, `StatusBadge`, `TableState`, `AppErrorBoundary`, `FormField`, `AppLayout`, `AuthLayout`, and starter pages).
- Repository governance and canonical blueprint directory structure documented in `AGENTS.md`, `CLAUDE.md`, and `docs/context/`.

Summary of repository-wide validation gates:
- Typecheck (`bun run typecheck`): passed (0 errors)
- Build (`bun run build`): passed (Vite 8.4.1, `public/build/` generated cleanly in 1.09s)
- Formatter (`vendor/bin/pint --test` via Lerd): passed
- Tests (`php artisan test` via Lerd): 7 passed / 0 skipped / 0 failed (53 assertions)

## Checkpoint Registry

| Module | Checkpoint File | Core Ownership | Current Status |
| :--- | :--- | :--- | :--- |
| **Platform** | [platform.md](checkpoint/platform.md) | Backend blueprint, Inertia middleware, Fortify auth, Lerd runtime | Active |
| **Database** | [database.md](checkpoint/database.md) | Schema definitions, migrations, factories, test DB config | Active |
| **Frontend** | [frontend.md](checkpoint/frontend.md) | Vite, TypeScript, React 19, shadcn `base-nova`, Inertia pages | Active |

## Handoff & Branch Context

Current workspace: existing Git repository; discovery audit verified clean initial working tree and HEAD `20a2381a19e3fa37e62aa9bcc97d54050e21a84f`. Do not initialize or replace Git.
Both backend Laravel and frontend Inertia React blueprints are finalized and verified; ready for Agent Management domain module development once product specifications are provided.

## Personal AI OS — initial mission (2026-12-07)

- [Personal AI OS checkpoint](checkpoint/personal-ai-os.md) owns discovery, integration readiness and milestone boundaries.
- [Master plan and documentation ownership](../MASTER_PLAN.md) routes requirements, architecture, security, test evidence, roadmap and handover without duplicating documents.
- [Canonical complete user specification](../specs/personal-ai-os-v1.md) is the product reference; current mission is limited to Phase 0/1 (§42).
- Current rerun: typecheck/build/Pint pass; 7 tests, 53 assertions. Build emits a >500 kB chunk warning. See [actual evidence](../PROGRESS.md).
- Discovery report delivered; Hermes runtime/authentication, native skill inheritance and real provider execution remain pending. No domain implementation is authorized by discovery alone.

### Hermes validation follow-up

Installation scope approved. Isolated v0.23.6 CLI is partly verified, full installer failed at Node products; no real inference or provider authentication yet. Latest [progress evidence](../PROGRESS.md) and [checkpoint](checkpoint/personal-ai-os.md) supersede the earlier not-installed observation. App verification gates passed again.

Hermes product-stage recovery: dependency helper and official products stage now exit 0; TUI/web builds and launcher publication succeeded. OAuth owner approval and real inference remain pending. Latest progress/checkpoint supersede the earlier failed-install status.

### Current accepted milestone

P0 restricted local inference passed: Hermes + isolated OAuth + explicit openai-codex/gpt-6-sol returns real output, zero tools configured, no tool events; runtime usage recorded. Current checkpoint/handover supersede historical pending-auth/inference entries above. Next: cancellation/timeout/recovery and gateway lifecycle validation. No Phase 2 or full web PoC yet.

### Phase 2A foundation

Internal schema/service added and tested (11 tests/67 assertions); migration file NOT applied to MySQL. HTTP device API and connector remain pending. Hermes execution is a separate gate, not a prerequisite to all foundation work. See current checkpoint and latest PROGRESS entry.

Phase 2B owner-managed enrollment/device API tested: 16 tests/123 assertions; no MySQL migration applied. Live route acceptance/profile remains pending schema approval; manual provisioning is distinct from future pairing-code onboarding.

Phase 2C pairing/exchange implemented and tested (19 tests/146 assertions). Code once-only/5-minute expiry; migration unapplied; live MySQL concurrency acceptance pending. Next slice: task/event/completion/checkpoint API; real Hermes execution remains gated separately.

Phase 2D API delivery implemented/tested (22 tests, 201 assertions): claim, event, checkpoint and completion with lease/fencing/idempotency. Migration unapplied; live MySQL/concurrency not accepted. Next: read/reconciliation contract and connector foundation, not Hermes execution.

Phase 2E read/reconciliation API tested (25 tests/287 assertions): scoped immutable recovery snapshot by claim UUID. No migration run. Next connector offline-outbox foundation; live MySQL profiling and real Hermes execution remain unaccepted separate gates.

Current phase: Phase 2 in progress. Connector library added with 5 Python tests; app gates remain 25 tests/287 assertions. No live migration or Hermes execution integration. See checkpoint for remaining phase acceptance.

Connector POSIX onboarding/protected storage/monitor runtime/local capability discovery tested (10 Python tests); 25 Laravel tests/287 assertions remain passing. No task execution. Windows secure credential backend and hub capability sync/E2E still pending; do not mark all Phase 2 accepted. No migrations run.

Capability sync implemented/tested (28 Laravel tests/330 assertions, 10 Python tests). Phase 2→3 readiness audit in latest PROGRESS: real MySQL/HTTPS validation blocked by unapplied migrations, Windows secure backend and execution/lifecycle permission contract still pending. No phase advancement justified yet; no migrations run.

Local migration restriction superseded by explicit user approval: snapshot taken, pending migration applied; all 9 Ran. MySQL transactional service roundtrip passed. Owner task API/terminal release/permission boundary added. 29 Laravel tests/338 assertions +12 Python tests pass. Remaining Phase 2 acceptance: Windows secure backend/device, concurrent MySQL, real HTTPS connector-hub validation. Hermes not connected.

Phase 2 Linux integration acceptance now verified: two-worker MySQL claim/exchange contention and real HTTPS connector-hub roundtrip passed; fixtures cleaned. Windows backend code exists but native test skipped on Linux (Python 13 pass/1 skip); actual Windows runtime/vault/state ACL remains the cross-platform blocker. No Phase 3 advancement.

Owner separated Windows verification gate; Phase 3 Linux experiments authorized. Opt-in adapter implemented, real run timed out (unknown outcome, checkpoint retained), NOT PoC acceptance. Windows remains unverified; continuation at docs/WINDOWS_HANDOVER.md. Next diagnose original admission/recovery, not duplicate execution.
