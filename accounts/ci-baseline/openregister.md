# main-green-openregister (cb-2, 2026-12-14T16:47:06Z)
- Frontend Check (format): fixed in openregister#15927 (prettier --write, 1289 files, MERGE PLEASE). Two specs adjusted; FileAccessLinksModal.spec.js and listPages.dom.golden.spec.js fail on main already (not touched).
- Frontend Check (check:schema-l10n): ratchet grew, 434 uncovered vs baseline 427 (7 new schema strings with no en.js key). Needs the 7 keys added in en.js and translated per locale (docs/l10n-workflow.md 6.15), not a baseline bump. Find them with node scripts/check-schema-l10n.js --list against the previous baseline commit.
- Still open: phpcs, psalm, phpstan, phpmd (cancelled), PHPUnit legs, Newman (COMMON.md 3), Playwright E2E, Frontend Tests (unit) and Frontend Coverage (job logs only show step echo; reproduce locally), Hydra Gates. Main's code-quality runs after 14:28Z are queued/cancelled, so there is no fresh baseline.

# main-green-openregister (cb-1, 2026-12-14T20:11:28Z)
Reproduced locally on main 59f11a30 (composer-local route, PHP 8.3.37):
- phpcs (`--standard=phpcs.xml --warning-severity=0`): 0 errors, green. Not a cause on this main.
- psalm 7.16.0: with the CI settings (threads=1, 2G) it dies with "Allowed memory size exhausted" in the scanner. With 8G it gets through scanning and analysis, then CRASHES in the taint stage: `Undefined array key -2` at vendor/vimeo/psalm/src/Psalm/Internal/Codebase/TaintFlowResolution.php:3026 (TaintFlowGraph::connectSinksAndSources -> TaintFlowResolution::resolve -> walk -> enterSpecializedCall -> addEntryCaller). So psalm is red from a psalm crash, not from reported type issues. Next: find which psalm.xml/CLI option turns taint analysis on (grep taint in psalm.xml gave nothing; check the CI call), then either pin psalm to a version without the bug or run it without taint; also raise the memory limit in the CI call or reduce the scanned set.
- phpmd (`phpmd lib text phpmd.xml --baseline-file phpmd.baseline.xml`): ran 20+ min on one core with no output when I stopped it (killed by PID). That is why CI shows it cancelled: the job is too slow, not failing on rules. Next: check if --cache or a split by directory brings it under the job limit.
- phpstan, PHPUnit legs, Newman, Playwright, Hydra gates: not reached.
- Open PRs from earlier workers: #15927 (format), #15929 (l10n), #15930 (jest/eslint), all blocked on CI that is still queued at 19:23Z.
- cb-1 addendum: the second phpmd call (hydra-gates phpmd-unusedparams.xml over lib) exits 3 with a PDepend parser exception (stack ends in AbstractPHPParser::parseOptionalStatement); the first call only ended because I killed it (143). Next: find the lib file PDepend cannot parse (pdepend 3.x vs PHP 8.3 syntax).

# main-green-openregister (cb-3, 2026-12-14T22:47:04Z)
- No code change. Still blocked on the stack: no COMPOSER_AUTH and composer cannot fetch from github.com in this sandbox, so psalm (taint-stage crash TaintFlowResolution.php:3026, psalm.xml has no taint setting; CI runs plain psalm via enable-psalm) and phpmd (PDepend parse exception) cannot be reproduced. Needs a worker with COMPOSER_AUTH, or a pinned psalm version bump tried through a PR so CI reproduces it.

