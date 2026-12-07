# Architecture Overview

## Stack

- **Backend**: Laravel 13 (`php ^8.3`, running PHP 8.5 FPM in Lerd)
- **Authentication**: Laravel Fortify (`^1.44`) + Laravel Passkeys (`laravel/pao ^1.0.6`) with 2FA & Passkey support
- **SPA Bridge**: Inertia.js Laravel (`^3.8`) + `@inertiajs/react` (`^3.11.0`)
- **Frontend**: React 19 (`^19.3.1`), TypeScript (`^7.0.2`), Tailwind CSS v4 (`@tailwindcss/vite`), `shadcn` (`base-nova`) + `@base-ui/react`, `lucide-react`, `sonner`, `next-themes`
- **Build & Tooling**: Vite 8 (`laravel-vite-plugin ^3.1`), Bun (`1.4.4`), Laravel Pint, PHPUnit 12

## Backend Laravel Blueprint (`app/` & `routes/`)

1. **Routes (`routes/web.php`)**:
   - Declare named routes pointing exclusively to Controllers (no inline business logic closures).
   - Apply auth/verified/policy middleware at the route or controller boundary.
2. **Controllers (`app/Http/Controllers/`)**:
   - Thin invokable or REST resource controllers (`HomeController`, `DashboardController`, etc.).
   - Delegate validation to Form Requests (`app/Http/Requests/`), authorization to Policies (`app/Policies/`), and writes to Actions (`app/Actions/`) or Services (`app/Services/`).
   - Return `Inertia::render(...)` with explicit, minimal serialized props or `RedirectResponse` with flash (`status`, `success`, `error`).
3. **Requests (`app/Http/Requests/`) & Policies (`app/Policies/`)**:
   - Validate all untrusted input via `FormRequest` rules and enforce object-level access via Policies.
4. **Actions & Services (`app/Actions/`, `app/Services/`)**:
   - Own atomic multi-table workflows wrapped in `DB::transaction(...)` and explicit domain invariants.
5. **Models (`app/Models/`)**:
   - `Model::shouldBeStrict(! app()->isProduction())` is active in `AppServiceProvider::boot()` to catch lazy loading (N+1), missing attributes, and unfillable mass assignment during development/testing.
   - Use PHP 8 attributes `#[Fillable]` / `#[Hidden]` and explicit `casts()`.

## Inertia Boundary & Frontend Blueprint (`resources/js/`)

1. **Shared Props (`HandleInertiaRequests` ↔ `resources/js/types/index.ts`)**:
   - Shares `name`, `auth.user` (safe subset only), and `flash` (`status`, `success`, `error`).
   - `AddLinkHeadersForPreloadedAssets` is registered in `bootstrap/app.php` for asset preloading.
2. **UI Primitives (`resources/js/components/ui/`)**:
   - Managed via `components.json` (`shadcn` `base-nova`, `@base-ui/react`, `cn()` from `@/lib/utils`).
3. **Shared Shell & Patterns (`resources/js/components/`, `resources/js/layouts/`)**:
   - `AppLayout` provides `SidebarProvider` + `AppSidebar` + `.web-appbar` + `main.web-content` + `AppErrorBoundary` + flash toast sync (`sonner`).
   - `AuthLayout` provides centered `Card` layout for Fortify auth flows.
   - Shared composites: `PageHeader`, `SummaryCard`, `StatusBadge`, `TableState`, `FormField`.
4. **Pages (`resources/js/pages/`)**:
   - Kebab-case files organized by module (`pages/welcome.tsx`, `pages/dashboard.tsx`, `pages/auth/*`).
   - Use Inertia `<Link>`, `useForm`, `<Form>`, and `router` for navigation and mutations; avoid mirroring server props into client `useState`.
