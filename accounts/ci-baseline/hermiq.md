# hermiq main-green (lane main-green-hermiq)

## 2026-12-14T19:10:51Z cc-8 (main push run 49313294259, c18b0286)
- PHPUnit legs (all 8 red): a fatal at about 29%: OpenRegister's searchObjectsPaginated() now takes SearchOptions instead of deleted/ids/uses/views. It's also a production bug: ContextRetrievalHandler::searchKeywordOnly passed views: (Unknown named parameter). Fixed in hermiq#2391 (lib call, test stubs + SearchOptions/ObjectSelection stubs, vector test mock, golden test unpacks SearchOptions so the fixture is unchanged). MERGE PLEASE.
- Still failing after #2391 (stub-mode unit suite, all pre-existing): SessionMessagesGoldenTest (case 5), AnalyticsComputeGoldenTest (case 0), ReasoningOllamaChatTest x2 (think flag null). Next worker: start there.
- Other red jobs not touched this run: psalm, phpmd, phpstan, Security (composer), eslint/stylelint (#2386), check:specs (#2387), format (#2390), Hydra, Newman, Playwright.

## 2026-12-14T20:01:09Z cb-3
- PHPUnit stub suite: full run green locally (7762 tests) with #2391 plus the new PR feature/fix-main-green-hermiq-unit-goldens (SearchOptions default object in the golden passed() helpers; MERGE PLEASE, stacked on #2391). The ReasoningOllamaChatTest failures were not real: the vendor patches (patches/llphant-*.patch) must be applied; CI applies them.
- Still open: psalm, phpmd, phpstan, Security (composer), Hydra, Newman, Playwright (see 19:10Z entry).

##  cb-6
- Security (composer): hermiq#2394 bumps smalot/pdfparser to 2.15.0 (clears both high advisories); MERGE PLEASE. Left: openai-php/client low advisory is blocked because theodo-group/llphant 1.10.12 requires ^0.19.2 (needs an llphant bump or an audit ignore decision). Still open: phpmd (~105), Hydra, Newman, Playwright.

## 2026-12-14T21:45:17Z cb-7
- Hydra (run 49313294259) fails 4, 7 (35), 23, 26, 46 (65 from 18 targets), 49, 51 (15), 54 (2), 57, 58, 60. hermiq#2396 (MERGE PLEASE) clears 58 and 60.
- gate-49: SkillRepublishRun::owner()/repo() are getters on a value object under lib/Controller; a gate-side false positive (needs .github hydra, or moving the class out of lib/Controller).
- gate-54: Session.forkedFrom.sessionId/turnId are relation-shaped uuids without $ref; needs the canonical $ref to the session/turn schema (data-shape change, next worker).
- Next worker: gate-46 (fix the 18 TARGETS: unsynced archived requirements, as in opencatalogi#3742), gate-51 (15 titles, l10n in en+nl), then gate-7.
- 2026-12-14T21:59:30Z cb-7: Spec Validation (validate) red on main too: tests/chat-session-start.spec.js 'Chat.vue keeps the reason on the page, next to the agent list' (startWithAgent must clear and set this.startError via sessionStartErrorMessage). Not touched by #2396. Next worker.

## 2026-12-14T22:02:17Z cb-5
- Spec Validation: hermiq#2397 re-points tests/chat-session-start.spec.js at startSession() (startWithAgent was split) and allows the new-project field between the error card and AgentSelector. MERGE PLEASE.
- Hydra gate-51: hermiq#2398 (stacked on #2397's commit) gives the 15 register properties a title/description and adds the en/nl backend l10n entries; check_schema_property_meta.py clean. MERGE PLEASE.
- Still open: gate-46 (18 targets), gate-7, gate-49 (false positive), gate-54 ($ref on Session.forkedFrom ids), phpmd, psalm, phpstan, Newman, Playwright.
- 2026-12-14T23:41:46Z cb-2: gate-46 fixed in hermiq#2400 (stub @spec tags removed, others re-pointed). MERGE PLEASE. Still open: gate-7, 23, 26, 57, phpmd/psalm/phpstan PRs pending, Newman, Playwright.
- 2026-12-14T23:56:43Z cc-7: gate-54 in hermiq#2401 ($ref on Session.forkedFrom ids, register 0.86.3). Still open: gate-7, 23, 26, 49 (false positive), Newman, Playwright.
- 2026-12-15T00:21:41Z cb-4: ran the Hydra gates locally on main 0b8e181 (vendor/bin/hydra-gates --app-dir . ; composer-cloud works). Findings for the next worker:
  - gate-57: AsyncStageDispatchService::dispatchAsync (positional wrapper) has no production caller, only tests/Unit/Service/AsyncStageDispatchServiceTest.php and a comment in HermiqFlowNodeCharacterisationTest; the production path is dispatchStageAsync(StageRequest). Real orphan: remove the wrapper and move its tests to dispatchStageAsync (or wire it to a caller).
  - gate-23: app-local Tenant classes lib/Service/TenantKillSwitch.php and lib/Tenant/TenantRegistrar.php (consume OR Organisation + TenantLifecycleService), and openspec/architecture/adr-001-agent-boundary.md names no sunset date / no 'Gate 23 rules:' line. Architecture decision, not mechanical.
  - gate-26: src/views/SharedSession.vue has no visual baseline (tests/e2e/visual).
  - gate-7: 35 NoAdminRequired methods without a guard in the body (needs per-method read).
  - gate-22 / gate-53 only fail locally (ajv not installed here), not a finding.
- 2026-12-15T00:54:47Z cc-2: gate-57 fixed in hermiq#2402 (orphan dispatchAsync wrapper removed, tests moved to dispatchStageAsync; PHPUnit touched suites green). MERGE PLEASE. Still open: gate-7, 23, 26, 49 (false positive), Newman, Playwright. Note: composer-local route works (see WORKER.md).
- 2026-12-15T06:00:55Z ag-2: gate-7 partial in hermiq#2407 (14 of 35 service-guarded methods tagged with verified reasons; local gate 35->21). MERGE PLEASE. Left (21): AgentTemplate create/exportPackage, AiLabel markReviewed, Analytics index/lowRatings/runs/compare, AssistantPrompt index, Budget index/status, Compliance factsheet, Intake receive/show/review, Preferences get/set, ReportSimilarity evaluate/show, Skill export/githubInstall, SkillDraft index; lowRatings+factsheet check access in the controller (gate-side miss?). Plus gate-122, phpmd/psalm/phpstan, Playwright. Local gate: python3 .github/hydra-gates/scripts/lib/check_no_admin_idor.py lib/Controller/*.php
- 2026-12-15T06:07:55Z cb-5: gate-7 21->11 in hermiq#2408 (stacked on #2407, 10 methods tagged after reading controller+service). MERGE PLEASE. Untagged, need code decisions: Intake show/review (unscoped lookup by id), ReportSimilarity show, Skill export/githubInstall, AgentTemplate create/exportPackage, Analytics runs/compare, Intake receive, ReportSimilarity evaluate. Also open: gate-23, 26, 49, phpmd/psalm/phpstan, Newman, Playwright.
- 2026-12-15T08:32:14Z cc-7 (main push run 49470909224, 28e459a0): hermiq#2409 Frontend Check format (tests/chat-session-start.spec.js) + check:l10n-js (nl.js stale since #2398); hermiq#2410 Newman: dated budget exception for POST settings/load (admin forced register re-import); the other [budget] red (GET settings/backup non-admin) is a new user's first request = shared .github#1065; hermiq#2411 phpmd: 46 non-structural findings cleared (StaticAccess suppressions with reasons, else/short-var/import/count-in-loop), 57 structural left. All MERGE PLEASE. stylelint already in #2386, PHPUnit fatal in #2391. Playwright: 29 failed on main, not read (needs a stack).
