# Handover — Personal AI OS

## Phase4R + limited Phase5A — 2026-12-08

Chat-first product shell/composer/drawers and device onboarding refined; owner-scoped provider/account-metadata/model registries and supported-path chat selector implemented. Owner approved snapshot + additive local migration (15 Ran); no credentials stored or provider requests.60 Laravel tests/703 assertions,48 Python pass/1 Windows skip,2 Markdown tests and typecheck/build/Pint/diff pass. Desktop/tablet/mobile dark/light inspected with screenshots; request lenses clean, no slow routes. Phase4I real inference/multi-turn/streaming/cancellation/recovery remains pending; no full Phase5 scope. Full evidence and continuation: [Personal AI OS checkpoint](context/checkpoint/personal-ai-os.md); operations: [owner guide](../connector/OWNER_GUIDE.md).


## Owner operation and targeted reliability — 2026-12-08

Use [connector/OWNER_GUIDE.md](../connector/OWNER_GUIDE.md). Open `/devices` → confirm password → create one-time code. In a normal terminal at project root, run `python3 -m connector.runtime onboard --hub https://agent-management-app.test`, then `python3 -m connector.runtime run`. No Codex session or new installation is required. `status` reads local state; Ctrl+C or `stop` stops monitoring. Do not remove STOP or unknown journals without original-session review. Monitoring never executes queued messages; execution remains trusted opt-in + explicit task UUID only.

Devices UI distinguishes connectivity from execution permission, Hermes observation and last provider observation. Temporary429 is not automatically invalid authentication, even if Hermes labels it auth_permanent; no OAuth repair/retry performed. Composer compacted, supports6000 chars/7000 bytes with unchanged total context/HTTP caps.

Gates passed: Laravel53/605 assertions, Python48 pass/1 Windows skip, Markdown2 and app gates. Real owner enrollment not performed; standalone monitor lifecycle used an explicit deterministic hub double. See [PROGRESS](PROGRESS.md) for evidence and [checkpoint](context/checkpoint/personal-ai-os.md) for boundaries. Phase4I real inference/streaming/cancellation/recovery pending. No Phase5, migration, provider call, spend, commit/push.


## Phase4I controlled real-path probe — 2026-12-08

Owner authorized a new minimal test and one temporary local device. Authenticated browser created conversation `9abe215a-3d71-40f1-b211-6790f04d7fef` and submitted NEW task `55e45474-c48e-4596-9936-0273a1fe5764` (ORBIT-731 Markdown/code probe); unrelated user work untouched. One prompt admission only, no inference retry/account switch/OAuth/fallback/spending.

Original attempt `59625497-24da-4ace-aeaa-458f38acbbd6`, Hermes session `local-32d87c7b94007da84c46570aa1b00b13a5201c229504c614679d59d4027ad96e`, admission `de1dc7003e334b1394d9b9037dd23085`. Original terminal receipt: **failed, failure_reason=auth_permanent; error contains429; api_calls=0; usage={} (unavailable, not zero); no reset timestamp**. Do not claim a fresh model HTTP call reached the provider or that inference succeeded. Read-only original-session inspection performed once for diagnosis, never resubmission. Stream updates0, claims0 and outbox0 after failed-result synchronization/release. Browser showed Running→Failed honestly. Screenshot `/tmp/phase4i-provider-blocked.png`.

Cleanup completed: temporary device revoked, old token verified HTTP401, private token removed, runner config disabled and STOP set. Noncredential private journal `/tmp/personal-ai-os-phase4i-_pj64opk` retained; not a durable backup. No code/schema changes; prior automated50 Laravel/569 assertions,42 Python pass/1 Windows skip and2 Markdown tests remain historical evidence, not rerun unnecessarily. No commit/push. Backend optimize_route200 samples/no slow route flags.

**Phase4I remains blocked on provider/auth availability.** Successful inference, real multi-turn/context, streaming, long response, interrupted delivery and active cancellation acceptance remain pending. No repeated availability probing or scheduled retry. Next owner-controlled step is resolve provider/auth availability without circumvention, then minimum fresh acceptance work. Do not replay unknown work or advance Phase5.


## Phase 4D–4H implementation checkpoint — 2026-12-08