# main-green-openregister (cb-3, 2026-12-15T00:06:53Z)
- Composer route in WORKER.md works now (composer-local, prefer-source): vendor installs, psalm/phpcs/phpmd run locally.
- psalm taint crash cause: psalm 7 has runTaintAnalysis=true by default (Config.php), no CLI flag needed; crashes at TaintFlowResolution::passesConversion ('Undefined array key -2'), also in 7.18.0 (7.24+/7.30/7.39 conflict with locked phpunit 10 via psalm/plugin-phpunit). Fix pushed on branch feature/fix-main-green-psalm-taint (openregister b6cba52d, psalm.xml runTaintAnalysis="false"), no PR yet.
- With taint off psalm 7.16 completes (--threads=4 --memory-limit=10G, ~8 min) but reports ~6.5k errors: MissingOverrideAttribute 5981, InvalidOperand 238, UndefinedThisPropertyFetch 108, LessSpecificImplementedReturnType 52, FalsableReturnStatement 26, InvalidPropertyAssignmentValue 23, InaccessibleProperty 23, UnusedBaselineEntry 17. So psalm stays red until a decision: suppress MissingOverrideAttribute in psalm.xml or regenerate the baseline, or add #[\Override] (5981 sites). Not decided here.

# main-green-openregister (cc-6, 2026-12-15T00:34:27Z)
- openregister#15958 (MERGE PLEASE): psalm.xml runTaintAnalysis=false (psalm 7 taint-stage crash) + 5981 #[\Override] added with `psalm --alter --issues=MissingOverrideAttribute` (threads=1, ~200 s, 2079 files, php -l clean). Decision taken: fix the sites instead of suppressing the issue.
- Next: after merge rerun psalm (--threads=4 --memory-limit=10G) for the remaining classes (InvalidOperand 238, UndefinedThisPropertyFetch 108, LessSpecificImplementedReturnType 52, FalsableReturnStatement 26, InvalidPropertyAssignmentValue 23, InaccessibleProperty 23, UnusedBaselineEntry 17); then phpmd, phpstan, PHPUnit, Newman, Playwright.

