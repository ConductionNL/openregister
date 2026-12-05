# dossiq-1 log
PHASE 1 BUILD
- 2026-12-05T12:07:12Z START method-decomposition branch app-lane/dossiq-1/method-decomposition
- 2026-12-05T12:21:46Z MERGED method-decomposition build dossiq#8248 (ac8d0227): stale suppression gone, legacy tasks reconciled, delta spec rewritten, ZgwService class split carried to new change zgw-service-split-by-concern
PHASE 2 BOARD COMPARISON
- 2026-12-05T12:22:04Z PHASE 2 done: no screens in method-decomposition (screens.md: pure refactor)
PHASE 3 TESTING
- 2026-12-05T12:52:22Z TESTING: live stack up (NC 34.0.6, PG 16.14, OR main 7be036de, dossiq ac8d0227); check:strict red on development drift outside the ZGW surface (phpcs 5, phpmd 24, psalm env, phpstan 1, phpunit 17F+1E none in ZGW); ZGW surface clean but one phpcs (ApiCredentialResolver \OC::$server) fixed on branch app-lane/dossiq-1/method-decomposition-testing
- 2026-12-05T13:07:44Z MERGED method-decomposition-testing dossiq#8264 (8c9d369b): credential resolver phpcs fix and settings test parameter name
- 2026-12-05T13:07:56Z START zgw-service-split-by-concern branch app-lane/dossiq-1/zgw-service-split-by-concern (build was skipped in phase 1; done now)
- 2026-12-05T13:30:19Z PR zgw-service-split-by-concern task 2 dossiq#8273 (verified, merge refused: MERGE PLEASE queued); tasks 1,3-8 open
- 2026-12-05T13:30:14Z TESTING done: dossiq#8264 merged (8c9d369b: ApiCredentialResolver injected container, live-verified 401 'API key is not known'; CaseReferenceCardDeclarationTest named arg). Unit 20,843 green; lint 0 errors; e2e smoke/task/decision 16 passed, 7 red outside this change (6 case-page Tasks tab missing, 1 sandbox mail sender)
PHASE 4 ARCHIVE
- 2026-12-05T13:30:14Z MERGED archive dossiq#8274 (84b12b25): method-decomposition archived, spec synced to openspec/specs/method-decomposition, @spec refs rewritten; follow-up change zgw-service-split-by-concern open
- method-decomposition: all four phases done in this run; zgw-service-split-by-concern continues on its own branch
- 2026-12-05T13:37:40Z TESTING found red: case schema rejected by OR main (undeclared handle verb from #8266); fix PR dossiq#8278 verified live, merge refused, MERGE PLEASE queued
- 2026-12-05T13:47:29Z zgw-service-split-by-concern: PR dossiq#8273 now also carries task 1 part (resolvePathUuid off ZgwService, via ZrcCaseParts); getRequestBody/updateCachedBodyField/buildBaseUrl open (shared body state; a mechanical buildBaseUrl move broke 36 tests and 3 CBO limits, needs its own slice)
- 2026-12-05T13:47:33Z TESTING live: ESLint 0 errors; demo seed + browser smoke (dashboard, cases 26, tasks 26, case detail) green with #8278; ZGW OAS 59/177 assertions red after #8278 (business-rule gaps, not this lane's changes); Decision/Approvals smoke not run (decidiq not installed)
- 2026-12-05T13:49:10Z dossiq#8278 closed: superseded by #8282 (another lane landed the same fix). method-decomposition archived on development by #8274
- 2026-12-05T13:51:44Z TESTING check:strict on development 23ab1d60 (+#8278 content, now identical to #8282): red outside ZGW and outside this lane's changes: phpcs 4 (\OCP\Server::get in People/PersonReachability, Support/TrustedRevealRead, ObjectionSubscriptionRegistrar, TranslatesRefusals), phpmd 15 (Portal, SupervisionPlan, StartingDocumentStyler, LongClassName x4), psalm 1855 (MissingOverrideAttribute env), phpstan OK, phpunit 20823: 13F+6E all in CaseTypeRightsEnforcedAccessTest/CaseTypeRightsRowsListenerTest; ZGW suites green
- 2026-12-05T13:51:52Z run end: zgw-service-split-by-concern open on dossiq#8273 (tasks 2 done, 1 partly; lease help-dossiq-zgw-service-split-by-concern held to 18:5xZ); next run: buildBaseUrl/getRequestBody slice with one shared ZgwRequestParts, then tasks 3-8; PHASE 3 TESTING continues
- 2026-12-05T14:07:27Z MERGED zgw-service-split-by-concern part 1 dossiq#8273 (769af144): task 2 + resolvePathUuid via ZrcCaseParts; tasks 1 (rest), 3-8 continue on a new branch slice
- 2026-12-05T14:07:59Z MERGED zgw-service-split-by-concern slice dossiq#8273 (tasks 2 done, 1 partly: resolvePathUuid); change stays open for tasks 1 rest, 3-8
- 2026-12-05T14:22:55Z MERGED zgw-service-split-by-concern part 2 dossiq#8298 (cb21462d): tasks 3,4,5 ticked (ZgwErrorAnswers new, mapping entities into ZgwFieldMapping); task 7 measured, all five suppressions still reported; open: 1 (body/base url), 6, 7, 8
- 2026-12-05T14:24:21Z MERGED zgw-service-split-by-concern part 3 dossiq#8299 (a9cf38d7): getPaginationHelper gone (task 6 partial; tasks.md lists getters still called)
- 2026-12-05T14:24:21Z run end: zgw-service-split-by-concern open tasks 1 (buildBaseUrl 16 lib callers + 29 tests mock it; getRequestBody/updateCachedBodyField need one shared ZgwRequestParts, inject it through the container), 6 (rest), 7 (all five suppressions still reported: 1192 LOC, 48 methods, 26 public, complexity 86, CBO 35), 8 (check:strict red on development outside ZGW). Next run: inject ZgwRequestParts into ZgwService + callers, then remove the three delegates from ZgwServiceInterface. Process note: one accidental git stash during verification, popped at once, nothing lost. PHASE 3 TESTING continues
