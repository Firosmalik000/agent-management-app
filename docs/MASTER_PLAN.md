# Personal AI OS — Master Plan

Owner: product/platform. Baseline: 2026-12-07 (Asia/Jakarta).

The complete, unchanged user specification is [MASTER DEVELOPMENT SPECIFICATION v1.0](specs/personal-ai-os-v1.md). Its SHA-256 is `47ce20604eb55a043bb517a9a4d1ba43ff757f78d06a364cd0c2c797f26216e4`.

Build a general-purpose personal intelligence workspace, not a coding-only agent dashboard. Preserve the Laravel monolith and native skills. The cloud stores canonical application records; authorized local devices execute work. Hermes is preferred where verified suitable, not assumed operational.

Current authorized scope is specification §42: Phase 0 validation and Phase 1 discovery only. No new domain schema, connector, provider authentication, or production deployment is implemented by this milestone.

## Documentation ownership

- Requirements: this file + canonical specification (§§1–5, 8–30); these jointly fulfill PRD responsibility without duplicating the specification.
- Architecture and design: existing `context/architecture.md`, `context/ui-context.md`, plus [architecture decisions](ARCHITECTURE.md).
- Verified status, testing, limitations: [discovery checkpoint](context/checkpoint/personal-ai-os.md), [progress](PROGRESS.md).
- Integration evidence: [capability matrix](INTEGRATIONS.md).
- Prioritized roadmap, tasks, PoC acceptance: [roadmap](ROADMAP.md).
- Security: [security plan](SECURITY.md).
- Accepted/proposed decisions: architecture and checkpoint; no separate duplicated decision log.
- Continuation: [handover](HANDOVER.md).
- Lessons: evidence is not portability; CLI presence is not authorization; consumer subscription is not generic API entitlement. Preserve these distinctions in future audits.

`context/README.md` remains the canonical current-state index. Module checkpoints retain ownership. Do not read the entire master specification for every small task.
