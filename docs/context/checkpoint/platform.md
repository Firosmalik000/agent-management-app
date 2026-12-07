# Platform Checkpoint

## Ownership

Owns the core Laravel HTTP pipeline, Inertia.js server integration, Fortify + Passkeys authentication lifecycle, web routing, and local Lerd runtime configuration:
- HTTP middleware registration (`bootstrap/app.php`)
- Inertia middleware and shared props (`app/Http/Middleware/HandleInertiaRequests.php`, `config/inertia.php`)
- Authentication provider, config, actions, and `User` model (`app/Providers/FortifyServiceProvider.php`, `config/fortify.php`, `app/Actions/Fortify/*`, `app/Models/User.php`)
- Web routes (`routes/web.php`: `/`, `/dashboard`, plus Fortify/Passkey routes)
- Runtime environment (`.lerd.yaml`, `composer.json`)

## Implemented current-source capability

### Current working-tree reconciliation — 2026-12-07

- Registered `HandleInertiaRequests` in `bootstrap/app.php` `web` middleware group.
- Published `config/inertia.php` (`pages.paths` set to `resources/js/pages`).
- Updated `HandleInertiaRequests::share()` to expose `name`, `auth.user` (`id`, `name`, `email`, `email_verified_at`, `two_factor_enabled`), and `flash` (`status`, `success`, `error`).
- Updated `User` model to implement `Laravel\Fortify\Contracts\PasskeyUser` and use `PasskeyAuthenticatable` and `TwoFactorAuthenticatable`, with `two_factor_secret` and `two_factor_recovery_codes` added to `#[Hidden]`.
- Configured `config/fortify.php` `'home' => '/dashboard'` and wired `FortifyServiceProvider::configureViews()` for Inertia pages (`auth/login`, `auth/register`, `auth/forgot-password`, `auth/reset-password`, `auth/confirm-password`, `auth/two-factor-challenge`).
- Updated `routes/web.php` to serve `welcome` via `Inertia::render('welcome')` and `/dashboard` behind `auth` middleware.
- Added feature tests in `tests/Feature/ExampleTest.php` and `tests/Feature/AuthTest.php`.
- Formatted codebase with Laravel Pint (`vendor/bin/pint --test` passes) and updated `composer.json` `setup` script to use `bun`.

### Operational capabilities

- **Inertia SPA Bridge**: All `web` routes receive Inertia middleware versioning and typed shared props.
- **Fortify Authentication**: Registration, login, logout, password reset, password confirmation, rate limiting (`login`, `two-factor`, `passkeys`), 2FA, and Passkeys backend routes are wired.
- **Live Lerd HTTPS**: `https://agent-management-app.test/` and `https://agent-management-app.test/login` return HTTP 200 with Inertia `<script data-page="app">` payload.

## Intentionally unimplemented or unapproved behavior

- Email verification (`Features::emailVerification()`) is disabled in `config/fortify.php` and `User` does not implement `MustVerifyEmail`.
- User profile/security settings UI pages (managing 2FA QR codes, recovery codes, passkey registration, and password updates) are not yet built; only Fortify challenge/auth entry views exist.
- Domain-specific `agent-management` models, policies, and endpoints are intentionally not started yet.

## Approved invariants and boundaries

- `HandleInertiaRequests::share()` must never expose `password`, `two_factor_secret`, `two_factor_recovery_codes`, or `remember_token`.
- Protected routes such as `/dashboard` must enforce `auth` middleware on the server; client-side navigation never substitutes for server authorization.
- Fortify view bindings must stay aligned with `resources/js/pages/auth/*`.
- All PHP/Artisan/Composer/Pint/PHPUnit commands execute inside the Lerd PHP 8.5 FPM container.

## Evidence level and environment

- Runtime and environment: Linux host, Lerd (`agent-management-app.test`, PHP 8.5 FPM, Node 22, Bun 1.4.4, MySQL, Redis, Mailpit).
- Formatter (`vendor/bin/pint --test` via Lerd): passed.
- Feature & Unit tests (`php artisan test` via Lerd): `7 passed, 0 skipped, 0 failed` (53 assertions, SQLite `:memory:`).
- Live HTTP smoke check: `GET /` -> `200`, `GET /login` -> `200`.

## Deployment and manual-QA status

- Local-only Lerd environment (`https://agent-management-app.test`).
- Staging/production deployment: not applicable yet.
- Manual browser QA: live HTTP status verified via curl; interactive browser passkey/2FA QA not yet performed.

## Unresolved owner decisions

- Whether email verification (`MustVerifyEmail`) should be enabled before production release.
- Whether user profile/security settings pages (2FA setup UI, Passkey management UI) are needed in the initial milestone before Agent Management domain features.

## Immediate next action

- Define the initial Agent Management domain specification (entities, roles/permissions, and routes) before creating domain migrations or controllers.
