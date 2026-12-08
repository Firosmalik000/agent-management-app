# Roadmap, Prioritized Backlog and PoC

## Phase4R + limited Phase5A — 2026-12-08

Chat-first product shell/composer/drawers and device onboarding refined; owner-scoped provider/account-metadata/model registries and supported-path chat selector implemented. Owner approved snapshot + additive local migration (15 Ran); no credentials stored or provider requests.60 Laravel tests/703 assertions,48 Python pass/1 Windows skip,2 Markdown tests and typecheck/build/Pint/diff pass. Desktop/tablet/mobile dark/light inspected with screenshots; request lenses clean, no slow routes. Phase4I real inference/multi-turn/streaming/cancellation/recovery remains pending; no full Phase5 scope. Full evidence and continuation: [Personal AI OS checkpoint](context/checkpoint/personal-ai-os.md); operations: [owner guide](../connector/OWNER_GUIDE.md).


## Current Linux PoC checkpoint — 2026-12-08

Real authenticated browser→Laravel→explicit target HTTPS connector→isolated Hermes→persisted result→browser succeeded. Actual tokens 590 input/12 output/602 total; quota and charged cost unavailable. Original completion recovery replay passed without resubmission. Separate real cancellation reached acknowledged interrupt + terminal/interrupted; stale-generation retry is deterministic-test evidence. Temporary device revoked/token401 and private token file removed. Monitoring remains execution-disabled by default.

Final checks: 37 Laravel tests/421 assertions; Python31 pass/1 Windows skip; Pint/typecheck/build/diff pass. See [Phase 3 acceptance evidence](PHASE3_ACCEPTANCE.md) for §35 mapping, diagnostics and explicit limitations. Final events-panel addition has automated checks, not final browser QA. Lost create/settled-submit receipt recovery can still require manual review; never retry unknown prompts. Windows deferred. Do not automatically enter Phase4. No commit/push performed.

## Historical baseline (superseded where conflicting)

## Current verified continuation — 2026-12-08: durable local result recovery

Phase 3 Linux remains IN PROGRESS. Latest completed slice: connector SQLite execution journal fences each attempt before adapter invocation, persists confirmed bounded result before delivery, and recovers that saved result with its original completion UUID. Exact queued payloads deduplicate locally; re-delivery after lost acknowledgment relies on existing hub completion idempotency. Unknown/uncommitted execution remains fenced and is never replayed. No Hermes session-resume RPC or automatic unknown-session recovery is claimed. Journal capped at 1000 entries; operator review required when full, no automatic deletion. Monitoring remains execution-disabled.

Current gates: Laravel 34 tests/406 assertions; Python 23 passed/1 Windows-native skip; Pint/typecheck/build/diff checks pass. Existing >500kB bundle warning remains. Tests cover result-commit→restart→requeue, stable identity, offline completion, duplicate invocation fence, result conflicts and pending started-event delivery. No new provider inference, paid fallback, MySQL migration, installation, production operation or expense. Existing local user was verified present with matching configured password in preceding read-only check; do not repeat seeding or expose secrets. User reports login ready; agent browser verification remains unperformed.

Next prioritized work: persist actual Hermes admission/session identity before unknown interruption and validate read-only recovery of the ORIGINAL session, never prompt resubmission; retain acknowledged cancellation/usage and authenticated browser acceptance as open gates. Windows remains separately deferred. Do not advance Phase 4 or label §35 fully accepted. API-level saved-result recovery is implemented, not an unattended recovery command/daemon.


## Current continuation — 2026-12-08

Phase 3 Linux remains IN PROGRESS, not full PoC acceptance. Latest verified slice: authenticated web submission (`GET /tasks/create`, `POST /tasks`) queues through the existing owner-scoped idempotent Foundation service and redirects to the existing owner-only result view. Sidebar exposes New task. Session/CSRF, HTTPS, no-store, bounded payload and 5/min throttle remain enforced; no connector or model starts from the form. Original recovered Hermes task is not replayed.

