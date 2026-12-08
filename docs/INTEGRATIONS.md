# Integration Capability Matrix

## Phase5A registry boundary — 2026-12-08

Owner-authorized metadata foundation only. `Resources::catalog` records provider-specific authentication/contract candidates; server-controlled identity permits only the pre-existing isolated Hermes/openai-codex/gpt-6-sol text path. New provider/model rows never imply discovery, authentication or execution. Account profiles contain labels/method metadata, not credentials or account switching. Last429 is historical/unresolved; current auth/provider access is not live-verified. Antigravity installation, Codex OAuth, switchers, master skills and MCP configuration remain untouched. Gemini/local/custom have no executable connector adapter. No provider was invoked in this slice; Phase4I remains pending.


## Current Linux PoC checkpoint — 2026-12-08

Real authenticated browser→Laravel→explicit target HTTPS connector→isolated Hermes→persisted result→browser succeeded. Actual tokens 590 input/12 output/602 total; quota and charged cost unavailable. Original completion recovery replay passed without resubmission. Separate real cancellation reached acknowledged interrupt + terminal/interrupted; stale-generation retry is deterministic-test evidence. Temporary device revoked/token401 and private token file removed. Monitoring remains execution-disabled by default.

Final checks: 37 Laravel tests/421 assertions; Python31 pass/1 Windows skip; Pint/typecheck/build/diff pass. See [Phase 3 acceptance evidence](PHASE3_ACCEPTANCE.md) for §35 mapping, diagnostics and explicit limitations. Final events-panel addition has automated checks, not final browser QA. Lost create/settled-submit receipt recovery can still require manual review; never retry unknown prompts. Windows deferred. Do not automatically enter Phase4. No commit/push performed.

## Historical baseline (superseded where conflicting)

## Current verified continuation — 2026-12-08: durable local result recovery

Phase 3 Linux remains IN PROGRESS. Latest completed slice: connector SQLite execution journal fences each attempt before adapter invocation, persists confirmed bounded result before delivery, and recovers that saved result with its original completion UUID. Exact queued payloads deduplicate locally; re-delivery after lost acknowledgment relies on existing hub completion idempotency. Unknown/uncommitted execution remains fenced and is never replayed. No Hermes session-resume RPC or automatic unknown-session recovery is claimed. Journal capped at 1000 entries; operator review required when full, no automatic deletion. Monitoring remains execution-disabled.

Current gates: Laravel 34 tests/406 assertions; Python 23 passed/1 Windows-native skip; Pint/typecheck/build/diff checks pass. Existing >500kB bundle warning remains. Tests cover result-commit→restart→requeue, stable identity, offline completion, duplicate invocation fence, result conflicts and pending started-event delivery. No new provider inference, paid fallback, MySQL migration, installation, production operation or expense. Existing local user was verified present with matching configured password in preceding read-only check; do not repeat seeding or expose secrets. User reports login ready; agent browser verification remains unperformed.

Next prioritized work: persist actual Hermes admission/session identity before unknown interruption and validate read-only recovery of the ORIGINAL session, never prompt resubmission; retain acknowledged cancellation/usage and authenticated browser acceptance as open gates. Windows remains separately deferred. Do not advance Phase 4 or label §35 fully accepted. API-level saved-result recovery is implemented, not an unattended recovery command/daemon.


## Current continuation — 2026-12-08

Phase 3 Linux remains IN PROGRESS, not full PoC acceptance. Latest verified slice: authenticated web submission (`GET /tasks/create`, `POST /tasks`) queues through the existing owner-scoped idempotent Foundation service and redirects to the existing owner-only result view. Sidebar exposes New task. Session/CSRF, HTTPS, no-store, bounded payload and 5/min throttle remain enforced; no connector or model starts from the form. Original recovered Hermes task is not replayed.