Owner explicitly authorized continuing unrelated development despite provider429. This supersedes the older instruction to stop at4C. No provider inference, account switch, OAuth, paid fallback or spending occurred in this continuation. No commit/push. Existing user task `7ec88c9b-b6d7-4d40-aca8-9e99478ec153` was observed pending in browser and left untouched.

- **4D:** durable bounded progress ingestion (512 ordered updates,4096 UTF-8 bytes/update,256KiB aggregate), task/device/attempt/lease fences and idempotency. Connector persists replay epoch/cursor + deltas atomically in SQLite, uses installed Hermes `session.events.since`/`message.delta` contract, and retries delivery—not inference. Replay gaps disable partial capture; final original receipt remains authoritative. Browser uses actual partial text with5s polling fallback, never simulated tokens. Source contract inspected; real stream acceptance remains pending.
- Cancellation UI distinguishes request, acknowledged interrupt and terminal settlement. Never-claimed pending work cancels atomically without claiming Hermes interruption. Active requests are reconciled by original runner; unknown work stays fenced with recovery guidance. No public shell/resubmission control. Activity/runtime checkpoints show only reported information. Recovery UI refreshes hub state; offline device work is NOT remotely executed by the browser.
- **4E:** owner-scoped project create/edit, metadata/instructions, conversation grouping/filtering/assignment; instructions included in bounded subsequent task context, not adaptive memory. Existing execution context is immutable.
- **4F:** private owner/conversation-scoped uploads/downloads and plain-text artifact previews; MIME allowlist (text/Markdown/PDF/PNG/JPEG),2MiB/file,50 files/conversation,200/owner. Storage paths never exposed. HTML/script previews refused, text preview sandboxed/nosniff, downloads attachment/octet-stream. Uploaded attachments/artifacts synchronized to hub only; private computer files never scanned. AI attachment processing and automatic artifact generation are NOT supported/advertised. No AV scanning or general document rendering claimed.
- **4G:** saved intelligence/autonomy preferences default Adaptive/Balanced; immutable task settings snapshot, fixed Hermes/openai-codex/gpt-6-sol/tools[]/no-paid-fallback; selected device owner-validated and enforced at claim. Modes explicitly labeled preference-only: no adaptive routing, expanded permissions, account or model discovery.
- **4H/branding:** Personal AI OS title/sidebar/auth/welcome; root authenticated redirect and post-login/register destination `/chat`; old task/dashboard routes retained. Existing reusable shell/themes; responsive advanced panels. Fixed mobile header overflow and duplicate React sibling keys causing duplicated settings panels. Safe empty defaults handle hot-reload against older props. Final browser DOM contains exactly one settings/files/activity panel.

Verification: **Laravel50 tests/569 assertions; Python42 pass/1 Windows skip; Bun Markdown2 tests/7 expectations; typecheck/build/Pint/diff pass.** Automated device/Hermes inputs are explicitly TEST DOUBLE data, not real inference evidence. Browser verified authenticated root→chat, branding, history, panels, projects page;390×844 mobile content375px equals viewport375px (no horizontal overflow), default desktop verified. Screenshot `/tmp/phase4dh-desktop.png`; mobile `/tmp/phase4dh-mobile.png`. Current-session transient HMR missing-prop/duplicate-key errors were diagnosed and fixed; historical event buffer retained, not erased. Backend chat RID `0066217ba32dc59393`: issues=[]/12 queries; optimize_route101 samples, no slow route findings.

Local schema:14 migrations observed Ran. Execution-activity migration already Ran when resumed (`migrate` returned Nothing to migrate); project/file/settings migrations applied after approved snapshots `pre-phase4e-local-20261208-20261208-041936`, `pre-phase4f-local-20261208-20261208-042030`, `pre-phase4g-local-20261208-20261208-042124`. Pre-resume code archive: ignored `storage/app/private/development-checkpoints/pre-phase4d-20261208`. Additive schema, no backfill/reset/production operation. Preserve earlier snapshots/journals.

**Phase4I remains pending:** successful real Hermes chat reply, verified multi-turn context, real incremental streaming/replay/offline delivery, long response, real active cancellation acknowledgment+settlement, full file/project/settings interaction E2E and relevant concurrent MySQL acceptance. No unattended runner/Windows/production acceptance. Provider availability was NOT probed again. Next run only minimum owner-controlled real acceptance when provider is actually available; never replay unknown work or advance Phase5 without evidence.


## Current Phase 4C checkpoint — provider-blocked acceptance, 2026-12-08

