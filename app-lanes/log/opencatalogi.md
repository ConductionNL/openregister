# opencatalogi log
2026-12-05T07:19:16Z run 1 start (opencatalogi development @49364f0, 15 changes / 45 open tasks)
PHASE 1 BUILD
2026-12-05T07:30:29Z publications-reference-the-shared-organisation 6.1 6.3 built, opencatalogi#3523 merged (4.1 fleet run and 6.4 left for TESTING)
2026-12-05T07:36:51Z ci-seed upload scanner (officer-flow-accessibility 1.3 prerequisite): opencatalogi#3524 merged
2026-12-05T07:36:51Z BUILD blocked/skipped: dcat-sparql-endpoint (on hold, no OR query endpoint), hermiq-ai-tooling T4 (agent principal not in OR recorder), maintainability-back-to-4.82 (floor_check.py lives in ConductionNL/.github, outside this session), publications-for-signed-in-readers 4.x (portaliq), publish-from-stackiq 5.4/6.x (stackiq/OR), woo-metadata-suggestions 6.4/6.5 (D10 gated, no keep), woo-request-intake 6.x (unmigrated counts on org instances), woo-request-screens 4.1 (after intake 6), woo-decision 3.3 (portaliq issue post), attachments-are-files 4.3 (after fleet migration), council 4.2 (api.notubiz.nl refused), delegate-broadcast (needs Docker 2-instance rig), publications 13 (tilburg-woo-ui external)
PHASE 2 BOARD COMPARISON
2026-12-05T07:36:51Z board comparison: no screen touched this run (schema annotation, docs, CI seed); nothing to compare
PHASE 3 TESTING
2026-12-05T08:44:08Z run 2 start (takes over from run 1, silent since 07:42); continuing PHASE 3 TESTING
2026-12-05T09:00:36Z run 2 stack up: NC 34.0.6 + PostgreSQL 16.14 (embedded, :55432), OpenRegister main, opencatalogi development ef50fb1, ci-seed.sh green; npm lint/format/check:l10n/l10n-js/manifest/schema-l10n green on ef50fb1
2026-12-05T09:16:36Z TESTING publications-reference-the-shared-organisation 6.4 ticked: check:strict static green, PHPUnit 7830 OK (in NC tree), npm checks green, shared-organisation.spec.ts 3 passed live after spec fix; opencatalogi#3527 merged. Live officer-keyboard/screen-reader/accessibility: 28 passed, 2 axe reds (target-size on /woo, /themes) under investigation
2026-12-05T09:45:39Z TESTING in progress: nc-vue bump branch app-lane/opencatalogi/nc-vue-dev-bump (2.270.0 -> 2.312.0-dev.13 fixes the two axe target-size reds; officer specs 30/30 + shared-org 3/3 green on it; vitest unchanged 1453 pass / 7 known reds); full e2e regression run on it in progress; federation suite (delegate-broadcast task 8) running via dockerd in the sandbox; notes branch app-lane/opencatalogi/testing-notes
2026-12-05T11:34:51Z run 3 start (account-NEW takeover; run 2 silent since 09:45); continuing PHASE 3 TESTING from branches nc-vue-dev-bump, testing-notes, testing-run2
2026-12-05T11:52:43Z run 3 stack up (NC 34.0.6 + PG 16.15 :55432, OR main ef716618, ci-seed green); TESTING officer-flow-accessibility axe reds fixed: opencatalogi#3528 merged (nc-vue 2.312.0-dev.13; officer a11y/keyboard/screen-reader + shared-org 33/33 live, screen-reader on re-run). woo-decision-shows-what-was-withheld 3.3: linked from portaliq#1221, ticked on app-lane/opencatalogi/testing-notes
- 2026-12-05T12:22:13Z START opencatalogi-delegate-broadcast-to-or-webhooks branch app-lane/opencatalogi/testing-notes (rig fixes) + openregister app-lane/opencatalogi/delegate-broadcast-openregister (a refused connection is retried)
2026-12-05T12:35:20Z TESTING opencatalogi-delegate-broadcast-to-or-webhooks task 8 green on the docker rig (74 assertions, 3m28s): openregister#11934 merged (ConnectException retried; retried row not re-sent) + opencatalogi#3529 merged (rig fixes, ticks: delegate-broadcast 8, woo-decision 3.3). Both changes now fully ticked.
2026-12-05T12:46:56Z TESTING done for this run: check:strict static green (lint, phpcs 0 errors, phpmd, psalm, phpstan), PHPUnit 7830 OK, npm lint 0 errors, check:l10n clean. publications-for-signed-in-readers 4.1/4.2 built in portaliq#3614 (merged), 5.3 parity built.
PHASE 4 ARCHIVE
2026-12-05T12:46:56Z ARCHIVE opencatalogi#3530 merged: opencatalogi-delegate-broadcast-to-or-webhooks, woo-decision-shows-what-was-withheld, publications-for-signed-in-readers. 12 changes stay open, each with a block outside reach (list in next line).
2026-12-05T12:47:37Z open with outside blocks: attachments-are-files, council, dcat-sparql, hermiq-ai-tooling, maintainability, officer-flow-accessibility, publications, publications-reference-the-shared-organisation, publish-from-stackiq, woo-metadata-suggestions, woo-request-intake, woo-request-screens (see COORDINATOR-QUEUE NOTE)
DONE
- 2026-12-05T13:33:42Z OVERFLOW run start
- 2026-12-05T13:33:42Z START OVERFLOW openregister/reviewer-owns-their-decisions (Ruben 09:39Z: stamp entity organisation at 3 insert paths + backfill; opencatalogi wooAssessment authorization block for 3.2) branch app-lane/opencatalogi/reviewer-owns-their-decisions
- 2026-12-05T13:44:28Z OVERFLOW run start (run 6); reviewer-owns-their-decisions lease is live (held by the 13:33 run), skipped
- 2026-12-05T13:44:28Z START OVERFLOW openregister/or-mcp-registration-event (alias-scan removal: migrate the remaining IMcpToolProvider:: registrations, then drop the scan) branch app-lane/opencatalogi/or-mcp-registration-event