Verification: 31 Laravel tests / 394 assertions; Python 17 passed / 1 Windows-native skipped; typecheck, build and Pint pass. Existing >500kB build warning remains. Live unauthenticated HTTPS GET redirects 302 to login. Authenticated browser interaction/responsive QA and successful live submission profiling remain unverified (optimize_route returned zero samples). No migration, installation, provider prompt, credential changes, production change or additional expense.

Next: use an owner-authorized browser session to verify submission→pending/result at mobile and desktop widths and capture request lenses/profiling. Then complete bounded streaming capture, durable automatic original-session recovery, usage and acknowledged cancellation before declaring §35 accepted. Windows vault/runtime/ACL remains separately deferred. Do not advance Phase 4 or repeat original execution.


Audit date: 2026-12-07. V = locally verified observation; D = official documentation only; U = untested/unavailable evidence; X = prohibited by project policy. Documentation is not a successful integration test.

| Capability | State | Evidence / boundary / next validation |
|---|---|---|
| Laravel / Fortify / Inertia server | V | Installed lock: 13.45.0 / 1.44.0 / 3.8.0; 7 automated tests pass |
| PHP / MySQL | V | Lerd read-only query: PHP 8.5.13, mysql driver, MySQL 8.4.13; 5 migrations Ran |
| React / Inertia client | V | Installed 19.3.1 / 3.11.0; typecheck/build pass |
| Bun / Vite / TypeScript / Tailwind | V | 1.4.4 / 8.4.1 / 7.0.2 / 4.3.5 |
| Codex CLI | V | `/home/firosmalik/.local/bin/codex`, 0.166.0; help exposes exec, app-server, resume; no inference run |
| Codex account authentication / quota | V/U | Separate Hermes browser OAuth and one real openai-codex/gpt-6-sol prompt verified; quota, multiaccount and Switcher compatibility untested |
| Antigravity CLI | V | `/home/firosmalik/.local/bin/agy`, 1.5.0; help exposes print JSON/stream-json, sandbox, ACP; no inference run |
| Antigravity auth / quota / delegation | U | CLI presence does not verify Google AI Pro entitlement or Hermes compatibility |
| Codex Switcher | V/U | `/usr/bin/codex-switcher` exists; version, supported metadata API, active accounts and concurrent monitoring untested; private data untouched |
| Hermes installation | V | Isolated v0.23.6 source/CLI, dependency preparation, TUI/web product build and launcher publication verified; recovered products stage exit 0 |
| Hermes installation Linux / Windows | V/D | Linux isolated installation attempted, partial runtime verified; Windows remains documentation-only |
| Hermes API/session interface | D | Official API-server docs; authenticated loopback endpoint candidate, installed-version contract tests pending |
| Hermes delegation / auxiliary models | D/U | Delegation documented; actual Codex/agy delegation and auxiliary-model behavior untested |
| Hermes persistent memory | D | Built-in bounded memory documented; application memory and cross-device export remain untested |
| Hermes skills / profiles / toolsets | D/U | Skills and profile concepts documented; native Codex/agy skill inheritance NOT established |
| Hermes credential pools | D | Documented; quota-driven account rotation remains prohibited even if technically offered |
| Hermes providers | D/U | Provider page documents Codex authentication; provider authorization/terms and real zero-cost execution must be independently validated |
| Hermes usage / dashboard / session export | U | Dashboard documented; exact usage fields, export/import and restart behavior not locally verified |
| Codex MCP configuration | V | Names only parsed: node_repl, figcraft, lerd; no command/env/token values recorded |
| Session-exposed MCP tools | V/U | Lerd exercised; app, browser, document/media capabilities exposed but not proof available to external Hermes |
| Antigravity MCP | U | Standard `~/.gemini/antigravity/mcp_config.json` absent; config may live elsewhere; no exhaustive personal-directory scan |
| Cross-device continuation | U | Windows unavailable; no session-format portability claim |
| HostData Developer | U | Exact purchased-plan PHP/extensions, limits, cron, storage and deployment privileges unavailable; no production readiness claim |
| Paid API fallback / cookie extraction | X | Forbidden by specification; no credentials copied or billing activated |

