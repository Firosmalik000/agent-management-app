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
