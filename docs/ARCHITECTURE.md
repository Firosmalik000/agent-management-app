# Personal AI OS — Architecture and Decisions

## Current Linux PoC checkpoint — 2026-12-08

Real authenticated browser→Laravel→explicit target HTTPS connector→isolated Hermes→persisted result→browser succeeded. Actual tokens 590 input/12 output/602 total; quota and charged cost unavailable. Original completion recovery replay passed without resubmission. Separate real cancellation reached acknowledged interrupt + terminal/interrupted; stale-generation retry is deterministic-test evidence. Temporary device revoked/token401 and private token file removed. Monitoring remains execution-disabled by default.

Final checks: 37 Laravel tests/421 assertions; Python31 pass/1 Windows skip; Pint/typecheck/build/diff pass. See [Phase 3 acceptance evidence](PHASE3_ACCEPTANCE.md) for §35 mapping, diagnostics and explicit limitations. Final events-panel addition has automated checks, not final browser QA. Lost create/settled-submit receipt recovery can still require manual review; never retry unknown prompts. Windows deferred. Do not automatically enter Phase4. No commit/push performed.

## Historical baseline (superseded where conflicting)

Status: proposed implementation design; existing foundation is verified, new components are not implemented.

Retain Laravel 13 + Inertia React + MySQL. Shared hosting performs short authenticated requests, task persistence, approvals, and metadata synchronization. AI inference and agent tools execute locally. Redis, public local ports, persistent cloud workers, a vector database, and a second frontend are not prerequisites.

## Minimum Local Connector proposal

Use Python with an outbound HTTPS client, a single execution loop initially, protected local configuration, and a SQLite outbox. Python 3.14.8 is observed locally; choose a minimum supported Python version only after Hermes dependency validation. Do not synchronize SQLite files.

Proposed `/api/v1` operations: owner-approved device enrollment, heartbeat/capability report, atomic task claim, lease renewal, batched execution events, completion/checkpoint reporting, and cancellation acknowledgment. These are internal design candidates, not existing endpoints.

Device identity is independent from Fortify browser sessions. Evaluate Sanctum against a minimal hashed scoped-device-token design before adding dependencies. Use expiring enrollment codes, owner approval, revocation, rate limits, and per-owner authorization. Return enrollment secrets once; never sync provider credentials.

Task lifecycle: pending → claimed → running → succeeded/failed/cancelled, with interrupted/unknown-outcome handling. Claim in a transaction, issue a unique attempt/fencing token, enforce lease ownership on every mutation, and reject stale writers. Unique `(device_id,event_id)` events and completion idempotency keys prevent duplicate ingestion.

A lease is NOT proof a local subprocess stopped. Expiry alone must not automatically rerun side-effecting work. Require reconciliation/checkpoint inspection or owner approval before another attempt. Local durable attempt IDs and downstream idempotency help prevent repeated execution, but do not claim universal exactly-once execution across network failures.

Use bounded retries with jitter and a capped offline outbox; retry transport delivery, not ambiguous AI execution. Persist acknowledgment cursors and revisions. Define payload/retention limits before implementation. Report heartbeat age, not fabricated online status. Cancellation is requested until locally acknowledged; completed effects are not rolled back.

## Execution boundary

Prefer Hermes public API on loopback with mandatory authentication and a dedicated profile; verify actual installed API version before binding a connector adapter. Never expose terminal-capable Hermes publicly. Start with one read-only prompt and disabled unnecessary tools. The connector enforces allowlisted task kinds, approved workspace roots, executable/argument policy, timeouts, output limits, and spend prohibition independently of model instructions.

Native Codex and Antigravity CLI adapters are candidates only after sandbox, JSON events, native skill activation, authentication, and cancellation tests. Do not bypass permissions or copy authentication stores. Keep orchestration usage distinct from delegated usage.

## Design system responsibility

Existing `context/ui-context.md`, frontend checkpoint, and shadcn base-nova components remain authoritative for current UI. Future product direction is specification §§27–30: accessible chat-first workspace, dark/light/system theme, responsive navigation, clear empty/error/offline states. No theme migration or dashboard redesign belongs to discovery.

## Decisions

Accepted: preserve foundation; no new paid access; native credentials stay local; documentation consolidation avoids duplicate SSOT; one agent and deterministic tools for this audit.

Deferred: device auth mechanism, task lease durations, artifact size/retention limits, deployment PHP target, supported Hermes release, Windows packaging. Resolve with evidence before coding relevant contracts.

## Verified Hermes lifecycle constraint

Current installed CLI routes runs through a gateway. Stopping the client is not stopping execution. Cancellation RPC is generation-fenced and can reject a queued-to-running race with stale_generation. Reconcile the original admission/session and refresh its execution identity before any cancel retry; never resubmit the task to recover a lost response. Scoped stop/restart preserves completed session history locally. Active interruption/recovery remains unverified.

## Phase 2A decision

Use a minimal internal hashed device-token foundation without a new authentication dependency. It is not a replacement for approved enrollment/HTTP authorization: those boundaries must be implemented before exposure. Claims serialize by owner row and task lock; expiry never auto-reissues execution. Live schema remains unchanged until migration execution is explicitly approved.