## Native skills inventory

Observed `~/.codex/skills/*/SKILL.md`: backend-engineering, benson-project, code-quality, content-suite, creative-studio, find-skills, frontend-craft, laravel-suite, project-governance, security-engineering. Context also exposes system and plugin skills for OpenAI documentation, artifacts, security-adjacent workflows, and media. These runtime tool surfaces are not automatically inherited by another agent.

This audit selectively read project-governance, laravel-suite, security-engineering, and OpenAI documentation instructions. Source skills were not modified/copied. Benson-specific rules are not applicable to this repository. No benefit in loading design or artifact authoring instructions for a read-only engineering audit.

Antigravity data root exists at `~/.gemini/antigravity`; checked `skills`, `global_skills`, and `~/.gemini/skills` were absent. Native master skill location and compatibility remain unresolved; do not replace them or declare them missing globally.

## Official evidence (retrieved/searched 2026-12-07)

- [Hermes official repository](https://github.com/NousResearch/hermes-agent) and [installation](https://hermesagent.com/docs/getting-started/installation).
- [API server](https://hermes-agent.nousresearch.com/docs/user-guide/features/api-server), [delegation](https://hermes-agent.nousresearch.com/docs/user-guide/features/delegation), [memory](https://hermes-agent.nousresearch.com/docs/user-guide/features/memory).
- [Providers](https://hermes-agent.nousresearch.com/docs/integrations/providers), [credential pools](https://hermes-agent.nousresearch.com/docs/user-guide/features/credential-pools), [skills](https://hermes-agent.nousresearch.com/docs/guides/work-with-skills). Several direct opens failed; official-domain indexed documentation supplied discovery evidence, not live execution proof.
- [OpenAI authentication](https://developers.openai.com/codex/auth), [official app-server integration](https://developers.openai.com/siwc/token-sharing-open-source/codex-app-server). Supported ChatGPT-plan authentication is distinct from arbitrary API entitlement; account eligibility and usage are not verified here.
- [Google CLI reference](https://antigravity.google/docs/cli/reference/); old reference URL redirects. Installed help is stronger evidence for local flags than generic product claims.
- [HostData](https://hostdata.id/), [managed-hosting description](https://hostdata.id/managed-hosting/). Public marketing is not evidence of this purchased Developer plan's limits.

## No-additional-cost gate

First candidate: existing authorized Codex native authentication, then validate whether Hermes' documented provider path is officially permitted for this account/use. Alternative candidate: official OpenAI app-server flow if compatible. No raw token transplantation. Antigravity uses its own supported login; Google subscription does not establish arbitrary Gemini API entitlement. Local models require hardware and license evaluation first. Do not promise free inference or automatically activate any route.

Latest verified local inference: see PROGRESS.md restricted-run evidence. API server, delegation and session-recovery capabilities remain distinct untested integrations.

Lifecycle follow-up: scoped manual gateway stop and completed-session continuation across restart locally verified. Cancellation not verified: stale_generation rejection followed by completed-task reconciliation. CLI timeout/interrupt must not be treated as execution cancellation.

Phase 2 Linux integration acceptance now verified: two-worker MySQL claim/exchange contention and real HTTPS connector-hub roundtrip passed; fixtures cleaned. Windows backend code exists but native test skipped on Linux (Python 13 pass/1 skip); actual Windows runtime/vault/state ACL remains the cross-platform blocker. No Phase 3 advancement.

Owner separated Windows verification gate; Phase 3 Linux experiments authorized. Opt-in adapter implemented, real run timed out (unknown outcome, checkpoint retained), NOT PoC acceptance. Windows remains unverified; continuation at docs/WINDOWS_HANDOVER.md. Next diagnose original admission/recovery, not duplicate execution.
