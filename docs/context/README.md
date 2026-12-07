# Agent Management App — Documentation Index

Last reconciled: 2026-12-07 (blueprint alignment: Laravel controller/strict-model structure + shadcn `base-nova` / `@base-ui/react` UI blueprint).

This file is the canonical index for current project state. Module checkpoints own current capability, constraints, operational readiness, and remaining work. Dated plans or reports are historical references, not authoritative status sources.

## Current working-tree reconciliation — 2026-12-07

- [Platform Checkpoint](checkpoint/platform.md) owns Laravel backend blueprint (`HomeController`, `DashboardController`, `Model::shouldBeStrict`, `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets`, `FortifyServiceProvider`, `User` 2FA/Passkey traits, `routes/web.php`) and Lerd site runtime (`agent-management-app.test`).
- [Database Checkpoint](checkpoint/database.md) owns the MySQL schema (`agent_management_app`), PHPUnit SQLite `:memory:` test configuration, and all 5 applied migrations (`0001_01_01_000000` through `2026_12_07_045439`).
- [Frontend Checkpoint](checkpoint/frontend.md) owns the `shadcn` `base-nova` (`@base-ui/react`) UI blueprint (`components.json`, `app.css` + `web-theme.css`, `components/ui/*`, `components/sidebar/*`, `PageHeader`, `SummaryCard`, `StatusBadge`, `TableState`, `AppErrorBoundary`, `FormField`, `AppLayout`, `AuthLayout`, and starter pages).
- Repository governance and canonical blueprint directory structure documented in `AGENTS.md`, `CLAUDE.md`, and `docs/context/`.

Summary of repository-wide validation gates:
- Typecheck (`bun run typecheck`): passed (0 errors)
- Build (`bun run build`): passed (Vite 8.4.1, `public/build/` generated cleanly in 1.09s)
- Formatter (`vendor/bin/pint --test` via Lerd): passed
- Tests (`php artisan test` via Lerd): 7 passed / 0 skipped / 0 failed (53 assertions)

## Checkpoint Registry

| Module | Checkpoint File | Core Ownership | Current Status |
| :--- | :--- | :--- | :--- |
| **Platform** | [platform.md](checkpoint/platform.md) | Backend blueprint, Inertia middleware, Fortify auth, Lerd runtime | Active |
| **Database** | [database.md](checkpoint/database.md) | Schema definitions, migrations, factories, test DB config | Active |
| **Frontend** | [frontend.md](checkpoint/frontend.md) | Vite, TypeScript, React 19, shadcn `base-nova`, Inertia pages | Active |

## Handoff & Branch Context

Current workspace: existing Git repository; discovery audit verified clean initial working tree and HEAD `20a2381a19e3fa37e62aa9bcc97d54050e21a84f`. Do not initialize or replace Git.
Both backend Laravel and frontend Inertia React blueprints are finalized and verified; ready for Agent Management domain module development once product specifications are provided.

## Personal AI OS — initial mission (2026-12-07)

- [Personal AI OS checkpoint](checkpoint/personal-ai-os.md) owns discovery, integration readiness and milestone boundaries.
- [Master plan and documentation ownership](../MASTER_PLAN.md) routes requirements, architecture, security, test evidence, roadmap and handover without duplicating documents.
- [Canonical complete user specification](../specs/personal-ai-os-v1.md) is the product reference; current mission is limited to Phase 0/1 (§42).
- Current rerun: typecheck/build/Pint pass; 7 tests, 53 assertions. Build emits a >500 kB chunk warning. See [actual evidence](../PROGRESS.md).
- Discovery report delivered; Hermes runtime/authentication, native skill inheritance and real provider execution remain pending. No domain implementation is authorized by discovery alone.