Phase 4A/B foundation and 4C UI are implemented, but **4C live successful-response acceptance is blocked; Phase 4 is NOT complete**. Do not skip this gate or claim the remaining backlog is complete. Phase4D–I (web cancellation/activity/incremental verified content, projects, files/artifacts, controls and final acceptance) remain pending. Windows remains deferred. No background runner/service is enabled.

Implemented `/chat` workspace uses existing Inertia/AppLayout/base-nova responsive sidebar: create/new conversation, recent/search/archive navigation, rename/archive/restore, paginated persistent messages, stable submission identities, bounded composer, copy message/code, safe Markdown + language-highlighted fenced code, honest pending/running/failed/unknown states, device heartbeat timestamps, manual refresh and real 5-second Inertia polling. Light/dark/system selector reuses next-themes. No raw HTML or remote image loading; no simulated tokens/progress. Owner approved installing react-markdown10.1.0/rehype-highlight7.0.2 with Bun; package and lockfile updated. No provider authentication/OAuth or runtime installation was performed.

Real authenticated Chrome acceptance: created `5ab2c847-c93e-4cb5-9bab-a8b78b4e7422`, renamed “Phase 4 workspace acceptance”, submitted task `9e03c71f-2aeb-4b67-a57e-825423061d44`, verified persistence after reload, copy toast, archive→restore, mobile sidebar at390×844, desktop and light/system/dark-resolved rendering. The queued→running→failed transitions came from actual connector execution. Browser screenshots: `/tmp/personal-ai-os-phase4-chat-desktop.png`, `/tmp/personal-ai-os-phase4-chat-mobile.png`. Markdown/code safety/highlighting verified deterministically, NOT from a successful real Hermes reply.

Owner separately approved one temporary local device and at most three lightweight prompts. Only ONE model request was made. Original attempt `ebe2658f-03f5-42bf-ab27-6f99ea4391fd`, Hermes session `local-a4683271bfab8bba317501c735c18c8733cc0ed20f75cebe94bf2978d3d00e40`, admission `3669868189bb45e68d7d2bfd882523c3`. Original receipt is terminal/failed, `failure_reason=rate_limit`, error classified HTTP429/usage-limit, api_calls1, actual runtime usage0 input/0 output/0 total. Reported reset: **2026-12-08 14:40:21 Asia/Jakarta**; this is provider metadata, not a guarantee of future availability. No prompt replay/fallback/provider switch/OAuth refresh occurred. Read-only original receipt inspected twice. Runner synchronized failure and released only after server terminal confirmation. No success/multi-turn/long-answer inference claim.

Cleanup: temporary device revoked; old credential rejected HTTP401; private device token file removed. Test runner configuration disabled and STOP file set. Private noncredential journal remains `/tmp/personal-ai-os-phase4-live-h7nslr_c`; never use it to resubmit the original failed/unknown work. Existing isolated Hermes config/auth unchanged. Local production-like data was not reset or deleted. Rollback patch/untracked archive copied to ignored durable local directory `storage/app/private/development-checkpoints/pre-phase4-20261208` with checksums; Git HEAD unchanged, no commit/push. Pre-migration DB snapshot remains `pre-phase4a-local-20261208-20261208-033739`.

Final evidence: Laravel44 tests/522 assertions; Python41 pass/1 Windows skip; Bun Markdown2 tests/7 expectations; typecheck/build/Pint/diff pass. Existing >500kB bundle warning remains. Long-result UTF-8 content max256KiB, request envelope1574912 bytes; HTTP recovery/Hermes receipt capture max2MiB so envelope+objective/metadata fit. Control requests stay2KiB. Oversize receipt capture fails closed, never resubmits.

Diagnostics: corrected GET chat RID `006621742c8884124d` issues=[] (8 queries); optimize_route110 samples, no slow routes flagged. POST message RID `00662172b80b1e321d` flags four fixed-cost database-cache SELECTs (3.85ms) in Laravel throttle internals, as in Phase3, not a history-dependent relation N+1; no rate limit weakened or infrastructure changed. Browser event buffer contains historical03:23 UTC task-page error, preceding Phase4 UI; no new chat error event appeared. This is bounded QA, not a full audit.

