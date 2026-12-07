# Agent Management App — Documentation Index

Last reconciled: 2026-12-07 (initial Inertia v3 + React 19 + TypeScript + Fortify starter setup and local validation).

This file is the canonical index for current project state. Module checkpoints own current capability, constraints, operational readiness, and remaining work. Dated plans or reports are historical references, not authoritative status sources.

## Current working-tree reconciliation — 2026-12-07

- [Platform Checkpoint](checkpoint/platform.md) owns Inertia HTTP middleware wiring (`HandleInertiaRequests`), Fortify authentication views (`FortifyServiceProvider`), `User` 2FA/Passkey traits, `routes/web.php`, and Lerd site runtime (`agent-management-app.test`).
- [Database Checkpoint](checkpoint/database.md) owns the MySQL schema (`agent_management_app`), PHPUnit SQLite `:memory:` test configuration, and all 5 applied migrations (`0001_01_01_000000` through `2026_12_07_045439`).
- [Frontend Checkpoint](checkpoint/frontend.md) owns Bun/Vite/TypeScript configuration (`tsconfig.json`, `vite.config.js`), Inertia root template (`resources/views/app.blade.php`), React 19 entrypoint (`resources/js/app.tsx`), shared layouts/components, and starter pages (`welcome`, `dashboard`, `auth/*`).
- Repository governance and AI instructions configured in `AGENTS.md`, `CLAUDE.md`, and `docs/context/`.

Summary of repository-wide validation gates:
- Typecheck (`bun run typecheck`): passed (0 errors)
- Build (`bun run build`): passed (Vite 8.4.1, all page chunks + Tailwind CSS v4 + Instrument Sans fonts)
- Formatter (`vendor/bin/pint --test` via Lerd): passed
- Tests (`php artisan test` via Lerd): 7 passed / 0 skipped / 0 failed (53 assertions)

## Checkpoint Registry

| Module | Checkpoint File | Core Ownership | Current Status |
| :--- | :--- | :--- | :--- |
| **Platform** | [platform.md](checkpoint/platform.md) | Inertia middleware, Fortify auth, routes, Lerd runtime | Active |
| **Database** | [database.md](checkpoint/database.md) | Schema definitions, migrations, factories, test DB config | Active |
| **Frontend** | [frontend.md](checkpoint/frontend.md) | Vite, TypeScript, React 19, Tailwind v4, Inertia pages | Active |

## Handoff & Branch Context

Current workspace: local directory (not yet initialized as a Git repository unless `git init` is requested).
Starter foundation is complete and verified; ready for domain module development (e.g., Agent Management domain models, migrations, and pages) once product requirements are specified.
