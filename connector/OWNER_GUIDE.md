# Operate Personal AI OS locally (Linux)

No Codex session, new installation, OAuth repeat, or provider request is required for monitoring.

## 1. Open the application

If Lerd is stopped, run `lerd start` in your own terminal. Open [Personal AI OS](https://agent-management-app.test/chat) and sign in with your existing account. The built web app does not require a Codex session or a continuous frontend development server. Keep the local machine/Lerd running. If assets need rebuilding, use `bun run build` in the directory below; do not install dependencies again.

## 2. Pair your computer once

Open **Devices → Connect device → Confirm password → Create pairing code**. Use a recognizable device name. Code expires in 5 minutes and is consumed once. On the SAME trusted local computer, open a normal terminal:

```bash
cd /home/firosmalik/Desktop/laravel/agent-management-app
python3 -m connector.runtime onboard --hub https://agent-management-app.test
```

Paste the code at the hidden prompt—not in command arguments or chat. POSIX credential/state directory is `~/.local/share/personal-ai-os-connector`, mode0700, token file0600. Never share/sync this directory. Existing enrollment is not overwritten. Revoking/expiring a device requires deliberate recovery/new enrollment; do not delete unknown journals to re-enroll. Devices page lets you revoke access after password confirmation. Windows secure storage code exists but native execution/ACL acceptance remains deferred.

## 3. Start, monitor, stop

```bash
# Terminal A: monitoring only, stays in foreground
python3 -m connector.runtime run
# Terminal B: read-only local status, no network/provider request
python3 -m connector.runtime status
# Emergency STOP marker; monitor exits within its short interruptible wait
python3 -m connector.runtime stop
```

Ctrl+C also stops foreground monitoring. Close the terminal and it is no longer guaranteed to run; no background service is installed. A process supervisor can run the same command with this exact WorkingDirectory, but unattended execution is not accepted. Linux monitor/executor share a nonblocking process lock: do not run them concurrently against one journal. `--state-dir /absolute/private/path` must be identical on all commands if you override it.

Local `status` reports credential presence, not live credential validity; revocation/expiry is authoritative on the hub. It never probes provider availability.

Status meanings:
- **Recent heartbeat**: hub recently received a heartbeat; not proof of inference availability. After3 minutes it becomes offline/not started. Timestamps may be stale.
- **Connector process active**: local process lock held. Hub only knows its last reported mode.
- **Execution disabled / explicit task only**: local opt-in boundary, not a cloud-granted permission. Monitoring remains disabled even if a runner config exists.
- **Hermes launcher present, not probed**: file observation only; gateway/auth/model health not established. `not checked` is not missing.
- **Provider unknown / last success / rate limited / auth error**: last observation, not a live availability check. Monitoring does not query the provider. Upstream `auth_permanent` can describe a temporary429; do not assume invalid credentials or repeat OAuth.

## 4. Explicit task execution (only when provider is available)

Messages remain pending until an owner explicitly runs the selected task. Copy its UUID from **Execution details**. Never choose an unrelated queued task for testing. Create a local0600 JSON config (no credentials):

```json
{"enabled":true,"hermes_root":"/home/firosmalik/.local/share/personal-ai-os-hermes","workspace":"/home/firosmalik/Desktop/laravel/agent-management-app"}
```

Save as `~/.local/share/personal-ai-os-connector/runner.json`; apply `chmod 600` to that file. Stop monitoring with Ctrl+C before execution. If STOP exists, inspect `status` and reconcile original active/unknown work first. Only after review, remove your own STOP file to explicitly resume; neither UI nor runtime removes it automatically.

```bash
python3 -m connector.runtime status --runner-config "$HOME/.local/share/personal-ai-os-connector/runner.json"
python3 -m connector.runtime work --enable-hermes --runner-config "$HOME/.local/share/personal-ai-os-connector/runner.json" --task-id TASK_UUID
```

This runs/reconciles one explicit task, never the whole queue. Original ambiguous work is never submitted again. No arbitrary shell, adaptive routing, tools, account switching or paid fallback is enabled. **While429 remains blocked, do not run this command just to probe availability.**

## 5. Cancellation and recovery

Use **Cancel task** in chat. Pending/unclaimed tasks settle without inference. Active cancellation waits for the original runner/device. Acknowledged interrupt is NOT terminal cancellation. Local STOP/SIGTERM attempts original-session interruption while active; network/provider failures may leave outcome unknown. Do not infer that a terminated process stopped Hermes.

Read original task/attempt IDs and the private journal before recovery. `work` can reconcile a held original task; it never resubmits a journaled prompt. Existing operator commands remain:

```bash
python3 -m connector.runtime recover --enable-hermes --hermes-root /home/firosmalik/.local/share/personal-ai-os-hermes --workspace /home/firosmalik/Desktop/laravel/agent-management-app --attempt ORIGINAL_ATTEMPT_UUID
python3 -m connector.runtime cancel --enable-hermes --hermes-root /home/firosmalik/.local/share/personal-ai-os-hermes --workspace /home/firosmalik/Desktop/laravel/agent-management-app --attempt ORIGINAL_ATTEMPT_UUID
```

Unknown session/admission or expired delivery may require operator reconciliation through the original task. Never erase journals, clone credentials, or run `execute` again to recover unknown work. Keep one process per journal. After finishing execution, monitoring can be restarted without execution opt-in.

## Validation boundary

Standalone process start/status/STOP tested using a clearly identified deterministic hub double (no network/provider). Existing HTTPS pairing/heartbeat/revocation mechanism reused and owner-scoping tested. Real inference/multi-turn/streaming/long-answer/cancellation/offline-recovery Phase4I acceptance remains pending. No claim of installed daemon, production readiness, universal provider support, or additional spending.

## Resource preferences (no provider calls)

Open **AI resources → Providers** to register metadata or the existing bounded Codex adapter. **Models** supports search/filter, configuration, enable/disable and the star action for default model. The chat composer selector saves a supported execution path; it does not verify access or start execution. Disabling a provider/model prevents new sends/claims; original journal reconciliation remains available. Account profiles are labels only, never sign-in or automatic account selection. Credentials stay on authorized devices. Rate-limited is the last known observation, not a permanent auth failure or a live probe. Antigravity/Gemini/local candidates cannot execute until their dedicated adapter/security/cost contracts are verified.
