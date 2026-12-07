# Platform Checkpoint

## Ownership

Owns the core Laravel HTTP pipeline, backend blueprint structure, Inertia.js server integration, Fortify + Passkeys authentication lifecycle, web routing, and local Lerd runtime configuration:
- HTTP middleware registration (`bootstrap/app.php`: `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets`)
- Invokable starter controllers (`app/Http/Controllers/HomeController.php`, `DashboardController.php`)
- Inertia middleware and shared props (`app/Http/Middleware/HandleInertiaRequests.php`, `config/inertia.php`)
- Model strictness & service providers (`app/Providers/AppServiceProvider.php`, `FortifyServiceProvider.php`)
- Authentication config, actions, and `User` model (`config/fortify.php`, `app/Actions/Fortify/*`, `app/Models/User.php`)
- Web routes (`routes/web.php`)
- Runtime environment (`.lerd.yaml`, `composer.json`)

## Implemented current-source capability

### Current working-tree reconciliation — 2026-12-07

- Replaced route closures in `routes/web.php` with thin invokable controllers (`HomeController`, `DashboardController`).
- Enabled `Model::shouldBeStrict(! $this->app->isProduction())` in `AppServiceProvider::boot()` to catch lazy loading, missing attributes, and unfillable attributes early.
- Registered `HandleInertiaRequests` and `AddLinkHeadersForPreloadedAssets` in `bootstrap/app.php` `web` middleware group.
- Published `config/inertia.php` (`pages.paths` set to `resources/js/pages`).
- Updated `HandleInertiaRequests::share()` to expose `name`, `auth.user` (`id`, `name`, `email`, `email_verified_at`, `two_factor_enabled`), and `flash` (`status`, `success`, `error`).
- Updated `User` model to implement `Laravel\Fortify\Contracts\PasskeyUser` and use `PasskeyAuthenticatable` and `TwoFactorAuthenticatable`, with `two_factor_secret` and `two_factor_recovery_codes` added to `#[Hidden]`.
- Configured `config/fortify.php` `'home' => '/dashboard'` and wired `FortifyServiceProvider::configureViews()` for Inertia auth pages.
- Added feature tests in `tests/Feature/ExampleTest.php` and `tests/Feature/AuthTest.php`.
- Formatted codebase with Laravel Pint (`vendor/bin/pint --test` passes) and updated `composer.json` `setup` script to use `bun`.

### Operational capabilities

- **Thin Controller + Strict Model Blueprint**: Routes delegate to controllers (`HomeController`, `DashboardController`), with `FormRequest` / `Policy` / `Action` / `Service` boundaries documented in `docs/context/architecture.md`.
- **Inertia SPA Bridge**: All `web` routes receive Inertia middleware versioning, preloaded asset `Link` headers, and typed shared props.
- **Fortify Authentication**: Registration, login, logout, password reset, password confirmation, rate limiting (`login`, `two-factor`, `passkeys`), 2FA, and Passkeys backend routes are wired.

## Intentionally unimplemented or unapproved behavior

- Email verification (`Features::emailVerification()`) is disabled in `config/fortify.php` and `User` does not implement `MustVerifyEmail`.
- User profile/security settings UI pages (managing 2FA QR codes, recovery codes, passkey registration, and password updates) are not yet built; only Fortify challenge/auth entry views exist.
- Domain-specific `agent-management` models, policies, requests, and endpoints are intentionally not started yet.

## Approved invariants and boundaries

- `HandleInertiaRequests::share()` must never expose `password`, `two_factor_secret`, `two_factor_recovery_codes`, or `remember_token`.
- Protected routes such as `/dashboard` must enforce `auth` middleware on the server; client-side navigation never substitutes for server authorization.
- Routes must point to Controllers (no inline business logic closures in `routes/web.php`).
- `Model::shouldBeStrict(! $this->app->isProduction())` remains enabled to prevent silent N+1 queries and mass-assignment bugs.
- All PHP/Artisan/Composer/Pint/PHPUnit commands execute inside the Lerd PHP 8.5 FPM container.

## Evidence level and environment

- Runtime and environment: Linux host, Lerd (`agent-management-app.test`, PHP 8.5 FPM, Node 22, Bun 1.4.4, MySQL, Redis, Mailpit).
- Formatter (`vendor/bin/pint --test` via Lerd): passed.
- Feature & Unit tests (`php artisan test` via Lerd): `7 passed, 0 skipped, 0 failed` (53 assertions, SQLite `:memory:`).

## Deployment and manual-QA status

- Local-only Lerd environment (`https://agent-management-app.test`).
- Staging/production deployment: not applicable yet.
- Manual browser QA: interactive browser passkey/2FA QA not yet performed.

## Unresolved owner decisions

- Whether email verification (`MustVerifyEmail`) should be enabled before production release.
- Whether user profile/security settings pages (2FA setup UI, Passkey management UI) are needed in the initial milestone before Agent Management domain features.

## Immediate next action