# main-green-openregister (cb-8, 2026-12-15T05:41:20Z)
- PHPUnit, push run 49371869959 on 59f11a30, all shards red. Distinct failing tests read from stable32 pgsql shards 1-4.
- Fixed in openregister#15982 (test-only, MERGE PLEASE): EntityRecognitionDetectInText/UnrunBranches (17, constructor now takes rules: EntityRecognitionRules), CmmnExportTest schema (2, lib/base.php's refuse-all libxml entity loader; test allows its own schema dir), AppEventWebhookListenerPortTest (1, binding moved to IntegrationRegistrar).
- Still red, need a decision or own fix: RouteTableIsUniqueTest (PUT /api/archival/objects/{id}/classification registered for archivalClassification#update AND archival#classify; second is dead), ProcessingRegisterMappersGoldenTest + ProcessingEntitiesSerialisationGoldenTest + ProcessingActivities/AccountabilityReport ScopeTest (new specialCategories/legitimateInterestAssessment fields + 'legitimateInterestAssessment is required' validation), SetupStatusReaderTest (exampleSets/steps keys), Architecture ratchets (ComponentDefinition x3, ComponentDependencyRules, CoverageMetadataListsBuiltClasses, LogContextPii, AggregatePathsAskPermission).
- 2026-12-15T05:48:18Z cb-8: SetupStatusReaderTest fixed in openregister#15983 (reader now carries exampleSets via Kernel port ExampleSetListingInterface).
- 2026-12-15T05:49:40Z cb-8: Processing* goldens/scope tests fixed in openregister#15984.
- 2026-12-15T05:51:13Z cb-8: ComponentDefinitionTest + 3 Remainder edges fixed in openregister#15985. Open: RecordCategoryWrite Compliance->Core edges and the duplicate classification route (archival#classify vs archivalClassification#update) need a decision.
- 2026-12-15T05:52:21Z cb-8: LogContextPii, CoverageMetadataListsBuiltClasses, AggregatePathsAskPermission fixed in openregister#15986.
- 2026-12-15T07:56:47Z cb-8: openregister 'PHPUnit Database Tests (live NC)' (non-blocking) has 15 stale tests/Db integration tests on main: RegisterMapperIntegrationTest (findAll $_multitenancy null), ObjectSharerAccessIntegrationTest (createLink needs 2 args), unknown named params $_rbac/$register. 'PHPUnit Api Tests (live NC)' dies with PHPUnit exit 255 on every PR. Not fixed; candidates for the next main-green-openregister run. #15985 got a second commit (tools/sig/deptrac/areas.yaml regenerated, ratchet freshness check).
- 2026-12-15T07:57:28Z cb-8: openregister 'Newman API Test Suite' dies on every PR (and main) before any request: PHP Fatal 'Cannot declare class ...ObjectsControllerRequestParamsGoldenTest' from /tmp/ortest/tests/Unit/...; only one file declares it, so the job loads its copied tests twice (job setup, .github or openregister newman step). 'PHPUnit Service Tests (live NC)' also red on stale tests/Service integration tests. Both not fixed.

# main-green-openregister (cb-5, 2026-12-15T08:01:24Z)
- Newman 'Cannot declare class ObjectsControllerRequestParamsGoldenTest': AuditTrailObjectLogsRouteGoldenTest's data provider autoloads that class during suite collection, then PHPUnit includes the file again. Fix openregister#15987 (require_once by path, MERGE PLEASE); not reproducible without the NC container, CI on the PR is the check. keepiq lane skipped: repo outside this session's scope.
- 2026-12-15T10:30:57Z cb-5: #15987 works for its target (the 'Cannot declare class' fatal is gone from the Newman job). The unit run now reaches FilesCreateFromUrlTest::testTheCeilingStopsTheReadNotTheWrite and dies 'Allowed memory size of 2147483648 bytes exhausted (tried to allocate 1073745920)' at line 327: UrlFileSource::ceilingBytes() is min(upload_max_filesize, post_max_size) = ~1 GiB in the NC container, the test serves ceiling+1 bytes, and the real fetcher builds that string. ini_set cannot lower those directives (PHP_INI_PERDIR), so the fix needs an injectable ceiling in UrlFileSource (or a smaller php.ini in the job). Not done; next main-green-openregister pass.

# main-green-openregister (cc-5, 2026-12-15T08:05:22Z)
- openregister#15989 (MERGE PLEASE): stale tests/Db fixed statically (RegisterMapperIntegrationTest findAll/findListed signatures, ObjectSharerAccessIntegrationTest createLink LinkInvitation); php -l clean, no live NC here so the PR's live-NC job is the check. Not touched: 'PHPUnit Api Tests (live NC)' exit 255, 'PHPUnit Service Tests (live NC)' stale tests/Service, duplicate classification route decision.

# main-green-openregister (cc-2, 2026-12-15T10:59:39Z)
- openregister#16002 (MERGE PLEASE): FilesCreateFromUrlTest::testTheCeilingStopsTheReadNotTheWrite pins the ceiling to 1 MiB via FunctionShadow ini_get (the NC container ceiling is ~1 GiB; the memory exhaustion cb-5 saw after #15987). 11 tests pass locally. Still open: PHPUnit Api Tests exit 255, tests/Service stale, duplicate classification route decision, phpmd/psalm after #15958.

# main-green-openregister (cb-5, 2026-12-15T13:01:40Z)
- Duplicate classification route fixed in openregister#16012 (MERGE PLEASE): removed the dead archival#classify registration; ArchivalController::classify stays unrouted for its unit test. Still open: PHPUnit Api Tests exit 255, tests/Service stale, phpmd/psalm after #15958.

# main-green-openregister (cb-6, 2026-12-15T13:08:21Z)
- openregister#16014 (MERGE PLEASE): PHPUnit Api Tests exit 255 cause: tests/Api/AuthorizationExceptionApiTest imported OCP\Test\TestCase (not in Nextcloud), PHPUnit died loading the suite; now extends PHPUnit\Framework\TestCase. Still open: tests/Service stale, phpmd/psalm after #15958.

# main-green-openregister (cc-6, 2026-12-15T13:13:39Z)
- phpmd UnusedPrivateMethod in AppHost/ObservabilityWiring.php (healthController, metricsController, readinessController) is a false positive: the methods are reached through the string map at lines 70-72 and called dynamically. Do not delete them; suppress with @SuppressWarnings(PHPMD.UnusedPrivateMethod) or leave to the baseline. The other 7 UnusedPrivateMethod hits were not checked. No code change this run.
