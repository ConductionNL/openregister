# main-green-opencatalogi

## 2026-12-14T17:42:50Z cc-8
Read main push run 49314455120 (fb217d55, after the guzzle merge). Red: eslint, phpmd, Frontend Tests (unit), Frontend Check (format, shared cause 2), Hydra Gates, Newman, PHPUnit (all 8 legs), Playwright (still running). Security (composer), phpcs, phpstan, psalm, stylelint, l10n checks are green.
- opencatalogi#3738 (MERGE PLEASE), feature/fix-main-green-opencatalogi:
  - Frontend Tests: HarvestFeedDetail/WidgetData specs lacked an n() mock (7 failures); jest 2155/2155 locally.
  - eslint: one import-extensions error + stale eslint-suppressions (eslint exits 2 on unpruned suppressions); exit 0 locally.
  - phpmd: all 7 findings (else x2, 2 reasoned SuppressWarnings, WooService 26->25 methods and 10->9 ctor params); phpmd exit 0 locally, PHPUnit on touched services 857 OK.
  - also merges #3739 so the quality pipeline runs on the PR.
- opencatalogi#3739 (MERGE PLEASE): quality job was skipped on every PR (COMMON §6).
- Still open for the next run: Frontend Check (format) (shared cause 2, one prettier PR), Hydra Gates, Newman, PHPUnit legs, Playwright. Read them from #3738's CI once it runs (the composer route works in the sandbox: vendor installs in ~15 min with --prefer-source).

## 2026-12-14T19:58:28Z cb-8
- opencatalogi#3741 (MERGE PLEASE): PHPUnit, 21 of 23 (findAll _rbac drift, catalog version overwritten by the last fragment, object-files widget). Left in PHPUnit: WooCategoryRegistryTest::testAnOperatorCategoryEditIsAudited (CI audit 'new' values all null) and DownloadServiceTest::testTheRenderDirectoryIsCreatedWhenMissing (child process sees TMPDIR '/tmp'); both pass in the sandbox. Still open: format (shared cause 2), Hydra, Newman, Playwright.
- Fleet hint: any app calling OpenRegister's RegisterMapper::findAll() with _rbac or limit/offset now fails with 'Unknown named parameter' (seen in larpinq and opencatalogi).

## 2026-12-14T21:38:38Z cb-7
- opencatalogi#3742 (MERGE PLEASE): Hydra gates 46, 58, 83 (run 49359419455). CI's Hydra delta base is origin/development (161fcb33, stale), so gate-83 judges 104 files; reproduce with `hydra-gates --app-dir . --base origin/development`.
- Still open: PHPUnit's 2 CI-only reds (see 19:58Z), format (shared cause 2, #3740 verified), Newman, Playwright.

## 2026-12-14T22:29:39Z cb-7
- opencatalogi#3743 (MERGE PLEASE): the 3 remaining PHPUnit reds (audit delete row diff from OR #4299, render-dir test under the NC bootstrap, risky Tooi test UsesClass).
- Newman run 49359419455: 51 failures, mostly 500 on /api/settings, robots.txt, sitemaps: SettingsService::registerAvailability called RegisterMapper::findAll(_rbac:) -> Error (not caught as RuntimeException); #3741 removes it. Re-read Newman and Playwright from the first main run after #3741 and #3743 land (runs 49401753499/49401785528 on 274eac5b were queued and predate both).
- 2026-12-15T02:03:11Z cb-7: main run 49401785528 (274eac5b): every PHPUnit leg errors in Unit\Service\SettingsServiceTest (testGetSettingsWithOpenRegisterAvailable, testAutoConfigure* x5), Newman functional red. Hydra green on #3742's head. Next worker: SettingsServiceTest first.

