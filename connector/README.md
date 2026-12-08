# Local Connector — Phase 2 foundation

Standard-library Python module, no package installation, daemon, inbound listener or execution engine.
Run deterministic tests from repository root:

    python3 -m unittest discover -s connector/tests -v

`Transport(https_hub_url, device_token)` accepts a token provisioned through the existing pairing API. Do not put token in source, command arguments, URLs or SQLite. Pass it in process memory from a future approved OS credential-store integration. Transport disables redirects (prevents bearer forwarding), validates TLS normally and bounds responses/timeouts. No live hub connection is performed by tests.

`Connector(state_path, transport)` uses private SQLite state; use a dedicated local non-synchronized directory. `poll()` persists a claim UUID **before** network admission. An unresolved claim blocks subsequent polling; `reconcile(key)` reads original server state and never executes/requeues it. Even `claim:null` after a lost response remains unknown until human/approved recovery resolves it. Held terminal claims currently also remain blocked: no automatic new work/release until that lifecycle policy is tested.

`enqueue(task_id, operation, payload)` persists exact delivery identity/body; `flush_one()` sends FIFO, deletes only on acknowledgment, retries transport/429/server errors with bounded exponential delays, and blocks after five failures or authorization/validation/fencing conflicts. No automatic unblocking, credential replacement or task execution retry. Outbox capacity 1000; maximum serialized item 2KiB. Caller must provide stable event/completion UUIDs and checkpoint revisions. Blocking the head intentionally stops later completion from overtaking prior delivery. Payload content must be non-secret; this foundation does not claim general secret detection.

This is a tested library, **not yet an unattended cross-platform connector application**. Pairing UI/secure credential persistence, scheduler/adaptive polling, capability discovery, claim release/reconciliation policy, local permission executor and real Windows/Linux-to-hub tests remain pending. No Hermes or other provider invocation exists. SQLite tests/fake transport are not real E2E proof. Do not run hub migrations without owner approval.

## Monitoring runtime and onboarding

From repository root:

    python3 -m connector.runtime capabilities
    python3 -m connector.runtime onboard --hub https://your-hub.example --state-dir /private/local/path
    python3 -m connector.runtime run --state-dir /private/local/path --once
    python3 -m connector.runtime run --state-dir /private/local/path

Onboarding prompts for code using getpass (not argv/log). Exchange is attempted once; lost response requires owner recovery/new code, not repeated token issuance. Existing local credentials are never overwritten. Do not run against the real hub until its migrations are explicitly approved/applied. No daemon/service autostart is installed.

Current credential backend: POSIX current-user-owned 0700 directory and exclusive 0600 JSON file with fsync and no-follow open; credential load rejects unsafe ownership/mode/symlink. This is protected local storage, **not encryption or protection against root/current-user compromise**. Use a non-shared nonsynchronized directory outside repository. Windows fails closed until a native secure backend is implemented; do not weaken ACL checks to make it work. A crash/disk failure after remote enrollment can require owner revocation and manual recovery; runtime will not overwrite the file.

Runtime sends heartbeat and at most one due FIFO delivery, reconciles one held claim, sleeps 60 seconds on success and backs off to 900 seconds on transport failures. SIGINT/SIGTERM stop new iterations; a network call may take up to its 15-second timeout. 401/403 stops rather than reenrolling. Runtime never calls poll or executes tasks. Capability command reports local OS/architecture/Python and supported connector operations, execution_enabled=false; does not scan credentials/agent installations or claim model availability. Capability synchronization to the hub and Windows support remain pending. Runtime tests use fake transport, not a real enrolled device.

Each monitoring tick now uploads the bounded capability report to `POST /api/v1/device/capabilities` after heartbeat. Hub stamps receipt time and replaces only that authenticated device's report; reported hardware/software is self-reported metadata, never authorization or proof a provider is usable. Protocol 1 only accepts execution_enabled=false and connector feature allowlist. Failure retains local discovery via the next tick (latest-value replacement rather than an unbounded historical outbox). No model/provider access is enabled by capability upload.

