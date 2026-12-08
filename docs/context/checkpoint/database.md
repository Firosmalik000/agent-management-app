# Database Checkpoint

## Phase4R / resource foundation — 2026-12-08

Owner-approved local resource registry migration applied after snapshot `pre-phase5a-resources-20261208-20261208-050303`;15 migrations Ran. Provider/account/model metadata, default preference and nullable conversation model FK; no raw credential columns/reset/production change. Owner locks, scoped joins, unique identities, server-only adapter identity; unsupported rows never imply execution.60 Laravel/703 assertions pass.


## Phase4D–4H continuation — 2026-12-08

Execution activity, projects, private file metadata and execution setting migrations present; all14 local migrations observed Ran. Project/file/settings applied after owner-authorized snapshots. Nullable additions/defaults preserve older records; no reset/backfill/production mutation. Laravel50 tests/569 assertions pass. Snapshot names and rollout evidence in Personal AI OS checkpoint.


## Phase 4A local migration — 2026-12-08

Owner approved snapshot + local-only migration. Snapshot `pre-phase4a-local-20261208-20261208-033739`; `2026_12_08_120000_create_ai_conversations` applied. Adds owner-indexed conversations, sequenced messages with unique task/role mapping, nullable conversation/session task columns; widens result to MEDIUMTEXT. No old-task backfill/reset. Down removes new tables/columns but preserves widened result type; do not down after real conversation use without backup/review. SQLite tests and rolled-back MySQL long-Unicode transactional probe pass. See Personal AI OS checkpoint for full evidence.


## Local user seeder — 2026-12-08

UserSeeder now creates an explicitly configured local login user; DatabaseSeeder delegates to it instead of creating test@example.com with the factory password. Config: `SEED_USER_NAME` (default Local Owner), required `SEED_USER_EMAIL`, required `SEED_USER_PASSWORD` (12–128 characters). Set these only in the local untracked environment; never commit a real password. Run `lerd artisan db:seed --class=UserSeeder` from the project once configured (clear cached config with `lerd artisan config:clear` if needed). Remove the seed password from local configuration after use. Seeder permits local/testing only, never verifies email or grants privileges, and preserves an existing matching user's name/password/security fields. It is NOT a password reset command.

Verified: 34 Laravel tests / 406 assertions, including seeded-user login, rerun preservation, missing-password rejection and production guard; Pint/typecheck/build/diff checks pass. Existing build chunk warning remains. No live user seeded or secret selected, no migrations/provider calls/cost. Next web QA requires owner-provided local login/session; do not bypass authentication. Phase 3 remains incomplete.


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

## Phase 2A current update

Internal persistence/claim foundation implemented; four new table definitions in migration FILE ONLY (not applied to MySQL). Foundation service provides hashed expiring device credentials, owner-scoped revocation/heartbeat, idempotent submissions, fenced transactional claims and deduplicated bounded events. 11 tests/67 assertions pass; typecheck/build/Pint pass. SQLite in-memory tests only; concurrent MySQL behavior unverified. No public device API or connector yet. Phase 2 is in progress; next slice is authenticated enrollment/device HTTP contract and tests, followed by completion/checkpoint and connector. Hermes execution/cancellation remains a separate gate. See latest PROGRESS entry; do not execute migrations.

## Phase 2C latest checkpoint

Owner-approved pairing/exchange implemented: 128-bit random code, SHA256 storage, 5-minute expiry, transactional single-use consume+device issuance, frozen owner/name, stateless strict exchange validation, HTTPS/body cap/no-store and 5/min IP throttle. Pairing issuance uses owner session+CSRF+password confirmation. New pairing migration FILE ONLY; no MySQL migration run. Full tests 19/146 assertions plus Pint/typecheck/build pass. SQLite tests do not prove concurrent MySQL exchange or deployed TLS/CSRF behavior. Lost exchange response requires a new pairing code, never token replay. Next: task/event/completion/checkpoint API. Hermes gate remains separate. Details in latest PROGRESS.md.

## Phase 2D current checkpoint

Task claim/event/checkpoint/completion HTTP API implemented with bearer auth, owner/device/attempt fencing, lease checks, bounded validation, IP throttling and idempotent delivery. Claim returns objective/status/lease; exact retries never renew/reexecute; empty polls return null and are not stored receipts. Checkpoint revisions sequential; completion supports succeeded/failed and persists result. New migration FILE ONLY adds delivery columns; all live migrations remain prohibited. 22 tests/201 assertions pass plus typecheck/build/Pint. Live MySQL concurrency/profile verification pending schema approval. No connector or owner task UI; next reconciliation/read contract and connector tests. Hermes execution remains separate. See latest PROGRESS entry.

## Latest Phase 2 capability/readiness status

Capability synchronization implemented: bearer-scoped bounded POST /api/v1/device/capabilities, server receipt timestamp, latest JSON report, protocol/feature allowlist and execution_enabled=false. Connector uploads after heartbeat; no execution enabled. Migration FILE ONLY, not applied. 28 Laravel tests/330 assertions + 10 Python tests and Pint/typecheck/build pass. Phase 2 still not operationally complete: isolated MySQL concurrent/live HTTPS integration requires explicit migration approval; Windows secure backend/device validation and safe execution/lifecycle contract remain pending. No Hermes connection or Phase 3 advancement. See PROGRESS readiness audit for actual gaps.

## Current verified Phase 2 state (supersedes unapplied-migration notes)

User authorized LOCAL migrations. Snapshot pre-phase2-local-20261207-20261207-092549 created; pending capability migration applied, all 9 migrations Ran. No reset/production changes. Real MySQL service roundtrip passed with synthetic data rolled back. Owner task submission API + connector terminal-release and fail-closed ExecutionPolicy implemented/tested. 29 Laravel tests/338 assertions, 12 Python tests, Pint/typecheck/build pass. Phase 2 still has Windows secure-backend/device, concurrent MySQL and real HTTPS connector-hub acceptance gaps; do not claim fully accepted/advance real Hermes execution yet. Next complete those specific gaps. Details in PROGRESS.md.

## Latest Phase 2 acceptance state

Windows Credential Manager backend implemented (no plaintext fallback); native Windows vault test added but skipped on Linux. Real local MySQL concurrent claims and pairing exchange passed; real HTTPS Python connector→Laravel/MySQL onboarding/heartbeat/capability/task delivery/reconciliation/release passed with synthetic fixtures cleaned. Lerd optimize_route: no slow findings (10 samples). 29 Laravel tests/338 assertions pass; Python 13 passed/1 Windows skipped; Pint/typecheck/build pass. Linux integration gaps closed. Phase 3 remains blocked by actual Windows vault/runtime/state ACL verification; user requires verification before advancing. No Phase 3/provider execution. See latest PROGRESS for exact probes and limitations.
