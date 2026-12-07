# Frontend Checkpoint

## Ownership

Owns the client-side build pipeline, TypeScript configuration, Tailwind CSS v4 setup, Inertia v3 React 19 entrypoint, shared layouts/components, and page components:
- Build & TypeScript config (`package.json`, `bun.lock`, `tsconfig.json`, `vite.config.js`)
- Root Blade template (`resources/views/app.blade.php`)
- CSS & Fonts (`resources/css/app.css`)
- Inertia React entrypoint & types (`resources/js/app.tsx`, `resources/js/types/index.ts`)
- Shared UI primitives & layouts (`resources/js/components/*`, `resources/js/layouts/*`)
- Inertia pages (`resources/js/pages/welcome.tsx`, `resources/js/pages/dashboard.tsx`, `resources/js/pages/auth/*`)

## Implemented current-source capability

### Current working-tree reconciliation — 2026-12-07

- Standardized on `bun` (`bun.lock`) by removing duplicate `package-lock.json` and stale `public/hot`.
- Added `typecheck` script (`tsc --noEmit`) to `package.json` and created strict `tsconfig.json` with `@/*` path alias.
- Updated `vite.config.js` with `@vitejs/plugin-react`, `@tailwindcss/vite`, `@` alias, and `resources/js/app.tsx` input.
- Created `resources/views/app.blade.php` with `@fonts`, `@viteReactRefresh`, `@vite(['resources/css/app.css', 'resources/js/app.tsx'])`, and `@inertiaHead` / `@inertia`.
- Removed obsolete `resources/js/app.js` and `resources/views/welcome.blade.php`.
- Created typed `resources/js/app.tsx` using Inertia v3 `createInertiaApp` and `resolvePageComponent` targeting `./pages/**/*.tsx`.
- Added `resources/js/types/index.ts`, `FormField`, `PrimaryButton`, `AuthLayout`, `AppLayout`, `welcome`, `dashboard`, and 6 Fortify auth pages (`login`, `register`, `forgot-password`, `reset-password`, `confirm-password`, `two-factor-challenge`).

### Operational capabilities

- **Type-Safe Inertia React v3**: Strict TypeScript (`strict: true`) with typed `SharedProps`, `AuthUser`, and `FlashMessages`.
- **Reusable Accessible Forms**: `FormField` provides paired `<label>`, `aria-invalid`, `aria-describedby`, keyboard focus rings, and inline server validation error display.
- **Bundled Assets**: Vite builds split page chunks, Tailwind CSS v4 (`59.35 kB`), and `Instrument Sans` fonts cleanly to `public/build/`.

## Intentionally unimplemented or unapproved behavior

- Server-Side Rendering (`ssr.tsx`) is not configured yet (client-side rendering only; `config/inertia.php` safely skips SSR when `bootstrap/ssr/ssr.mjs` is absent).
- Authenticated profile/2FA/Passkey management UI pages are not implemented yet.
- Frontend component test runner (Vitest / Playwright) is not installed yet.

## Approved invariants and boundaries

- All Inertia page components must live under `resources/js/pages/` with `.tsx` extensions matching `config/inertia.php` and `resources/js/app.tsx`.
- Use `bun` as the sole JS package manager (`bun.lock`); do not reintroduce `package-lock.json`.
- Keep server state in Inertia page/shared props; derive UI values during render rather than synchronizing props into `useState` via `useEffect`.
- Internal navigation must use Inertia `<Link>` or `router`; mutations must use `useForm` / `<Form>` so CSRF and validation errors remain coherent.

## Evidence level and environment

- Runtime and environment: Bun 1.4.4, Vite 8.4.1, TypeScript `^7.0.2`, React 19.3.1, `@inertiajs/react` 3.11.0, Tailwind CSS 4.
- Typecheck (`bun run typecheck`): passed (0 errors).
- Production build (`bun run build`): passed (`vite build` exit 0, `2789 modules transformed`, built in `661ms`).

## Deployment and manual-QA status

- Local Vite production assets compiled to `public/build/`.
- Manual browser visual/interaction QA (responsive viewports, form submission, dark mode) has not been executed yet.

## Unresolved owner decisions

- Whether Inertia SSR should be enabled for production builds or remain CSR-only.
- Whether a UI component kit (e.g., shadcn/ui primitives) or Playwright E2E suite should be added in the starter phase.

## Immediate next action

- Run a manual browser verification on `https://agent-management-app.test` (or start Lerd `vite` worker for HMR) to visually verify login, registration, and dashboard flows.
