# Architecture Overview

## Stack

- **Backend**: Laravel 13 (`php ^8.3`, running PHP 8.5 FPM in Lerd)
- **Authentication**: Laravel Fortify (`^1.44`) + Laravel Passkeys / Pao (`^1.0.6`) with 2FA & Passkey support
- **SPA Bridge**: Inertia.js Laravel (`^3.8`) + `@inertiajs/react` (`^3.11.0`)
- **Frontend**: React 19 (`^19.3.1`), TypeScript (`^7.0.2`), Tailwind CSS v4 (`@tailwindcss/vite`), Lucide React
- **Build & Tooling**: Vite 8 (`laravel-vite-plugin ^3.1`), Bun (`1.4.4`), Laravel Pint, PHPUnit 12

## Layering & Ownership

1. **HTTP / Route Layer (`routes/web.php`, `app/Http/Controllers/`, `app/Http/Requests/`)**:
   - Handles auth middleware, Form Request validation, authorization policies, and returns `Inertia::render(...)` or redirects.
   - Keep route closures and controllers thin.
2. **Domain / Action / Service Layer (`app/Actions/`, `app/Services/`)**:
   - Owns multi-step workflows, transactions (`DB::transaction`), and state invariants.
3. **Persistence Layer (`app/Models/`, `database/migrations/`)**:
   - Eloquent models with explicit `#[Fillable]` / `#[Hidden]`, typed `casts()`, and eager-loaded relationships.
4. **Inertia Boundary (`app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/types/index.ts`)**:
   - Shared props (`name`, `auth.user`, `flash`) are strictly minimal and exclude sensitive attributes.
   - `resources/js/types/index.ts` mirrors shared props as the frontend TypeScript contract.
5. **UI Layer (`resources/js/pages/`, `resources/js/layouts/`, `resources/js/components/`)**:
   - Pages live in `resources/js/pages/` (matching `config/inertia.php` `pages.paths`).
   - Use Inertia `<Link>`, `useForm`, `<Form>`, or `router` for navigation and mutations; avoid client-side state duplication of server-owned data.