Next action: after owner confirms provider availability, resume successful response→Markdown/code→multi-turn context→long result acceptance using NEW explicitly submitted work, never replay this terminal failed attempt. New device enrollment requires appropriate owner approval again (test token was revoked). Preserve original-session no-replay fences. Finish 4C acceptance before proceeding to4D under the sequential execution rule. Do not auto-wait/retry for quota or broaden scope into Phase5–10.


## Phase 4B runner implementation — 2026-12-08

Explicit Linux `work --enable-hermes --runner-config /absolute/private/runner.json --task-id UUID` added; no service is installed or enabled. Trusted config must be current-user-owned 0600, <=4096 bytes, with exactly `enabled: true`, absolute `hermes_root`, absolute `workspace`. Uses the existing isolated fixed-provider/model/no-tools adapter, private no-follow single-process lock and explicit target task. Monitoring `run` remains execution-disabled and never polls.

Existing execution/receipt journal, FIFO outbox and original identity are reused. Startup reconciles any held claim before new admission; missing claim/session/admission evidence remains unknown/manual review. Original session inspection precedes recovery lease renewal; `/lease` only renews the original mapped owner/device/attempt and never requeues/creates an attempt. Completed/failed/interrupted tasks cannot renew. Results are synchronized and terminal claims released only after fresh server confirmation and empty outbox. Five bounded recovery/delivery cycles; never resubmit inference. `STOP` file or SIGINT/SIGTERM prevents new work and requests original-session cancellation when execution is active; acknowledgment is not settlement. Unsettled stop exits unknown for explicit original-session recovery. Network revocation/auth/fencing failures fail closed. No public terminal or arbitrary remote command.

Deterministic verification: Laravel43/485 assertions; Python40 pass/1 Windows skip; Pint/diff pass. Tests cover private-config rejection, stop before admission, unknown-journal no-admission, original expired-lease renewal, offline retry cap, revoked device, terminal safe release and stop acknowledgment without fake settlement. No live runner/model request was executed; real offline/stop/long-response runner acceptance remains Phase4I. No new dependencies/migrations/spending. Next: Phase4C chat interface; no daemon/autonomous scheduler or general concurrency is claimed.


## Phase 4 authorization and 4A foundation — 2026-12-08

Owner accepted Phase 3 Linux as a **bounded PoC**, explicitly not production/unattended/universal-provider/cross-platform readiness, and authorized Phase 4A–I in dependency order. Windows remains deferred. This entry supersedes historical “do not enter Phase 4” instructions below.

4A implemented: owner-scoped session/CSRF conversation JSON API (create, rename, archive/restore, search, paginated history); durable UUID messages/task mapping; atomic idempotent submission and assistant-result persistence; one unresolved turn per conversation; canonical reconstruction from up to six recent successful whole message pairs within an 8000-byte execution context. Older/oversize context can be omitted, explicitly declared in the objective. This is NOT a full memory engine or native-session reuse. Original per-task Hermes session identity is optionally synchronized through a device/attempt-fenced immutable mapping; local original-session recovery remains authoritative.

Results: dedicated `/api/v1/device/tasks/{task}/result` accepts at most 262144 UTF-8 bytes with a 1574912-byte JSON envelope (worst-case escaping + metadata). Control/legacy endpoints stay 2048 bytes. Private SQLite persists result before FIFO retry using original completion identity; exact Unicode/trailing-newline preservation, idempotency, stale-device/attempt/lease and unknown-execution fences retained. Oversize results fail closed, never re-infer. `ai_tasks.result` widened TEXT→MEDIUMTEXT; new nullable columns preserve old tasks; no backfill/reset. Rollback intentionally retains the widened type to prevent truncation.

Owner separately approved snapshot + LOCAL migration: `pre-phase4a-local-20261208-20261208-033739`; migration `2026_12_08_120000_create_ai_conversations` applied. MySQL transactional probe verified long Unicode result and message persistence and rolled back all synthetic records. Code rollback checkpoint (pre-existing tracked patch + untracked archive): `/tmp/personal-ai-os-pre-phase4-QXXUab` (temporary, not durable backup). No commit/push, installation/OAuth, inference, production changes or spending.

Verification: Laravel 42 tests/476 assertions; Python 33 passed/1 Windows skip; typecheck/build/Pint/diff pass. Existing >500 kB bundle warning remains. `optimize_route`: 8 historical samples, no flagged routes; not evidence for new authenticated conversation HTTP traffic. Real chat/multi-turn/long-response browser acceptance remains a Phase 4I gate, not claimed from deterministic tests.