## Phase 2 permission and recovery boundary

`ExecutionPolicy` in `connector/policy.py` rejects all execution/write/shell/provider operations; cloud payloads cannot enable them. Metadata-only path access is bounded to a configured existing workspace after symlink resolution. This is a fail-closed pre-execution contract, not an OS sandbox.

`release_terminal(key)` requires a fresh server reconciliation showing succeeded/failed/interrupted and an empty outbox before deleting the local claim receipt. Unknown, missing, active and lease-expired outcomes are not released. Current runtime intentionally does not call poll or release automatically. Phase 3 must opt into an accepted adapter explicitly, not change capability claims to bypass the policy.

## Windows credentials and integration acceptance

Windows now uses native Credential Manager (CredReadW/CredWriteW, generic current-user local-machine credential) via ctypes; no package installation, exported token file or plaintext fallback. Target names are deterministic hashes of the state-directory path. Backend rejects replacement and frees read buffers. This does not defend against other processes running as the same user/admin. Concurrent onboarding to the same target is unsupported: run a single onboarding process. Windows native vault roundtrip/cleanup test exists but is skipped on Linux; do not claim Windows verified until run on a real Windows device. SQLite state remains local metadata, not token storage; Windows state-directory ACL hardening remains an operational requirement before sensitive artifacts are stored.

Explicit integration probes (not default PHPUnit/unit discovery):
- `tests/Integration/phase2_mysql_contention.php`: local-only MySQL/pcntl probe through Lerd tinker. Creates its own synthetic owner, runs concurrent claim/exchange workers, cleans synthetic data. No schema reset.
- `tests/Integration/phase2_https_connector.py`: requires a private local synthetic fixture created by approved validation; exchanges pairing over HTTPS with normal TLS validation, sends heartbeat/capability, claims/delivers/reconciles synthetic result. No AI execution. Raw fixture must never be committed; owner fixture cleanup is mandatory after test.

Observed Linux HTTPS and MySQL probes passed on 2026-12-07. Those are real integration evidence distinct from mocked Python unit tests. Windows secure-vault acceptance remains pending.

## Durable execution result journal (Phase 3 opt-in library)

`execute_one` now calls `begin_execution(task, attempt)` after started delivery and before invoking the adapter. This requires a matching local held claim and empty outbox; duplicate invocation rows fail closed. The private local SQLite `executions` table stores the task/attempt, stable completion UUID and optional confirmed result. It contains no provider credentials. Result metadata is sensitive: keep state local/private and never synchronize it. Journal capacity is 1000 entries; stop for operator review when full, rather than silently deleting recovery evidence. No MySQL schema change is needed.

`save_execution_result(attempt, text)` commits a confirmed <=1000-byte response before `recover_execution_result(attempt)` queues completion. The latter can be explicitly called again on an existing Connector after restart; it only requeues saved text and the ORIGINAL completion UUID. Run ordinary FIFO delivery afterward; queuing does not prove server acknowledgment. Identical queued path/body is locally deduplicated; a repeat after acknowledgment remains server-idempotent. It never invokes Hermes. Conflicting saved text, missing receipt or NULL result is rejected. A crash before result commit remains unknown; do not rerun to recover it.

This closes local saved-result delivery recovery, NOT Hermes admission/session identity recovery, active cancellation or full web-origin E2E acceptance. No new automatic polling/execution or recovery CLI is enabled. Tests exercise real SQLite reopen and offline-delivery boundaries with fake hub/model; no new provider inference was performed.


## Explicit Linux gateway lifecycle

Monitoring `run` stays non-executing. Approved local operator execution requires:

