# Agent Management App — Agent Instructions

## Purpose

This file defines repository-wide rules for AI coding agents working on `agent-management-app` (Laravel 13 + Inertia.js v3 + React 19 + TypeScript + Tailwind CSS v4).

Goals:
- Predictable, boring, linear implementation
- Clear boundary between Laravel server authority and Inertia React UI
- Minimal abstraction and strict task scope
- Easy handoff via module checkpoints

> Prefer stupid simple code instead of smart code.

Do not invent business requirements. When behavior or ownership is unclear, surface the unresolved decision in the owning checkpoint instead of guessing.

---

## 1. Instruction Priority

When instructions conflict, follow this priority:

1. Explicit requirements from the current user request
2. The relevant current module checkpoint under `docs/context/checkpoint/`
3. Approved feature specifications under `docs/specs/` (when present)
4. `docs/context/README.md`
5. `docs/context/architecture.md`
6. `docs/context/code-standards.md`
7. `docs/context/ui-context.md`
8. `docs/context/ai-workflow-rules.md`
9. Existing implementation

Existing source is an implementation reference, not an absolute source of truth. Never override an approved checkpoint or specification.

---

## 2. Checkpoint-Based Development Context

The canonical project index is:

```text
docs/context/README.md
```

Module checkpoints live under:

```text
docs/context/checkpoint/
```

Each checkpoint records:
- ownership (routes, controllers, models, tables, UI surfaces)
- implemented current-source capability
- intentionally unimplemented or unapproved behavior
- approved invariants and boundaries
- evidence level and environment
- deployment and manual-QA status
- unresolved owner decisions
- immediate next action

Before implementing a task, read `docs/context/README.md` and only the owning module checkpoint(s).

---

## 3. Repository Structure

```text
agent-management-app/
├── app/
│   ├── Actions/Fortify/
│   ├── Http/
│   │   ├── Controllers/
│   │   └── Middleware/HandleInertiaRequests.php
│   ├── Models/
│   └── Providers/
├── bootstrap/
├── config/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── docs/
│   └── context/
│       ├── README.md
│       ├── ai-workflow-rules.md
│       ├── architecture.md
│       ├── code-standards.md
│       ├── ui-context.md
│       └── checkpoint/
├── resources/
│   ├── css/app.css
│   ├── js/
│   │   ├── app.tsx
│   │   ├── components/
│   │   ├── layouts/
│   │   ├── pages/
│   │   └── types/
│   └── views/app.blade.php
├── routes/web.php
└── tests/
```

---

## 4. Runtime, Lerd & Verification Gates

This project runs on **Lerd** (`agent-management-app.test`, PHP 8.5 FPM container, Node 22, MySQL, Redis, Mailpit) with **Bun** as the JavaScript package manager (`bun.lock`).

- Run PHP/Artisan/Composer/Pint/PHPUnit commands through Lerd (`lerd` MCP `exec` tool or `lerd artisan` / `lerd php`), not host PHP.
- Run JS/TS commands with `bun` (`bun run typecheck`, `bun run build`).
- Never run `migrate`, schema resets, or destructive database operations without explicit user instruction.

Required pre-handoff verification gates:
- `bun run typecheck` (`tsc --noEmit`)
- `bun run build` (`vite build`)
- `vendor/bin/pint --test` (via Lerd `exec`)
- `php artisan test` (via Lerd `exec`)