Next: 4B explicit trusted local execution runner, offline recovery, lease-fenced result synchronization and emergency stop. 4C–I remain pending. Technical debt/acceptance gates: lost session-create or settled-submit receipt → manual review, never resubmit; long-result HTTPS/proxy size and concurrent MySQL conversation sends need live acceptance; native session reuse and Windows remain unverified; final Phase 3 activity panel still lacks final browser QA. Phase 4 as a whole is NOT complete.


## Current Linux PoC checkpoint — 2026-12-08

Real authenticated browser→Laravel→explicit target HTTPS connector→isolated Hermes→persisted result→browser succeeded. Actual tokens 590 input/12 output/602 total; quota and charged cost unavailable. Original completion recovery replay passed without resubmission. Separate real cancellation reached acknowledged interrupt + terminal/interrupted; stale-generation retry is deterministic-test evidence. Temporary device revoked/token401 and private token file removed. Monitoring remains execution-disabled by default.

Final checks: 37 Laravel tests/421 assertions; Python31 pass/1 Windows skip; Pint/typecheck/build/diff pass. See [Phase 3 acceptance evidence](PHASE3_ACCEPTANCE.md) for §35 mapping, diagnostics and explicit limitations. Final events-panel addition has automated checks, not final browser QA. Lost create/settled-submit receipt recovery can still require manual review; never retry unknown prompts. Windows deferred. Do not automatically enter Phase4. No commit/push performed.

## Historical baseline (superseded where conflicting)

## Current verified continuation — 2026-12-08: durable local result recovery

Phase 3 Linux remains IN PROGRESS. Latest completed slice: connector SQLite execution journal fences each attempt before adapter invocation, persists confirmed bounded result before delivery, and recovers that saved result with its original completion UUID. Exact queued payloads deduplicate locally; re-delivery after lost acknowledgment relies on existing hub completion idempotency. Unknown/uncommitted execution remains fenced and is never replayed. No Hermes session-resume RPC or automatic unknown-session recovery is claimed. Journal capped at 1000 entries; operator review required when full, no automatic deletion. Monitoring remains execution-disabled.

Current gates: Laravel 34 tests/406 assertions; Python 23 passed/1 Windows-native skip; Pint/typecheck/build/diff checks pass. Existing >500kB bundle warning remains. Tests cover result-commit→restart→requeue, stable identity, offline completion, duplicate invocation fence, result conflicts and pending started-event delivery. No new provider inference, paid fallback, MySQL migration, installation, production operation or expense. Existing local user was verified present with matching configured password in preceding read-only check; do not repeat seeding or expose secrets. User reports login ready; agent browser verification remains unperformed.

Next prioritized work: persist actual Hermes admission/session identity before unknown interruption and validate read-only recovery of the ORIGINAL session, never prompt resubmission; retain acknowledged cancellation/usage and authenticated browser acceptance as open gates. Windows remains separately deferred. Do not advance Phase 4 or label §35 fully accepted. API-level saved-result recovery is implemented, not an unattended recovery command/daemon.


## Adapter capture hardening — 2026-12-08

Completed bounded pipe capture for both Hermes preflight and chat: combined stdout/stderr budget 128KiB, monotonic timeout, bounded stdin, no unbounded output files or inherited RLIMIT_FSIZE. Only the CLI process is terminated/reaped on overflow/timeout; this is detachment, NOT acknowledged gateway cancellation. Malformed/non-object/invalid-type events fail as UnknownExecution, preserving the existing checkpoint/no-replay path. No real Hermes/provider prompt was run.

Verification: Python 19 passed / 1 Windows-native skipped, including real local Python child probes for stdout/stderr overflow, stdin roundtrip, nonzero exit and timeout plus malformed-event tests. Laravel 34 tests / 406 assertions, Pint/typecheck/build pass from the preceding seeder slice; these app files are unchanged by capture hardening. Existing build size warning remains. No new dependencies, migrations, live seed, credential changes or costs. Next: configure/run local UserSeeder and login for authenticated web QA; then durable original-session identity/recovery, usage and acknowledged cancellation. Phase 3 is still NOT accepted; Windows stays separate.


## Local user seeder — 2026-12-08

