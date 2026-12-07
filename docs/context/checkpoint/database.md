# Database Checkpoint

## Ownership

Owns database connections, schema migrations, model persistence invariants, seeders, factories, and testing database configuration:
- Migrations (`database/migrations/*`)
- Factories and seeders (`database/factories/*`, `database/seeders/*`)
- Database configuration (`config/database.php`, `.env`, `.env.example`, `phpunit.xml`)
- Lerd MySQL databases (`agent_management_app`, `agent_management_app_testing`)

## Implemented current-source capability

### Current working-tree reconciliation — 2026-12-07

- Verified local MySQL database `agent_management_app` and `agent_management_app_testing` in Lerd (`lerd-mysql`).
- Executed the 2 pending Fortify/Passkeys migrations (`2026_12_07_045438_add_two_factor_columns_to_users_table` and `2026_12_07_045439_create_passkeys_table`) on local `agent_management_app`.
- Confirmed `php artisan migrate:status` shows all 5 migrations in `Ran` state (Batches 1 and 2).

### Operational capabilities

- **Applied Schema (5 migrations)**:
  1. `0001_01_01_000000_create_users_table` (Batch 1 — `users`, `password_reset_tokens`, `sessions`)
  2. `0001_01_01_000001_create_cache_table` (Batch 1 — `cache`, `cache_locks`)
  3. `0001_01_01_000002_create_jobs_table` (Batch 1 — `jobs`, `job_batches`, `failed_jobs`)
  4. `2026_12_07_045438_add_two_factor_columns_to_users_table` (Batch 2 — 2FA columns on `users`)
  5. `2026_12_07_045439_create_passkeys_table` (Batch 2 — `passkeys` with foreign key to `users`)
- **Isolated Test Database**: `phpunit.xml` configures `sqlite` `:memory:` so `RefreshDatabase` tests run cleanly without mutating `agent_management_app`.

## Intentionally unimplemented or unapproved behavior

- No domain-specific Agent Management tables exist yet.
- No production seeding or sample business fixtures are seeded into `agent_management_app`.

## Approved invariants and boundaries

- Migrations are never executed automatically on shared/staging/production environments without explicit owner instruction.
- Multi-table state mutations must use `DB::transaction(...)`.
- Foreign key constraints (`cascadeOnDelete()` or explicit restrict rules) and unique constraints must be declared at the database layer.
- `.env` holds local Lerd credentials (`DB_HOST=lerd-mysql`, `DB_DATABASE=agent_management_app`); `.env.example` retains portable defaults (`sqlite`) unless team onboarding changes.

## Evidence level and environment

- Runtime and environment: Lerd MySQL (`lerd-mysql:3306`) for local runtime; SQLite `:memory:` for PHPUnit.
- Migration check (`php artisan migrate:status` via Lerd): 5/5 migrations `Ran`.
- Test suite (`php artisan test` via Lerd): `7 passed, 0 skipped, 0 failed` using `RefreshDatabase`.

## Deployment and manual-QA status

- Local development MySQL (`agent_management_app`) is migrated and up to date.
- Staging/production database: none provisioned.

## Unresolved owner decisions

- Whether `.env.example` should be updated to reflect Lerd MySQL defaults or stay SQLite-default for non-Lerd contributors.

## Immediate next action

- Design and approve the initial Agent Management domain ERD and migration files before writing new schema changes.