```bash
python3 -m connector.runtime execute --enable-hermes --hermes-root /trusted/isolated/hermes --workspace /approved/workspace --state-dir /private/state --task-id TASK_UUID
python3 -m connector.runtime recover --enable-hermes --hermes-root /trusted/isolated/hermes --workspace /approved/workspace --state-dir /private/state --attempt ORIGINAL_ATTEMPT_UUID
python3 -m connector.runtime cancel --enable-hermes --hermes-root /trusted/isolated/hermes --workspace /approved/workspace --state-dir /private/state --attempt ORIGINAL_ATTEMPT_UUID
python3 -m connector.runtime release --state-dir /private/state --claim-key ORIGINAL_CLAIM_UUID
```

Never repeat execute to recover an unknown prompt. Read-only recover consults original session/admission only; missing identity remains manual-review. Cancel acknowledgement is not terminal cancellation; inspect final receipt. Token counts are runtime-reported, not quota. The temporary acceptance device was revoked and cannot be reused. See docs/PHASE3_ACCEPTANCE.md for evidence and remaining limits.

## Phase 4A result transport

Confirmed results now allow 256 KiB UTF-8 bytes, persisted before delivery. Small results use legacy completion only when its 2 KiB JSON envelope also fits; otherwise the dedicated `/result` endpoint has a finite 1574912-byte envelope. Control requests remain 2 KiB. Recovery responses and Hermes receipt capture use a separate finite 2 MiB budget for result plus metadata. No truncation or inference retry on overflow. Session mapping is sent before prompt admission; mapping delivery failure stops admission and preserves the original local fence for manual review. Canonical conversation context is server-prepared within 8000 bytes; native session reuse is not claimed. Deploy the Phase 4A migration/server before using the updated connector.

## Phase 4B explicit trusted single-task runner

Monitoring is unchanged. To opt in, the owner creates a private 0600 JSON file with exactly `{"enabled":true,"hermes_root":"/absolute/isolated/hermes","workspace":"/absolute/approved/workspace"}`. No provider/auth values belong in it. Run:

```bash
python3 -m connector.runtime work --enable-hermes --runner-config /absolute/private/runner.json --state-dir /absolute/private/state --task-id TASK_UUID
```

The target is explicit; this is not a daemon or automatic pending-task consumer. Existing held/unknown claims fence all new admission. It recovers original session/results, renews only original mapped leases and releases only server-terminal claims with empty outbox. Recovery budget is five cycles (30/60/120/120 second interruptible waits), not inference retries. Place a `STOP` file in the private state directory or send SIGINT/SIGTERM for local emergency stop. Active cancellation may remain unacknowledged/unsettled during network/provider failure; never infer that stopping this process stopped Hermes. Keep STOP until operator review; use original `recover`/`cancel` commands, never repeat an unknown prompt. Runner availability is not advertised as universal provider readiness; monitoring capability reports remain execution-disabled.

## Phase4D incremental delivery and cancellation

Original-session inspect optionally queries `session.events.since` using a private durable replay epoch/cursor captured before submit. Only original admission `message.delta` events become bounded progress entries; cursor and local deltas commit together. Missing/truncated replay disables partial capture, never reconstructs output or re-infers. Up to512 ordered4096-byte updates and256KiB aggregate; FIFO/idempotent hub ingestion,5-second browser polling. Final receipt always authoritative. No real streaming acceptance yet. Owner cancellation requests arrive in original claim reconciliation; acknowledged interrupt is a distinct event from terminal/interrupted. Pending never-claimed cancellation means no inference. Device selection is enforced by hub claim. Modes remain preference metadata, not routing or tool permission expansion.

## Owner operations and safe diagnostics

Use [OWNER_GUIDE.md](OWNER_GUIDE.md) for browser pairing, normal-terminal monitoring, read-only `status`, local `stop`, explicit execution and recovery. Monitor shares Linux execution lock and never claims tasks. Optional runtime report is observation-only (including last provider state); top-level execution_enabled remains false. Raw provider error text is not synchronized: diagnostics retain safe reason/status/actual counts/reset and fingerprint only. Explicit429 evidence overrides misleading upstream auth_permanent for presentation, without modifying upstream or retrying inference. Existing journal results/completion IDs remain immutable.