UserSeeder now creates an explicitly configured local login user; DatabaseSeeder delegates to it instead of creating test@example.com with the factory password. Config: `SEED_USER_NAME` (default Local Owner), required `SEED_USER_EMAIL`, required `SEED_USER_PASSWORD` (12–128 characters). Set these only in the local untracked environment; never commit a real password. Run `lerd artisan db:seed --class=UserSeeder` from the project once configured (clear cached config with `lerd artisan config:clear` if needed). Remove the seed password from local configuration after use. Seeder permits local/testing only, never verifies email or grants privileges, and preserves an existing matching user's name/password/security fields. It is NOT a password reset command.

Verified: 34 Laravel tests / 406 assertions, including seeded-user login, rerun preservation, missing-password rejection and production guard; Pint/typecheck/build/diff checks pass. Existing build chunk warning remains. No live user seeded or secret selected, no migrations/provider calls/cost. Next web QA requires owner-provided local login/session; do not bypass authentication. Phase 3 remains incomplete.


## Current continuation — 2026-12-08

Phase 3 Linux remains IN PROGRESS, not full PoC acceptance. Latest verified slice: authenticated web submission (`GET /tasks/create`, `POST /tasks`) queues through the existing owner-scoped idempotent Foundation service and redirects to the existing owner-only result view. Sidebar exposes New task. Session/CSRF, HTTPS, no-store, bounded payload and 5/min throttle remain enforced; no connector or model starts from the form. Original recovered Hermes task is not replayed.

Verification: 31 Laravel tests / 394 assertions; Python 17 passed / 1 Windows-native skipped; typecheck, build and Pint pass. Existing >500kB build warning remains. Live unauthenticated HTTPS GET redirects 302 to login. Authenticated browser interaction/responsive QA and successful live submission profiling remain unverified (optimize_route returned zero samples). No migration, installation, provider prompt, credential changes, production change or additional expense.

Next: use an owner-authorized browser session to verify submission→pending/result at mobile and desktop widths and capture request lenses/profiling. Then complete bounded streaming capture, durable automatic original-session recovery, usage and acknowledged cancellation before declaring §35 accepted. Windows vault/runtime/ACL remains separately deferred. Do not advance Phase 4 or repeat original execution.


Current verified milestone (2026-12-07): P0 restricted local inference accepted. Hermes v0.23.6 installed; isolated browser OAuth succeeds; actual openai-codex / gpt-6-sol prompt returns `PERSONAL_AI_OS_SMOKE_OK`, exit 0, 7160ms. Runtime reports 576 input + 11 output tokens. Zero tools configured; no tool events observed. See latest `PROGRESS.md` for command, failures and event schema.

Read `context/README.md`, owning checkpoint, then relevant `ROADMAP.md`/`INTEGRATIONS.md`. Canonical specification remains `specs/personal-ai-os-v1.md`; architecture/decisions and task backlog are consolidated in `ARCHITECTURE.md` and `ROADMAP.md`, not missing parallel TASKS/DECISIONS files.

Isolation root `/home/firosmalik/.local/share/personal-ai-os-hermes`: use its dedicated HOME (`home`), HERMES_HOME (`data`), HERMES_RUNTIME_DIR (`tools`) and XDG/cache settings. Never import normal HOME/provider auth. Saved `platform_toolsets.cli=[]`; `auth.adopt_external_logins=false`; curator paused. CLI's `-t none` is invalid and `--run-budget` is refused by gateway. Safe-mode ignores saved empty toolsets: do not reuse the failed commands. Always specify provider/model and retain OS timeout for tests.

Next bounded milestone: validate cancellation/timeout/session recovery and local gateway lifecycle with no tools and minimal quota. CLI auto-starts an unmanaged gateway with 600s idle exit; investigate ownership before stop/service actions. Then separately validate native skill/delegation and approved multiaccount isolation. Phase 2 schema/connector is NOT implemented; full web PoC is NOT accepted. No migrations without explicit instruction.

Remaining unknowns: subscription quota and account switching, Codex Switcher compatibility, Antigravity native skills, exact HostData limits, Windows continuation. No extra monetary expense authorized. No paid provider fallback.

All app gates pass: typecheck/build/Pint and 7 tests/53 assertions. Existing docs modifications preserved; no source commit/push/reset performed. Original discovery baseline and subsequent evidence remain in PROGRESS.md.

## Latest lifecycle evidence

