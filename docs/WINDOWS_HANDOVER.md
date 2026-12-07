# Continuation at home — Windows

Windows is a separate pending acceptance gate by explicit owner decision (2026-12-07). Phase 3 Linux work may proceed; Windows must never be reported verified from Linux tests.

1. Bring the repository source/approved branch through your normal private Git workflow. Current workspace has uncommitted changes: verify they have actually been preserved before leaving this machine. Do not assume a remote push happened; none was performed by this agent.
2. Read AGENTS.md, docs/context/README.md, current Personal AI OS checkpoint and latest PROGRESS entry. Linux phase 3 task reached execution but timed out: unknown outcome, no success/cancellation claim, checkpoint retained. Do not automatically rerun that admission.
3. Never copy Linux Hermes auth.json/.env, Codex OAuth files, device.json, SQLite outbox, provider cookies, account-switcher databases or private validation fixtures. Windows gets its own owner-approved pairing/device credential and separate native provider login only when required.
4. With installed Python, run `python -m unittest discover -s connector/tests -v`. The Windows Credential Manager native roundtrip test must pass and remove its synthetic entry. POSIX-only tests may skip; record exact results, not assumed parity.
5. Validate state directory ACL for current user before sensitive artifacts; Python chmod alone is not Windows ACL proof. Windows vault implementation exists but has NOT been exercised here. Onboarding concurrent to same vault target remains unsupported.
6. Local `.test` on Linux is not automatically reachable from Windows. Select an approved HTTPS hub reachable from Windows; do not disable TLS checks, expose ports, create tunnels or deploy production just to bypass this. Windows home environment Lerd/PHP compatibility must be inspected, not assumed.
7. When hub access is approved, owner issues a fresh pairing code, then run `python -m connector.runtime onboard --hub https://APPROVED-HUB --state-dir PRIVATE-LOCAL-DIR`. Code is prompted, never pasted into chat. Use `capabilities` then `run --once`; no daemon/agent execution enabled by this command.
8. Phase 3 adapter in connector/hermes.py is explicitly POSIX/Linux only, opt-in. Windows execution is not supported by that adapter. Do not remove guards or reuse Linux HOME to make it run.

No paid services, automatic billing or production mutation authorized. Full Phase 3 web acceptance, cancellation acknowledgment and Windows execution remain separate work.
