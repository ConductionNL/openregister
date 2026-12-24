
## 2026-12-14T22:18:12Z cb-5
- Frontend Check (format): stackiq#2739 prettier --write over the format glob (463 files, needed two passes to be idempotent), plus moveToOrganisationLauncher.spec.js made whitespace tolerant; vitest 3270 green locally. MERGE PLEASE (merge late-ish: touches 463 files, open PRs will need merges).
- phpcs (run 49391823612): not reproducible locally, phpcs.xml references vendor/conduction/hydra-gates/quality-config/phpcs.xml which composer install does not provide in the sandbox. Run log lists ERROR lines per file; next worker read job 152024119319 for the errors (the visible FILE list is mostly 1-warning files).
- Still open: phpcs, psalm, phpmd, Hydra, Newman, PHPUnit legs, Playwright.

## 2026-12-14T22:49:46Z cc-7
- phpcs (job 152024119319): exactly 1 error, lib/Service/FacetService.php:962 (177 chars); every other file is warnings only. stackiq#2740 fixes it alone; #2733 is then redundant.

## 2026-12-15T04:07:59Z cb-6
- phpmd (job 152195615661, run 49436846741): exit 2 = real structural violations, not a config error: ~30+ rule hits such as CouplingBetweenObjects (ListenerRegistrar 35, AangebodenGebruikService 19, EnvironmentReportController 18), TooManyMethods (CmdbImportController 28, StackiqEventListener 30), ExcessiveMethodLength ListenerRegistrar::register 102 lines, StaticAccess in 5 listeners/services, CyclomaticComplexity ContactpersonenController::convertToUser 11, ErrorControlOperator ClearDisallowedDependentValues:232, long names in Kernel/Contracts. Needs a refactor lane (or ruleset baseline decision), not a one-line fix. Not started.
- Still failing on main besides: Hydra Gates, Frontend Check format (#2739/#2736 pending merge), Playwright, Newman, 8 PHPUnit legs (#2745 covers 2 of 14 errors).

## 2026-12-15 cc-8 (dispatch 49453550149 on 30be9167)
- Green now: psalm, phpstan, phpcs, eslint, stylelint, security, l10n, frontend tests.
- PHPUnit (all 8 legs): PHP fatal in tests/Unit/AppInfo/ApplicationBootAndRegisterTest.php:97 (getContainer return type ContainerInterface vs IAppContainer on stable32-35). Fixed in stackiq#2747.
- Still red: Frontend Check format (#2739/#2736 open), phpmd (structural, see cb-6), Hydra Gates, Newman (below), Playwright (running).
- stackiq#2748 (cc-8): Newman seed bundle-gate fix (Newman job builds no frontend).
- stackiq#2749 (cc-8): gate-1 spdx @copyright on 27 files. Other Hydra reds on the dispatch (full scope): 7 no-admin-idor 14, 16 spec-coverage 23, 25 contract 3, 26 visual 3, 46 spec-anchor 91 (15 targets), 54, 55 (4), 60 icon (1), 61 (2), 101 demo-data 19 schemas, 106 slug 'environment' also claimed by integriq, 122 ratchet 52, maintainability floor.
- stackiq#2750 (cc-8): gate-46, the 91 anchors were all OpenRegister stubs; @spec exclude.
- stackiq#2751 (cc-8): gate-60, 5 unregistered icons.
- stackiq#2752 (cc-8): gate-54 view-version.view $ref. #2751 also clears gate-55. Left for decisions/bigger work: gate-106 (slug 'environment' also integriq's: rename = data migration), gate-7 (14 NoAdminRequired methods to judge), 16/25/26/101/122 (full-scope ratchet debt), 61 (2 listeners), phpmd structural, maintainability floor.
- stackiq#2753 (cc-8): gate-7 14->9 (exemptions with reasons). Next worker: the 9 left (CatalogExport::export, ClaimedUsage accept/decline, EntryConfirmation::confirm, Environment releasePlan/planRelease/health, Facet::getFacets, ViewDocument::createViewDocument).

## 2026-12-15T17:54:17Z jc-5
- stackiq#2771: gate-7 (no-admin-idor) last 9 methods exempted with reasons (service/RBAC checks named). Not gate-verified locally. Left: phpmd structural, gates 106/16/25/26/61/101/122, Newman, Playwright.

## 2026-12-15T18:11:19Z cc-6
- stackiq#2771 (gate-7, last 9 methods, docblock-only) was still a draft, so its PR CI was skipped: marked ready for review so the full CI runs. gate-61 on the dispatch is diff-scoped against origin/development and the log does not name the two listeners, so nothing to fix from here until a PR run names them.

## 2026-12-15T22:34:38Z cb-1
- stackiq#2775 (MERGE PLEASE): psalm red of run 49625528245 = psalm.xml stubfile path tests/Stubs/Db/ListQuery.php no longer exists (moved under tests/Stubs/OpenRegister/Kernel/Contracts/); eslint red = 5 errors in tests/e2e/spec-coverage/lifecycle-roadmap.spec.ts (import order, import() type). Eslint on the file clean locally; psalm not run locally. Left: phpmd (#2763 open), Hydra Gates, Newman, Playwright, PHPUnit (#2774 open).

## 2026-12-16T00:41:13Z cc-8
- Main run 49667130946 (eff35fd7) read. Red: psalm + eslint (#2775 open), phpmd (#2763 open), Frontend Check format (469 files; #2736/#2739 open), Hydra Gates, Newman, PHPUnit stable35 pgsql only (5404 tests OK, 1 warning that the log does not name), Playwright. #2774 merged.
- Newman: second stackiq run in a row dying in occ on stable35 ('Symfony Console Application::addCommand() undefined'), so not transient. Cause: register() includes vendor/autoload.php (prepended) and the dev lock had symfony/console 6.4 (robo 4 caps it at ^6). stackiq#2783 bumps robo 5.2.4 / console 7.4 lock-only (as humaniq). MERGE PLEASE. Verified only by its own CI (local NC 34 does not reproduce).

## 2026-12-16T06:59:38Z jc-6
- PHPUnit (all 8 legs of dispatch 49707818239): only NoBundledGuzzleTest fails (2 of 5404). Cause: the robo 5 lock (d927f65) pulled guzzlehttp/guzzle, promises, psr7 into packages-dev via edgedesign/phpqa -> robo -> self-update. stackiq#2788 drops phpqa (unused in CI), keeps symfony/console 7.4.26. Left: phpmd structural (CouplingBetweenObjects etc., needs refactor lane), Hydra Gates, Newman, Playwright.

## 2026-12-16T09:57:38Z ag-6
- Main 265506bf: Frontend Check (format) is clean now (prettier --check passes locally). Reds left from run 49732888263: phpmd (#2790-#2796 open), Hydra Gates: 8 gates.
- stackiq#2797 clears gate-16 (13 methods missing @spec, docblock-only; checker run locally with base origin/development, 13 -> 0). stackiq#2798 clears gate-61 (UsageClassificationSubscriber, @listener-placement inline correctness; 2 -> 0). Both non-draft, no new red expected.
- Still red in Hydra: gate-25 (3 endpoints without a contract test), gate-26 (3 pages without a visual baseline), gate-101 (19 schemas without demo data), gate-106 (slug 'environment' also integriq's), gate-122 (61 units over the ratchet, mostly clones in Environment listeners and jobs), gate-123 (javascript unit_complexity 21.0% > 20.7%). Gates judge the diff against origin/development, so they count the whole promotion.

## 2026-12-16T21:29:28Z jc-8
- Main run 49882179735 (c22aaa3b): REUSE and PHPUnit pgsql red are Docker Hub 429s (transient). Real reds: phpmd (36 findings, CouplingBetweenObjects/TooManyMethods in BackgroundJob, Command, Controller, EventListener, Service), Hydra gates 26 (3 pages without a visual baseline, needs a render), 101 (19 schemas, stackiq#2800 open covers 14), 106 (slug 'environment' in register.d/client-environment-installation.json and environment-health-and-backups.json belongs to integriq: NEEDS DECISION queued), 122 (384 units, mostly clones across Environment*/Maintenance* listeners and Availability*/Environment* jobs: one shared base listener/job would clear most), 123 (javascript unit_complexity >5 21.0% vs floor 20.7%, base 18.5%; php module_coupling >10 13.2% vs 9.7%).
- These are refactoring lanes, not a main-green quick fix; no PR this run.

## 2026-12-17T16:22:11Z jc-5
- stackiq#2817 (non-draft, no new red expected): phpmd 36 -> 31. EolSyncService, FederationService, MigrateContactsToNc, OrganizationHandler (coupling 14 -> 13) via new EolVersionWriter / ObjectSaver, ModuleVersionPublicationJob via ModuleLookup. 5475 unit tests OK under pcov strict metadata, no risky test. Next one-over coupling-14 classes: OrganizationContactSyncJob, OrganisationProfilesCommand, GemmaStandardLinksCommand, AttestationController, PortfolioReportService; ObjectSaver(rbac/multitenancy flags) fits the 16-18 ones using saveObject (AanbodService, ClaimedUsageService, ContractApprovalService, SbomImportService) only if a second import goes too. Hydra gates 26/101/106/122/123 untouched.