Scoped gateway stop and persisted-session continuation across restart passed (same response/session, 15645ms, 613 input/11 output tokens). Cancellation remains NOT accepted: immediate session.interrupt returned stale_generation during queued-to-running transition; read-only reconciliation shows task completed, running=false, pending=[]; no prompt resubmitted. Client Ctrl+C/timeout detaches and must not be represented as server cancellation. Classic interactive banner exposed tool availability, so no prompt sent there. Shared metrics explicitly declined. See latest PROGRESS entry. Next: deterministic cancellation race handling and one real acknowledged cancellation before Phase 2.

## Phase 2A current update

Internal persistence/claim foundation implemented; four new table definitions in migration FILE ONLY (not applied to MySQL). Foundation service provides hashed expiring device credentials, owner-scoped revocation/heartbeat, idempotent submissions, fenced transactional claims and deduplicated bounded events. 11 tests/67 assertions pass; typecheck/build/Pint pass. SQLite in-memory tests only; concurrent MySQL behavior unverified. No public device API or connector yet. Phase 2 is in progress; next slice is authenticated enrollment/device HTTP contract and tests, followed by completion/checkpoint and connector. Hermes execution/cancellation remains a separate gate. See latest PROGRESS entry; do not execute migrations.

## Phase 2B current status

Owner-managed enrollment/revocation and stateless bearer heartbeat API implemented and tested. Session+CSRF+password confirmation for owner routes; owner-scoped revocation; hashed/expiring/revocable device credentials; HTTPS/body cap/no-store and 5/min owner, 30/min IP heartbeat throttles. 16 tests/123 assertions pass plus typecheck/build/Pint. Migration remains UNAPPLIED; live successful route profiling/operational verification awaits explicit migration approval. This is manual owner provisioning, not pairing-code exchange. Expiring single-use device pairing, connector/task APIs and Hermes execution are not implemented. See PROGRESS.md for contracts/limitations.

## Phase 2C latest checkpoint

Owner-approved pairing/exchange implemented: 128-bit random code, SHA256 storage, 5-minute expiry, transactional single-use consume+device issuance, frozen owner/name, stateless strict exchange validation, HTTPS/body cap/no-store and 5/min IP throttle. Pairing issuance uses owner session+CSRF+password confirmation. New pairing migration FILE ONLY; no MySQL migration run. Full tests 19/146 assertions plus Pint/typecheck/build pass. SQLite tests do not prove concurrent MySQL exchange or deployed TLS/CSRF behavior. Lost exchange response requires a new pairing code, never token replay. Next: task/event/completion/checkpoint API. Hermes gate remains separate. Details in latest PROGRESS.md.

## Phase 2D current checkpoint

Task claim/event/checkpoint/completion HTTP API implemented with bearer auth, owner/device/attempt fencing, lease checks, bounded validation, IP throttling and idempotent delivery. Claim returns objective/status/lease; exact retries never renew/reexecute; empty polls return null and are not stored receipts. Checkpoint revisions sequential; completion supports succeeded/failed and persists result. New migration FILE ONLY adds delivery columns; all live migrations remain prohibited. 22 tests/201 assertions pass plus typecheck/build/Pint. Live MySQL concurrency/profile verification pending schema approval. No connector or owner task UI; next reconciliation/read contract and connector tests. Hermes execution remains separate. See latest PROGRESS entry.

## Phase 2E current checkpoint

Read-only GET /api/v1/device/tasks/claims/{key UUID} implemented: bearer auth, owner+assigned-device scope, bounded snapshot of task/attempt/lease/latest checkpoint/completion/latest event, no mutation/renewal/requeue. Unknown and foreign keys both return claim:null. Active expired lease explicitly requires reconciliation, never automatic execution retry. Shared task IP throttle 30/min, HTTPS/no-store/payload/query validation. 25 tests/287 assertions and Pint/typecheck/build pass. No migration run/new migration; live MySQL concurrency/profile still pending. Next connector durable outbox/reconciliation foundation using deterministic transport tests; Hermes remains separate.

## Current Phase 2 connector status

Connector HTTPS/SQLite recovery+FIFO outbox library added, no execution engine. 5 Python deterministic tests and 25 Laravel tests/287 assertions pass; Pint/typecheck/build pass. Claims persisted before network; unknown/held states block new claims; FIFO delivery bounded and conflict-blocked. No runtime daemon/secure credential storage/onboarding/capability scheduler yet. Phase 2 NOT complete: next connector secure onboarding/runtime contract and lifecycle release policy, then separately approved isolated MySQL integration. No migrations run; Hermes remains Phase 3 separate gate. See connector/README.md and latest PROGRESS.

