# Agent Management App — Agent Instructions

## Purpose

This file defines repository-wide rules for AI coding agents working on `agent-management-app` (Laravel 13 + Inertia.js v3 + React 19 + TypeScript + Tailwind CSS v4 + shadcn `base-nova` / `@base-ui/react`).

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

Before implementing a task, read `docs/context/README.md` and only the owning module checkpoint(s).

---

## 3. Canonical Blueprint Structure

```text
agent-management-app/
├── app/
│   ├── Actions/                  # Single-purpose domain/Fortify actions (DB transactions)
│   ├── Http/
│   │   ├── Controllers/          # Thin invokable/resource controllers returning Inertia or Redirect
│   │   ├── Middleware/           # HandleInertiaRequests
│   │   └── Requests/             # FormRequest validation & authorize()
│   ├── Models/                   # Eloquent models (strict mode enabled outside production)
│   ├── Policies/                 # Model authorization policies
│   ├── Providers/                # AppServiceProvider, FortifyServiceProvider
│   └── Services/                 # Multi-step domain workflows when an Action is insufficient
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
│   ├── css/
│   │   ├── app.css               # Tailwind v4, shadcn base-nova tokens, dark mode, Geist font
│   │   └── web-theme.css         # Shared Web layout, table, and card surface rules
│   ├── js/
│   │   ├── app.tsx               # Inertia v3 React entrypoint + ThemeProvider + Toaster
│   │   ├── components/
│   │   │   ├── ui/               # shadcn base-nova (@base-ui/react) primitives
│   │   │   ├── sidebar/          # AppSidebar, NavMain, NavUser, sidebar-navigation.ts
│   │   │   ├── app-error-boundary.tsx
│   │   │   ├── form-field.tsx
│   │   │   ├── page-header.tsx
│   │   │   ├── status-badge.tsx
│   │   │   ├── summary-card.tsx
│   │   │   └── table-state.tsx
│   │   ├── hooks/                # use-mobile.ts
│   │   ├── layouts/              # app-layout.tsx, auth-layout.tsx
│   │   ├── lib/                  # utils.ts (cn)
│   │   ├── pages/                # Inertia page components (pages/<domain>/<view>.tsx)
│   │   └── types/                # SharedProps, AuthUser, FlashMessages
│   └── views/app.blade.php
├── routes/web.php
└── tests/
```

---

## 4. Runtime, Lerd & Verification Gates

This project runs on **Lerd** (`agent-management-app.test`, PHP 8.5 FPM container, Node 22, MySQL, Redis, Mailpit) with **Bun** as the JavaScript package manager (`bun.lock`).

- Run PHP/Artisan/Composer/Pint/PHPUnit commands through Lerd (`lerd` MCP `exec` tool or `lerd artisan` / `lerd php`), not host PHP.
- Run JS/TS commands with `bun` (`bun run typecheck`, `bun run build`).
- Add shadcn primitives via `bunx shadcn@latest add <component>` following `components.json` (`base-nova`).
- Never run `migrate`, schema resets, or destructive database operations without explicit user instruction.

Required pre-handoff verification gates:
- `bun run typecheck` (`tsc --noEmit`)
- `bun run build` (`vite build`)
- `vendor/bin/pint --test` (via Lerd `exec`)
- `php artisan test` (via Lerd `exec`)


## Personal AI OS documentation routing

Preserve the existing instructions above. Read `docs/context/README.md` and the owning checkpoint first. Product/discovery work additionally reads `docs/context/checkpoint/personal-ai-os.md`; `docs/MASTER_PLAN.md` maps documentation responsibilities. Complete product reference: `docs/specs/personal-ai-os-v1.md` (initial mission is §42, Phase 0/1 only). Integration work uses `docs/INTEGRATIONS.md`; connector design uses `docs/ARCHITECTURE.md` and `docs/SECURITY.md`; milestone planning uses `docs/ROADMAP.md`; evidence and continuation use `docs/PROGRESS.md` and `docs/HANDOVER.md`. Do not read every document for every task. New installation/authentication, migration execution, production changes and additional spending require approval. No integration is working merely because documentation or a UI exists.
