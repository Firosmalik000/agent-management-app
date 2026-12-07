# Code Standards

## PHP & Laravel

- Format all PHP files with Laravel Pint (`vendor/bin/pint --test` must pass cleanly).
- Use Form Requests for non-trivial endpoint validation and Policies/Gates for authorization.
- Keep nesting shallow ($\le 2$ levels) using early returns.
- Never expose raw model attributes (e.g. `password`, `two_factor_secret`, `two_factor_recovery_codes`) in Inertia shared props or JSON responses.
- Wrap multi-write invariants in `DB::transaction(...)`.
- Avoid N+1 queries by eager loading (`with(...)`) known relations.

## TypeScript & React

- Keep `tsconfig.json` `strict: true`; do not introduce `any` or `@ts-ignore` to bypass type errors.
- Define typed page props and reuse `SharedProps` from `@/types`.
- Derive computed UI values synchronously during render; avoid `useEffect` chains that mirror props/state into duplicate `useState`.
- Reuse shared UI primitives (`@/components/form-field`, `@/components/primary-button`) and layouts (`@/layouts/app-layout`, `@/layouts/auth-layout`) before creating new ones.
- Never use `dangerouslySetInnerHTML` with untrusted content or unvalidated external URLs.

## Testing

- Feature tests cover Inertia responses via `assertInertia(...)`, authentication boundaries, validation failures, and persistence side effects.
- Tests run against SQLite `:memory:` as configured in `phpunit.xml`.