- Define the initial Agent Management domain specification (entities, roles/permissions, and routes) before creating domain migrations, FormRequests, Policies, or Controllers.

## Phase 2B current status

Owner-managed enrollment/revocation and stateless bearer heartbeat API implemented and tested. Session+CSRF+password confirmation for owner routes; owner-scoped revocation; hashed/expiring/revocable device credentials; HTTPS/body cap/no-store and 5/min owner, 30/min IP heartbeat throttles. 16 tests/123 assertions pass plus typecheck/build/Pint. Migration remains UNAPPLIED; live successful route profiling/operational verification awaits explicit migration approval. This is manual owner provisioning, not pairing-code exchange. Expiring single-use device pairing, connector/task APIs and Hermes execution are not implemented. See PROGRESS.md for contracts/limitations.

## Phase 2C latest checkpoint

Owner-approved pairing/exchange implemented: 128-bit random code, SHA256 storage, 5-minute expiry, transactional single-use consume+device issuance, frozen owner/name, stateless strict exchange validation, HTTPS/body cap/no-store and 5/min IP throttle. Pairing issuance uses owner session+CSRF+password confirmation. New pairing migration FILE ONLY; no MySQL migration run. Full tests 19/146 assertions plus Pint/typecheck/build pass. SQLite tests do not prove concurrent MySQL exchange or deployed TLS/CSRF behavior. Lost exchange response requires a new pairing code, never token replay. Next: task/event/completion/checkpoint API. Hermes gate remains separate. Details in latest PROGRESS.md.

## Phase 2D current checkpoint

Task claim/event/checkpoint/completion HTTP API implemented with bearer auth, owner/device/attempt fencing, lease checks, bounded validation, IP throttling and idempotent delivery. Claim returns objective/status/lease; exact retries never renew/reexecute; empty polls return null and are not stored receipts. Checkpoint revisions sequential; completion supports succeeded/failed and persists result. New migration FILE ONLY adds delivery columns; all live migrations remain prohibited. 22 tests/201 assertions pass plus typecheck/build/Pint. Live MySQL concurrency/profile verification pending schema approval. No connector or owner task UI; next reconciliation/read contract and connector tests. Hermes execution remains separate. See latest PROGRESS entry.

## Phase 2E current checkpoint

Read-only GET /api/v1/device/tasks/claims/{key UUID} implemented: bearer auth, owner+assigned-device scope, bounded snapshot of task/attempt/lease/latest checkpoint/completion/latest event, no mutation/renewal/requeue. Unknown and foreign keys both return claim:null. Active expired lease explicitly requires reconciliation, never automatic execution retry. Shared task IP throttle 30/min, HTTPS/no-store/payload/query validation. 25 tests/287 assertions and Pint/typecheck/build pass. No migration run/new migration; live MySQL concurrency/profile still pending. Next connector durable outbox/reconciliation foundation using deterministic transport tests; Hermes remains separate.

## Latest Phase 2 capability/readiness status

Capability synchronization implemented: bearer-scoped bounded POST /api/v1/device/capabilities, server receipt timestamp, latest JSON report, protocol/feature allowlist and execution_enabled=false. Connector uploads after heartbeat; no execution enabled. Migration FILE ONLY, not applied. 28 Laravel tests/330 assertions + 10 Python tests and Pint/typecheck/build pass. Phase 2 still not operationally complete: isolated MySQL concurrent/live HTTPS integration requires explicit migration approval; Windows secure backend/device validation and safe execution/lifecycle contract remain pending. No Hermes connection or Phase 3 advancement. See PROGRESS readiness audit for actual gaps.

## Current verified Phase 2 state (supersedes unapplied-migration notes)

User authorized LOCAL migrations. Snapshot pre-phase2-local-20261207-20261207-092549 created; pending capability migration applied, all 9 migrations Ran. No reset/production changes. Real MySQL service roundtrip passed with synthetic data rolled back. Owner task submission API + connector terminal-release and fail-closed ExecutionPolicy implemented/tested. 29 Laravel tests/338 assertions, 12 Python tests, Pint/typecheck/build pass. Phase 2 still has Windows secure-backend/device, concurrent MySQL and real HTTPS connector-hub acceptance gaps; do not claim fully accepted/advance real Hermes execution yet. Next complete those specific gaps. Details in PROGRESS.md.

## Latest Phase 2 acceptance state

Windows Credential Manager backend implemented (no plaintext fallback); native Windows vault test added but skipped on Linux. Real local MySQL concurrent claims and pairing exchange passed; real HTTPS Python connector→Laravel/MySQL onboarding/heartbeat/capability/task delivery/reconciliation/release passed with synthetic fixtures cleaned. Lerd optimize_route: no slow findings (10 samples). 29 Laravel tests/338 assertions pass; Python 13 passed/1 Windows skipped; Pint/typecheck/build pass. Linux integration gaps closed. Phase 3 remains blocked by actual Windows vault/runtime/state ACL verification; user requires verification before advancing. No Phase 3/provider execution. See latest PROGRESS for exact probes and limitations.