Verification: 31 Laravel tests / 394 assertions; Python 17 passed / 1 Windows-native skipped; typecheck, build and Pint pass. Existing >500kB build warning remains. Live unauthenticated HTTPS GET redirects 302 to login. Authenticated browser interaction/responsive QA and successful live submission profiling remain unverified (optimize_route returned zero samples). No migration, installation, provider prompt, credential changes, production change or additional expense.

Next: use an owner-authorized browser session to verify submission→pending/result at mobile and desktop widths and capture request lenses/profiling. Then complete bounded streaming capture, durable automatic original-session recovery, usage and acknowledged cancellation before declaring §35 accepted. Windows vault/runtime/ACL remains separately deferred. Do not advance Phase 4 or repeat original execution.


Phase 2 foundation explicitly authorized; migration files allowed, runtime migration execution prohibited. Hermes execution remains a separate gate.

## P0 — close integration discovery gaps

1. **Completed: isolated Hermes installation and products build.** Approve a dedicated local Hermes installation/profile. Download official installer for inspection first, pin a release, inspect dependency/permission impact, then install without overwriting existing configs. New installation/authentication requires approval under spec §17.
2. Locate native Antigravity master skills through its documented settings/CLI, not a recursive home scan. Inspect metadata/dependencies only; preserve originals.
3. **Browser OAuth verified; device-code login blocked by workspace policy.** Validate the permitted existing-subscription authentication route. Owner performs any new login. No API key fallback, credential-store copy or account rotation.
4. **Restricted prompt accepted:** openai-codex/gpt-6-sol, zero tools, exit 0, real response and usage recorded. **Next:** bounded cancellation, timeout/recovery and gateway lifecycle validation. One minimal no-file-write prompt, restricted toolset, one model, hard timeout. Record exact Hermes/CLI versions, final response, event schema, errors and real available usage. Test cancellation and restart semantics separately. Do not call this full web PoC.
5. Verify Codex and agy delegation separately, including proof a harmless native skill actually loads. Record unsupported operations instead of wrappers around assumptions.
6. Obtain non-secret HostData plan facts: web+CLI PHP versions and extensions, memory/execution/upload limits, MySQL version, cron frequency/commands, SSH/Composer availability, document-root control, storage/inode/backup limits, outbound HTTPS and symlink support. Compare installed Composer platform constraints, not just composer.json. Do not downgrade Laravel silently.

## P1 — Phase 2 core contracts, after validation approval

Design device/task/event/checkpoint schema and threat model; approve migration execution separately. Implement owner enrollment/revocation, scoped device auth, heartbeat, atomic fenced claims, event dedupe, completion idempotency and an isolated Python connector. Test invalid tokens, cross-owner access, concurrent claims, expiry, stale writes, bounded retry/outbox, offline/reconnect, cancellation acknowledgment, prompt injection and workspace restriction. No remote shell endpoint.

## P2 — Phase 3 first end-to-end PoC

One authenticated web task form and result view, persisted Laravel task, outbound connector, verified Hermes adapter and authorized zero-additional-cost resource. No large dashboard expansion.

Acceptance evidence must cover all specification §35 criteria: submission/persistence, authenticated claim, actual AI execution/result persistence/display, observable real events, rejected invalid device and unauthorized operation, duplicate prevention, honest failure, interrupted checkpoint, measured usage when available and explicit unavailable fields otherwise, no unauthorized cost. Also test stale claims, redaction, cancellation, offline result delivery and safe unknown-outcome recovery. Mocked tests prove contracts only; require a separately recorded real end-to-end run.

Stop expansion until this PoC passes. If a real integration fails, document the exact failure and do not substitute fabricated output.

## Later ordered milestones

Phase 4 unified workspace → 5 resources → 6 memory/sync → 7 skills/routing → 8 controlled automation/learning → 9 universal integrations → 10 production/security/recovery/UAT. Canonical specification §34 owns complete requirements. Each milestone requires its own bounded acceptance report. Cross-device acceptance awaits an available Windows device; deployment and any extra expense require approval.

