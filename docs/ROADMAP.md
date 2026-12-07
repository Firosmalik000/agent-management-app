# Roadmap, Prioritized Backlog and PoC

Only Phase 0/1 discovery is authorized by the current mission. Later work below is planned, NOT implemented.

## P0 — close integration discovery gaps (next recommended milestone)

1. Approve a dedicated local Hermes installation/profile. Download official installer for inspection first, pin a release, inspect dependency/permission impact, then install without overwriting existing configs. New installation/authentication requires approval under spec §17.
2. Locate native Antigravity master skills through its documented settings/CLI, not a recursive home scan. Inspect metadata/dependencies only; preserve originals.
3. Validate the permitted existing-subscription authentication route. Owner performs any new login. No API key fallback, credential-store copy or account rotation.
4. One minimal no-file-write prompt, restricted toolset, one model, hard timeout. Record exact Hermes/CLI versions, final response, event schema, errors and real available usage. Test cancellation and restart semantics separately. Do not call this full web PoC.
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