## Latest connector foundation status

POSIX onboarding CLI, protected current-user 0700/0600 credential file, monitor runtime and local capability discovery implemented. Runtime never claims/executes tasks; supports heartbeat/outbox/reconciliation with backoff and graceful stop. 10 Python tests plus 25 Laravel tests/287 assertions and app gates pass. No migrations/real enrollment/Hermes performed. Windows secure storage fails closed; capability synchronization and real hub/MySQL E2E remain pending. Phase 2 operational acceptance still open. See connector/README.md and latest PROGRESS; next capability handshake + platform credential backend decision.

## Latest Phase 2 capability/readiness status

Capability synchronization implemented: bearer-scoped bounded POST /api/v1/device/capabilities, server receipt timestamp, latest JSON report, protocol/feature allowlist and execution_enabled=false. Connector uploads after heartbeat; no execution enabled. Migration FILE ONLY, not applied. 28 Laravel tests/330 assertions + 10 Python tests and Pint/typecheck/build pass. Phase 2 still not operationally complete: isolated MySQL concurrent/live HTTPS integration requires explicit migration approval; Windows secure backend/device validation and safe execution/lifecycle contract remain pending. No Hermes connection or Phase 3 advancement. See PROGRESS readiness audit for actual gaps.

## Current verified Phase 2 state (supersedes unapplied-migration notes)

User authorized LOCAL migrations. Snapshot pre-phase2-local-20261207-20261207-092549 created; pending capability migration applied, all 9 migrations Ran. No reset/production changes. Real MySQL service roundtrip passed with synthetic data rolled back. Owner task submission API + connector terminal-release and fail-closed ExecutionPolicy implemented/tested. 29 Laravel tests/338 assertions, 12 Python tests, Pint/typecheck/build pass. Phase 2 still has Windows secure-backend/device, concurrent MySQL and real HTTPS connector-hub acceptance gaps; do not claim fully accepted/advance real Hermes execution yet. Next complete those specific gaps. Details in PROGRESS.md.

## Latest Phase 2 acceptance state

Windows Credential Manager backend implemented (no plaintext fallback); native Windows vault test added but skipped on Linux. Real local MySQL concurrent claims and pairing exchange passed; real HTTPS Python connector→Laravel/MySQL onboarding/heartbeat/capability/task delivery/reconciliation/release passed with synthetic fixtures cleaned. Lerd optimize_route: no slow findings (10 samples). 29 Laravel tests/338 assertions pass; Python 13 passed/1 Windows skipped; Pint/typecheck/build pass. Linux integration gaps closed. Phase 3 remains blocked by actual Windows vault/runtime/state ACL verification; user requires verification before advancing. No Phase 3/provider execution. See latest PROGRESS for exact probes and limitations.

## Current Phase 3 Linux / Windows handover

Windows explicitly deferred by owner; native vault/runtime/ACL remains separate UNVERIFIED gate, no longer blocks Linux experiments. Phase 3 opt-in Linux Hermes adapter added and tested; real HTTPS admission/start succeeded but 35s Hermes timeout gave unknown execution. No success/cancel claim; original task remains running with recovery checkpoint, synthetic device revoked/private fixture removed. Do not resubmit original work. Python17 pass/1 Windows skip; Laravel29/338 assertions and app gates pass. Phase 3 NOT accepted: diagnose original run, session/result recovery and web submission/display gates next. Windows continuation instructions: docs/WINDOWS_HANDOVER.md. No credentials/SQLite copying; code is still uncommitted, no push performed.

## Latest original-admission recovery

Original Hermes task recovered without new prompt: PHASE3_LINUX_POC_OK from original session. Root cause inherited 128KiB file-size limit confirmed; adapter limit removed, official scoped gateway restart allowed original admission to finish. One-off operator reconciliation saved response on original hub task. Owner-only /tasks/{uuid} result page implemented; automated owner/guest/cross-owner test passes. 30 Laravel tests/353 assertions; Python17 pass/1 Windows skip; app gates pass. Browser visual/login verification not performed; full Phase3 acceptance remains pending automatic recovery/web-origin flow/cancellation. Windows deferred separately. See latest PROGRESS.
