# Personal AI OS Checkpoint

## Current verified continuation — 2026-12-08: durable local result recovery

Phase 3 Linux remains IN PROGRESS. Latest completed slice: connector SQLite execution journal fences each attempt before adapter invocation, persists confirmed bounded result before delivery, and recovers that saved result with its original completion UUID. Exact queued payloads deduplicate locally; re-delivery after lost acknowledgment relies on existing hub completion idempotency. Unknown/uncommitted execution remains fenced and is never replayed. No Hermes session-resume RPC or automatic unknown-session recovery is claimed. Journal capped at 1000 entries; operator review required when full, no automatic deletion. Monitoring remains execution-disabled.

Current gates: Laravel 34 tests/406 assertions; Python 23 passed/1 Windows-native skip; Pint/typecheck/build/diff checks pass. Existing >500kB bundle warning remains. Tests cover result-commit→restart→requeue, stable identity, offline completion, duplicate invocation fence, result conflicts and pending started-event delivery. No new provider inference, paid fallback, MySQL migration, installation, production operation or expense. Existing local user was verified present with matching configured password in preceding read-only check; do not repeat seeding or expose secrets. User reports login ready; agent browser verification remains unperformed.

Next prioritized work: persist actual Hermes admission/session identity before unknown interruption and validate read-only recovery of the ORIGINAL session, never prompt resubmission; retain acknowledged cancellation/usage and authenticated browser acceptance as open gates. Windows remains separately deferred. Do not advance Phase 4 or label §35 fully accepted. API-level saved-result recovery is implemented, not an unattended recovery command/daemon.


## Adapter capture hardening — 2026-12-08

Completed bounded pipe capture for both Hermes preflight and chat: combined stdout/stderr budget 128KiB, monotonic timeout, bounded stdin, no unbounded output files or inherited RLIMIT_FSIZE. Only the CLI process is terminated/reaped on overflow/timeout; this is detachment, NOT acknowledged gateway cancellation. Malformed/non-object/invalid-type events fail as UnknownExecution, preserving the existing checkpoint/no-replay path. No real Hermes/provider prompt was run.

Verification: Python 19 passed / 1 Windows-native skipped, including real local Python child probes for stdout/stderr overflow, stdin roundtrip, nonzero exit and timeout plus malformed-event tests. Laravel 34 tests / 406 assertions, Pint/typecheck/build pass from the preceding seeder slice; these app files are unchanged by capture hardening. Existing build size warning remains. No new dependencies, migrations, live seed, credential changes or costs. Next: configure/run local UserSeeder and login for authenticated web QA; then durable original-session identity/recovery, usage and acknowledged cancellation. Phase 3 is still NOT accepted; Windows stays separate.


## Current continuation — 2026-12-08

Phase 3 Linux remains IN PROGRESS, not full PoC acceptance. Latest verified slice: authenticated web submission (`GET /tasks/create`, `POST /tasks`) queues through the existing owner-scoped idempotent Foundation service and redirects to the existing owner-only result view. Sidebar exposes New task. Session/CSRF, HTTPS, no-store, bounded payload and 5/min throttle remain enforced; no connector or model starts from the form. Original recovered Hermes task is not replayed.

Verification: 31 Laravel tests / 394 assertions; Python 17 passed / 1 Windows-native skipped; typecheck, build and Pint pass. Existing >500kB build warning remains. Live unauthenticated HTTPS GET redirects 302 to login. Authenticated browser interaction/responsive QA and successful live submission profiling remain unverified (optimize_route returned zero samples). No migration, installation, provider prompt, credential changes, production change or additional expense.

Next: use an owner-authorized browser session to verify submission→pending/result at mobile and desktop widths and capture request lenses/profiling. Then complete bounded streaming capture, durable automatic original-session recovery, usage and acknowledged cancellation before declaring §35 accepted. Windows vault/runtime/ACL remains separately deferred. Do not advance Phase 4 or repeat original execution.


## Ownership

Discovery, integration evidence, milestone planning and connector trust boundary. Platform/database/frontend checkpoints own existing app code. `docs/PROGRESS.md` owns dated evidence, not this checkpoint's current status.

## Implemented current-source capability

2026-12-07: foundation gates pass. Canonical master specification preserved. Isolated Hermes v0.23.6 product install, browser OAuth and one real restricted inference verified. Explicit openai-codex / gpt-6-sol returns `PERSONAL_AI_OS_SMOKE_OK`, exit 0, 7160ms; runtime reports 576 input/11 output tokens. Saved CLI toolset is empty; stream contains no tool events. This is a local integration experiment, not a Laravel execution feature.

## Intentionally unimplemented or unapproved behavior

Phase 2 device APIs/schema, connector, task execution UI, full web PoC, skill inheritance, multiaccount management, synchronization, production. Cancellation, timeout/session recovery and external agent delegation are not verified. No paid access or migrations authorized.

## Approved invariants and boundaries

Zero additional cost, no fabricated metrics; credentials local; preserve normal Codex/agy stores; isolated HOME/data/runtime; external-login adoption disabled; curator paused; CLI tools explicitly empty. OS timeout, explicit subscription provider/model, no automatic fallback. No public terminal endpoint. No permission bypass.

## Evidence level and environment

Hermes source `a6d60eda2aa6d0bf59189a79647ca8e35600a141`, Python runtime 3.14.9. PHP 8.5.13/MySQL 8.4.13 foundation. Current app gates: typecheck/build/Pint pass; 7 tests/53 assertions. Full raw smoke logs remain outside repository; summarized evidence and event schema in PROGRESS.md. Usage is runtime-reported, not remaining quota.

## Deployment and manual-QA status

Local only; no Laravel web execution flow or cross-device E2E. Hermes CLI auto-starts unmanaged gateway (600s idle-exit); no persistent gateway service explicitly installed. Lifecycle/resource behavior needs validation.

## Unresolved owner decisions

HostData plan facts; production owner registration/security UX; device auth contract; native Antigravity skill location. Multiaccount isolation and Switcher compatibility require separate evidence, not assumptions.

## Immediate next action

Bounded cancellation/timeout/recovery and gateway lifecycle validation with minimal inference. Then native skill/delegation and multiaccount checks. Do not expand to Phase 2 until integration prerequisites and scope are accepted. See ROADMAP.md.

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
