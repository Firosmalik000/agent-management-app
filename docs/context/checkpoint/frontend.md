# Frontend Checkpoint

## Current continuation — 2026-12-08

Phase 3 Linux remains IN PROGRESS, not full PoC acceptance. Latest verified slice: authenticated web submission (`GET /tasks/create`, `POST /tasks`) queues through the existing owner-scoped idempotent Foundation service and redirects to the existing owner-only result view. Sidebar exposes New task. Session/CSRF, HTTPS, no-store, bounded payload and 5/min throttle remain enforced; no connector or model starts from the form. Original recovered Hermes task is not replayed.

Verification: 31 Laravel tests / 394 assertions; Python 17 passed / 1 Windows-native skipped; typecheck, build and Pint pass. Existing >500kB build warning remains. Live unauthenticated HTTPS GET redirects 302 to login. Authenticated browser interaction/responsive QA and successful live submission profiling remain unverified (optimize_route returned zero samples). No migration, installation, provider prompt, credential changes, production change or additional expense.

Next: use an owner-authorized browser session to verify submission→pending/result at mobile and desktop widths and capture request lenses/profiling. Then complete bounded streaming capture, durable automatic original-session recovery, usage and acknowledged cancellation before declaring §35 accepted. Windows vault/runtime/ACL remains separately deferred. Do not advance Phase 4 or repeat original execution.


## Ownership

Owns the client-side build pipeline, TypeScript configuration, `shadcn` (`base-nova`) UI design system, Tailwind CSS v4 theme contract, Inertia v3 React 19 entrypoint, sidebar/app shell, shared components, and page components:
- Design system & build config (`package.json`, `bun.lock`, `components.json`, `tsconfig.json`, `vite.config.js`)
- Root Blade template (`resources/views/app.blade.php`)
- CSS tokens & Web contract (`resources/css/app.css`, `resources/css/web-theme.css`)
- Inertia React entrypoint & types (`resources/js/app.tsx`, `resources/js/types/index.ts`)
- Utilities & hooks (`resources/js/lib/utils.ts`, `resources/js/hooks/use-mobile.ts`)
- UI primitives (`resources/js/components/ui/*`)
- Shared composites & sidebar (`resources/js/components/sidebar/*`, `app-error-boundary.tsx`, `form-field.tsx`, `page-header.tsx`, `status-badge.tsx`, `summary-card.tsx`, `table-state.tsx`)
- Layouts & pages (`resources/js/layouts/*`, `resources/js/pages/welcome.tsx`, `resources/js/pages/dashboard.tsx`, `resources/js/pages/auth/*`)

## Implemented current-source capability

### Current working-tree reconciliation — 2026-12-07

- Aligned frontend architecture with the `benson-mitra-sejati-app/apps/web` blueprint using `shadcn` `base-nova` + `@base-ui/react` + `@fontsource-variable/geist` + `sonner` + `next-themes`.
- Added `components.json`, `resources/css/app.css` semantic light/dark CSS variables, `resources/css/web-theme.css`, `resources/js/lib/utils.ts` (`cn`), and `resources/js/hooks/use-mobile.ts`.
- Added core UI primitives under `resources/js/components/ui/` (`avatar`, `badge`, `breadcrumb`, `button`, `card`, `collapsible`, `dropdown-menu`, `field`, `input`, `label`, `popover`, `separator`, `sheet`, `sidebar`, `skeleton`, `sonner`, `table`, `tooltip`).
- Added shared blueprint components (`AppErrorBoundary`, `PageHeader`, `StatusBadge`, `SummaryCard`, `TableState`, `FormField`) and Inertia-native sidebar navigation (`AppSidebar`, `NavMain`, `NavUser`, `sidebar-navigation.ts`).
- Upgraded `resources/js/app.tsx` (`ThemeProvider` + `TooltipProvider` + `Toaster`), `AppLayout` (collapsible sidebar + `.web-appbar` + breadcrumb + flash-to-toast sync + error boundary), `AuthLayout`, `welcome`, `dashboard`, and all 6 Fortify auth pages.

### Operational capabilities

- **Type-Safe Inertia React v3**: Strict TypeScript (`strict: true`) with typed `SharedProps`, `AuthUser`, and `FlashMessages`.
- **Blueprint UI Design System**: `shadcn` `base-nova` tokens, Geist Variable font, dark/light theme toggling, collapsible sidebar navigation, and toast notifications.
- **Resilient Rendering**: `AppErrorBoundary` catches runtime/stale-chunk failures with guarded reload recovery.
- **Bundled Assets**: Vite builds split page chunks, CSS (`126.95 kB`), and `Geist Variable` fonts cleanly to `public/build/`.

## Intentionally unimplemented or unapproved behavior

- Server-Side Rendering (`ssr.tsx`) is not configured yet (client-side rendering only; `config/inertia.php` safely skips SSR when `bootstrap/ssr/ssr.mjs` is absent).
- Authenticated profile/2FA/Passkey management UI pages are not implemented yet.
- Frontend component test runner (Vitest / Happy-DOM) is not installed yet.

## Approved invariants and boundaries

- All Inertia page components must live under `resources/js/pages/` with `.tsx` extensions matching `config/inertia.php` and `resources/js/app.tsx`.
- UI primitives must come from `resources/js/components/ui/` following `components.json` (`base-nova` / `@base-ui/react`); avoid duplicate ad-hoc button/input primitives.
- Use `bun` as the sole JS package manager (`bun.lock`); do not reintroduce `package-lock.json`.
- Keep server state in Inertia page/shared props; derive UI values during render rather than synchronizing props into `useState` via `useEffect`.
- Internal navigation must use Inertia `<Link>` or `router`; mutations must use `useForm` / `<Form>`.

## Evidence level and environment

- Runtime and environment: Bun 1.4.4, Vite 8.4.1, TypeScript `^7.0.2`, React 19.3.1, `@inertiajs/react` 3.11.0, `@base-ui/react` 1.9.0, `shadcn` 4.24.1, Tailwind CSS 4.
- Typecheck (`bun run typecheck`): passed (0 errors).
- Production build (`bun run build`): passed (`vite build` exit 0, `3218 modules transformed`, built in `1.09s`).

## Deployment and manual-QA status

- Local Vite production assets compiled to `public/build/`.
- Manual browser visual/interaction QA (sidebar collapse, dark mode toggle, responsive viewports, form submission) has not been executed yet.

## Unresolved owner decisions

- Whether Inertia SSR should be enabled for production builds or remain CSR-only.
- Whether Vitest + Happy-DOM (as in the `apps/web` blueprint) or Playwright E2E should be added for UI component tests.

## Immediate next action

- Verify the upgraded `welcome`, `login`, `register`, and `dashboard` sidebar layout visually in a browser at `https://agent-management-app.test`.

## Latest original-admission recovery

Original Hermes task recovered without new prompt: PHASE3_LINUX_POC_OK from original session. Root cause inherited 128KiB file-size limit confirmed; adapter limit removed, official scoped gateway restart allowed original admission to finish. One-off operator reconciliation saved response on original hub task. Owner-only /tasks/{uuid} result page implemented; automated owner/guest/cross-owner test passes. 30 Laravel tests/353 assertions; Python17 pass/1 Windows skip; app gates pass. Browser visual/login verification not performed; full Phase3 acceptance remains pending automatic recovery/web-origin flow/cancellation. Windows deferred separately. See latest PROGRESS.