### Current lifecycle acceptance

Scoped stop/restart and completed-session continuation passed. Cancellation raced execution_generation and failed closed; original request completed and was reconciled without duplicate submission. Next prioritized scope is a tested cancellation reconciliation harness plus acknowledged real cancellation. OS timeout is client detachment, not cancellation. No Phase 2 expansion.

## Phase 2 prioritized remaining backlog

Phase 2A internal schema/service accepted (see PROGRESS); migration unapplied. Next: owner-approved enrollment and versioned authenticated device API; validation/authorization/rate-limit tests. Then completion/checkpoint contract and Python connector/outbox. Test MySQL concurrency only with separately approved isolated test database. Cancellation and provider integration do not block internal foundation but block real execution acceptance.

Phase 2B accepted at automated-test level: owner session/password-confirmed manual device provisioning, revocation, stateless bearer heartbeat, validation/authorization/throttling. Live schema unchanged. Next: single-use expiring pairing/exchange for connector onboarding, then task/completion/checkpoint API. Actual migration execution is still prohibited without explicit approval; real Hermes execution gate remains separate.

Phase 2C pairing/exchange implemented and tested (19 tests/146 assertions). Code once-only/5-minute expiry; migration unapplied; live MySQL concurrency acceptance pending. Next slice: task/event/completion/checkpoint API; real Hermes execution remains gated separately.

Phase 2D API delivery implemented/tested (22 tests, 201 assertions): claim, event, checkpoint and completion with lease/fencing/idempotency. Migration unapplied; live MySQL/concurrency not accepted. Next: read/reconciliation contract and connector foundation, not Hermes execution.

Phase 2E read/reconciliation API tested (25 tests/287 assertions): scoped immutable recovery snapshot by claim UUID. No migration run. Next connector offline-outbox foundation; live MySQL profiling and real Hermes execution remain unaccepted separate gates.

## Current phase-level execution boundary

Continue Phase 2 until accepted; do not advance by merely adding numbered submilestones. Connector transport/recovery/outbox library now tested (5 Python tests). Remaining: secure onboarding/credential storage, runtime/capability scheduler, terminal-claim release policy, owner task submission, local permission contract and real isolated MySQL/hub integration. Migration execution still requires explicit approval. Phase 3 Hermes not started.

Connector POSIX onboarding/protected storage/monitor runtime/local capability discovery tested (10 Python tests); 25 Laravel tests/287 assertions remain passing. No task execution. Windows secure credential backend and hub capability sync/E2E still pending; do not mark all Phase 2 accepted. No migrations run.

Capability sync implemented/tested (28 Laravel tests/330 assertions, 10 Python tests). Phase 2→3 readiness audit in latest PROGRESS: real MySQL/HTTPS validation blocked by unapplied migrations, Windows secure backend and execution/lifecycle permission contract still pending. No phase advancement justified yet; no migrations run.

Local migration restriction superseded by explicit user approval: snapshot taken, pending migration applied; all 9 Ran. MySQL transactional service roundtrip passed. Owner task API/terminal release/permission boundary added. 29 Laravel tests/338 assertions +12 Python tests pass. Remaining Phase 2 acceptance: Windows secure backend/device, concurrent MySQL, real HTTPS connector-hub validation. Hermes not connected.

Phase 2 Linux integration acceptance now verified: two-worker MySQL claim/exchange contention and real HTTPS connector-hub roundtrip passed; fixtures cleaned. Windows backend code exists but native test skipped on Linux (Python 13 pass/1 skip); actual Windows runtime/vault/state ACL remains the cross-platform blocker. No Phase 3 advancement.

Owner separated Windows verification gate; Phase 3 Linux experiments authorized. Opt-in adapter implemented, real run timed out (unknown outcome, checkpoint retained), NOT PoC acceptance. Windows remains unverified; continuation at docs/WINDOWS_HANDOVER.md. Next diagnose original admission/recovery, not duplicate execution.
