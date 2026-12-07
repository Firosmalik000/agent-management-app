# AI Workflow Rules

## Context order

```text
Current user request
  -> relevant module checkpoint in docs/context/checkpoint/
  -> approved feature specification in docs/specs/ when present
  -> docs/context/README.md and stable architecture/standards
  -> current source as implementation evidence
```

Existing source does not override an approved requirement. Dated reports or old plans are not authority.

## Before implementation

1. Read `AGENTS.md`.
2. Read `docs/context/README.md` and identify the affected module.
3. Read only the relevant module checkpoint(s).
4. Read an approved feature specification if one exists.
5. Inspect the current implementation and affected callers/routes/props.
6. Surface unresolved product or schema decisions instead of guessing.
7. Make the smallest complete change within the approved scope.

## Scope discipline

- Do not start future or adjacent features just because scaffolding exists.
- Do not add speculative fallbacks, compatibility adapters, or unnecessary abstraction layers.
- Never execute database migrations, schema resets, or production data mutations without explicit user instruction.
- Delete obsolete files when a clean cutover makes them redundant.

## Verification

For behavior changes:
1. Run focused feature/unit tests (`php artisan test` via Lerd).
2. Run `bun run typecheck` and `bun run build`.
3. Run `vendor/bin/pint --test` via Lerd.
4. Distinguish automated test evidence from live browser QA.
5. Report only directly observed results.

## Documentation updates

- Update `docs/context/README.md` when project-level status or module registry changes.
- Update the owning checkpoint in `docs/context/checkpoint/` whenever capabilities, invariants, verification evidence, or next actions change.
- Validate checkpoints using `project-governance` `validate_checkpoint.py`.
