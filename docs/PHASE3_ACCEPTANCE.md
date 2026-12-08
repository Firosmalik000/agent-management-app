# Phase 3 Linux — bounded PoC evidence, 2026-12-08

## Verdict

Real Linux web-origin PoC demonstrated. Production/unattended acceptance is NOT claimed. Windows explicitly deferred. Do not advance Phase 4 automatically: remaining hardening/review decisions below must be acknowledged.

## Actual evidence

- Authenticated existing Chrome owner session submitted task `9aaa5302-3bea-4786-85f2-d1490c93c49c` using normal web form/CSRF.
- Explicit temporary connector device provisioned using owner-approved HTTP login/password-confirm flow; token stored private 0600, never printed. HTTPS/TLS verification retained.
- Explicit target claim avoids touching unrelated pending tasks. Default monitoring still never claims or invokes providers.
- Isolated Hermes provider `openai-codex`, model `gpt-6-sol`, toolsets `[]`, max_turns 1. Original admission `1a961a2f8a034ba8907bb48c9d8f141f`, session `local-9b21c2b377bc08f27d9fc6d7ab77ba2a567a8416e6e9ee2d3dc06bed53445434`, connector attempt `86b40ccc-c669-42dd-96f5-6acdace1e5de`.
- Result `PHASE3_WEB_LINUX_OK 🙂` persisted through real connector completion API, displayed as succeeded in authenticated browser, desktop and 390x844 mobile inspected.
- Actual runtime usage: input 590, output 12, total 602; cache read/write 0. Subscription quota and charged cost explicitly null/unavailable. Subscription authentication was reused, no paid API fallback/billing setup.
- Original-session recovery CLI succeeded after completion; exact completion resent with original UUID, no prompt submit or second model execution.
- Separate cancellation probe: gateway interrupt acknowledged and receipt terminal/interrupted. Local attempt `b318e81b-439f-446c-9bf1-d665cdf27e2e`. Stale-generation reconciliation covered deterministically; do not claim a real stale-generation race was reproduced this run.
- Temporary device revoked through owner API; old token rejected HTTP401. Private token file removed. Noncredential journals retained locally under `/tmp/personal-ai-os-web-poc-pzq66uy5` and `/tmp/personal-ai-os-cancel-4fdh66h2`; temporary paths are NOT durable backups.

## Specification §35 mapping

| Criteria | Evidence |
|---|---|
| 1–6 web submission/persistence/claim/execution/response/display | Real browser→Laravel→HTTPS connector→Hermes→completion→browser run above |
| 7 observable events | Started event persisted; bounded latest-20 owner UI added; final UI addition tested but not re-inspected in browser |
| 8–9 invalid device/unauthorized operation rejection | Real revoked token401; owner/device isolation, default-deny and targeting tests |
| 10 duplicate prevention | Invocation fence and original completion UUID; real recovery replay, no prompt retry |
| 11 honest failure | UnknownExecution/checkpoint and failed terminal mapping tests; prior real timeout preserved unknown |
| 12 interruption checkpoint | Existing unknown checkpoint tests/prior real timeout evidence; real interrupt receipt independently verified |
| 13–14 real usage/unavailable metrics | Actual token checkpoint delivered and visible; quota/cost unavailable |
| 15 no additional charges | Existing authorized subscription only, no paid fallback/new billing; exact charged amount unavailable, not fabricated |

## Final checks

37 Laravel tests / 421 assertions; Python 31 pass / 1 Windows-native skip; Pint, typecheck, build and diff check pass. Build retains >500kB warning. No MySQL migration, install, OAuth repeat, production change, commit or push.

Diagnostics: latest corrected result request `0066216dd263e04212` issues=[]; optimize_route median105.5ms/24 samples/routes=[] (sample only). Earlier POST lenses flag four database-cache SELECTs from Laravel throttle internals (different counter/timer operations), not a domain relation N+1; no throttle weakened. CSR default now disables absent SSR server; next-themes SSR bootstrap inert in CSR, removing observed React script warning. Historical browser events retained; fresh reload produced no new console error. This is not a full security audit.

## Known limitations / remaining review

- A lost session-create response has no confirmed session identity: fail closed/manual review. Lost submit receipt is recovered only when original input_id remains in pending snapshot; if it already settled before the receipt was saved, manual review remains necessary. Never resubmit unknown work.
- Gateway helper binds the installed Hermes source/runtime contract; validate again after Hermes upgrades. It may autostart the scoped local gateway, never a public terminal.
- Cancellation acknowledgement and final settlement are separate; CLI cancel reports both honestly. No owner web cancellation UX yet.
- Runtime token data is persisted in existing checkpoint text, not a new analytics schema; it is not quota accounting.
- Single explicit execution process per state directory via flock. Outbox/journal general multi-process scheduling is not supported. Result CAS specifically is concurrency-tested.
- Output budget remains 2KiB JSON; pathological escaped control strings can still exceed it and fail closed with locally saved result.
- Journal capacity1000, operator review when full; private state must not sync. No scheduled execution daemon, no generic remote shell.
- Final latest-events display addition has automated/build checks only. No automatic Phase4 work authorized by this report.