## 2026-12-15T04:43:03Z cc-2
Read main push run 49419869499 (31dc688, after #3741). Still red: Hydra Gates (#3742 open, MERGE PLEASE), PHPUnit all legs (only WooCategoryRegistryTest audit + TooiSchemeRefreshTest risky; #3743 open, MERGE PLEASE), Newman, Playwright, Quality Report.
- Newman: no functional failures left (3135/3157 assertions, 0 request errors); all 22 fails are [budget] only. Over-budget routes: ooapi courses list and by-id, dcat donl-validate (has exception), sitemapindex-diwoo publications, woo-besluiten/{id} JSON-LD, catalogi list, value-lists, woo/value-list-choices (anonymous 401), reports/annual, listings PUT and listings/nope, inspections, notice-boards, obligations, harvest/feeds, preferences/zzz, dashboard/unpublished, verify-redaction, portal/collections/unshare, plus core setup POST/DELETE cloud/users. Slow 401/404 answers on cheap routes suggest a cold first request per collection, not route cost; needs a stack run with per-request times, or a warm-up request in the .github Newman job.
- Playwright: 11 failed / 2 flaky / 131 passed in the shard, e.g. publication-detail moderator report, publication-schedule-guards (no-lift-right), publication-translations (English rows), harvest-feed valid feed save (click timeout), officer-screen-reader (Publish menu item not announced), data-file-import-failure-alert. Not reproduced locally; needs the cov-lane stack.
- Next worker: after #3742/#3743 merge, dispatch code-quality.yml on main, then take Playwright shard failures with the stack, and Newman per-route times.

## 2026-12-15T06:52:17Z cc-8 (dispatch 49453523854 on 31dc6888, before #3742/#3743)
- PHPUnit (3 reds: WooCategoryRegistryTest, DownloadServiceTest, TooiSchemeRefreshTest) and Hydra (46, 58, 83) are exactly what #3743 and #3742 fixed; both merged 05:26Z.
- Newman: budget only, 0 functional, 174 of 905 over the strict 100 ms dispatch target; includes first-login getapppassword 569/604 ms and user create/delete (shared, .github#1065).
- Next: read push run 49470948107 (9a2cf90c, queued at 2026-12-15T06:52:17Z) for Playwright and the push-budget Newman verdict.

## 2026-12-15T10:57:07Z cc-4
Read main push run 49470957723 (9a2cf90c, after #3742/#3743 merged). Red jobs: Hydra Gates, Newman, Playwright, PHPUnit (pgsql), Quality Report. No fix pushed this run (needs the cov-lane stack; not built).
- Hydra Gates: all gates PASS except the maintainability floor: unit_complexity 4.90 -> 4.87 below the committed floor (unit_size 4.69->4.68, unit_interfacing 4.86->4.85 also dipped). Fix = reduce complexity in the methods recently added/changed, not lowering the floor.
- PHPUnit: tests run; the failing step is the coverage gate: current 96.89% (31015/32011) vs committed fail-safe floor 99.35%, 2.46% below. Uncovered classes include ErrorReportController, ErrorReportIntake, ModeratorRecipients (new ErrorReport code). Fix = tests for those classes (or check whether the 99.35% floor is stale).
- Playwright: 183/195 pass, 14 skipped, 177 did not run (a run-wide stop, plus failures in app-chrome settings foldout, data-file-import-failure-alert, federation-directory non-admin Sync now). One log line: PHP built-in server failed to come up on :8080 in this job.
- Newman: not read this run.
- Next worker: coverage gate first (add tests for the ErrorReport classes), then the unit_complexity method, then Playwright with the stack.

## 2026-12-15T11:34:39Z ag-7
- opencatalogi#3755 (MERGE PLEASE): the coverage guard red was a measurement mismatch, not lost tests. Floor 99.35 came from pcov + phpunit-unit.xml (excludes lib/Migration/ and AppInfo/Application.php); CI's phpunit.xml counted both (893 + 104 statements). phpunit.xml now excludes the same paths. Measured on NC 35 + OpenRegister main with pcov (apt-get install php8.3-pcov works in the sandbox): 96.88% before (CI figure reproduced), 99.74% after.
- Same PR: e2e app-chrome settings foldout opens the foldout first (CnAppNav renders its list lazily).
- Still open: maintainability floor (unit_complexity), Playwright data-file-import-failure-alert and federation-directory Sync now, Newman budgets.

## 2026-12-15T13:45:52Z ag-4
- opencatalogi#3756 (MERGE PLEASE): the only function newly above complexity 10 since the floor commit (lizard over the lib/src diff) was src/services/metadataSuggestions.js aiSummaryLabel (11); split into two helpers, vitest 11/11, eslint clean. Not proof the rating is back at the floor; CI's estimator decides.
- Still open: #3755 merge, Playwright data-file-import-failure-alert and federation-directory Sync now, Newman [budget]s (need the cov-lane stack).

## 2026-12-15T15:50:25Z ag-5
- Playwright on main run 49470957723: data-file-import-failure-alert failed with 'Could not open input file: occ' (specs ran php occ from the app dir). opencatalogi#3758 (MERGE PLEASE) passes cwd = server root; same call in woo-national-output-assurance fixed. Not run locally.
- Still open: federation-directory 'no Sync now' (Actions button click timeout), other Playwright reds, Newman budgets, maintainability floor (#3756), #3755 merge.

## 2026-12-15T18:25:40Z cb-8
- Waiting PRs (18:20Z): #3755 merged; #3756, #3758, #3759 open. In both #3756 and #3758, Hydra Gates fails only on gate-4 composer-audit, the fpdi advisory that #3759 fixes. So #3756's complexity split clears the maintainability floor. #3758 is also red on Security (composer), the same fpdi advisory. They go green once #3759 lands and they merge main.
- Newman on #3759 (job 152757007806): 0 functional, 7 [budget]. On #3756 (152624949840): 19 [budget]. The only deterministic row is dcat/donl-validate at 994-1037 ms against 600: StandardsVersionService fetched docs.geostandaarden.nl on every request. opencatalogi#3760 (MERGE PLEASE) caches the published version for 6 h (15 min when unreadable); unit tests are mutation-checked, and phpcs/psalm/phpstan/phpmd are clean.
- The other [budget] rows are cold first requests and near-line routes that vary between runs: dashboard/unpublished admin 327-420 ms (later calls to the same route 115-180 ms), obligations, harvest/feeds, preferences, inspections and notice-boards at 270-440 ms. OOAPI-003 asks for a literal {{firstCourseId}} because the seeded hva-onderwijs courses list is empty. Needs a stack.

## 2026-12-16T04:59:11Z jc-4
- Main run 49702438844 (56b0c06, after #3756/#3760/#3769): red = Hydra (maintainability floor unit_complexity 4.90 -> 4.87; php component_independence already below its limit at the base), Newman (one [budget]: dcat donl-validate 1163 ms vs 600, exception present; run predates nothing, #3760 cache was in), Quality Report.
- opencatalogi#3771 (MERGE PLEASE): lizard against the commit nearest the floor date shows 13 units above complexity 5 that were not above it before; all split into helpers (PHP and JS), behaviour unchanged (phpunit-unit 441+183 tests pass, phpcs clean, JS checked in node). Left: fetchNewestPerStatus (7) and slugOf (6) stay above 5 because lizard counts default params and ??; component_independence (php) untouched; donl-validate budget needs a stack run (cold 1163 ms even with the version cache).

## 2026-12-16T12:44:56Z ag-4
- Main run 49762358202 (19056ec1): the only red Hydra gate is gate-123 (floor on php component_independence, 0.8638 vs 0.8641 on development; reproduced locally with check_sig_floor.py against development). opencatalogi#3778 (non-draft): the two Diwoo jobs depend on StandardsVersionServiceInterface (constants moved onto it), so the service is no longer exposed to BackgroundJob; independence 0.8665, floor check passes locally. Not run: phpunit (no vendor tree).
- Still open: Newman [budget] reds (ooapi courses 300 ms, others), Playwright shard, PHPUnit, Quality Report.
