# learniq (app-learniq lane notes)

## 2026-12-19T12:56:03Z cx-6
- Goal 1 (main green): main 85fa633f all workflows green (CI, Spec Validation, Release, Container image). Open PRs into main: only dependabot + chore/fleet-shared-deps-20261214 (#3393, 'validate' red; not a feature/ PR) and Ruben's draft #1888. Nothing to fix.
- Goal 2 (coverage): 1052 uncovered on feature/test-coverage (26ef1614). In progress: branch feature/cov-learniq-phpunit-links-1219 linking existing PHPUnit tests to scenarios ('@e2e exclude covered by X (phpunit)' after running green), specs portal-contribution, example-sets, bpv, assessment, attendance, assignments, certification, course-management, enrolment, data-exchange, school-structure, timetabling, exam-board.

## 2026-12-19T13:09:48Z cx-6 (batch 1)
- learniq#3494 (feature/cov-learniq-phpunit-links-1219 -> feature/test-coverage, non-draft): 209 scenarios linked '@e2e exclude covered by X (phpunit)', all 236 linked tests green in one run, 4 mutation checks. Uncovered 1052 -> 843. NOT merged: auto mode blocked my merge into feature/test-coverage; needs a merge.
- Spec/test disagreements found: portal-contribution 'Van school' vs test 'School'; bpv praktijkopleiderId vs practicalTrainerId and minTrust substantial vs low; assignments open-anonymity reviewerId.
- Batch 2 running on the same branch: dashboard, parent-conferences, learning-plan, nextcloud-app and the small specs.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- Add a lifecycle quickFilter to the AttendanceFlags index (manifest), fix to main, then cover attendance::filter-on-open-flags. See queue 2026-12-19T13:16:22Z.
## 2026-12-19T13:28:27Z cx-6 (batch 2)
- Dropped on purpose as only partly asserted: see the PR body; remaining uncovered are mostly portal/board UI scenarios (portal-contribution 94, dashboard 52, example-sets 23, nextcloud-app 40) that need Playwright, plus specs with no PHPUnit refs (app-metadata, beta-alignment, compliance-exemptions, component-registry, content-adaptive-path, tenancy, timetable-calendar-feed, scholiq-notifications, i18n-locale-parity).
- NEXT: Playwright for the portal/dashboard UI scenarios (needs the stack), or unit tests for the ~200 untested lib classes (list: grep each lib class short name in tests/). Goal 3 perf: PERF-HANDOFF learniq [M] item needs a live stack.
- Possible bug: tests/Unit/Service/golden/AuditPackBuilder.json 'broken' case says 'All HMAC signatures verified. Evidence log is intact.' with Status: broken (compliance-audit spec 'An auditor reads a pack with a broken chain').
- Spec/test drifts: report-card two scenarios carry @e2e lines to tests/e2e/spec-coverage/report-card.spec.ts that the gate does not count; avg-verwerkingsregister dashboard counts exchange-partner-approval vs spec DataExchangeJob.
- learniq#3494 now 2 commits (head 63611731): 299 scenarios linked in total, uncovered 1052 -> 753 (gate-19 report on the branch). Waits for a merge into feature/test-coverage (auto mode blocks workers merging it).
- 2026-12-19T13:31:57Z cx-6: added 6 unit test classes (26 tests) to learniq#3494 as its 3rd commit (head 85343b03). Run ended.

## 2026-12-19T13:49:59Z rn-3
- Goal 1: main (85fa633f) green. learniq#3495 (feature/fix-main-green-learniq-20261219 -> main, non-draft): lifecycle quickFilters on AttendanceFlags per coordinator decision; check:specs passes. attendance::filter-on-open-flags still needs a Playwright test (stack) once #3495 is merged.
- learniq#3494 and #3487 still wait on a merge into feature/test-coverage. Run ended short: no stack set up.

## 2026-12-19T14:11:10Z rn-5
- learniq#3494 merged into feature/test-coverage (merge commit, 299 scenarios linked, 6 unit classes). #3487 clean, still open. #3495 (main) waits on PHPUnit/Hydra Gates CI.
- Blocked: composer install fails 'Could not authenticate against github.com' (prefer-source and prefer-dist, gh token is a proxy stub), so no PHPUnit; unit tests for the ~200 untested lib classes not written. Next: retry composer (or COMPOSER_AUTH) before anything else.

## 2026-12-19T15:03:00Z rc-3
- composer works with the -local route (COMPOSER_AUTH not needed): vendor installs, tests/Unit = 9222 green (was 9211).
- learniq#3496 (feature/cov-learniq-unit-tests-1219b -> feature/test-coverage, non-draft): +11 tests over 9 untested classes: SharedPortfolioScope, AppIdentity, ManifestEntry, SessionChangeRequest, ProgrammeEnrolment, StudentHoursToday, CourseEvaluationResponseStore, GuardedObjectLookup, SavesInSchema. Mutation-checked; needs a merge into feature/test-coverage.
- Untested lib classes left with logic: ReadsAsSystem, LearningRecordUpload, PortalTrainerReceiver, ParticipantSitePages (313 lines), PortalFill, EnrolmentForecastRun, ReadsLearniqRows, SchemaWriteReader, ProgrammeLookup, the *ContractBindings registrars. The rest are DTOs and interfaces. Playwright for portal/dashboard UI scenarios still needs the stack.

## 2026-12-19T15:57:11Z rn-2
- learniq#3497 (feature/cov-learniq-unit-tests-1219c -> feature/test-coverage, non-draft): +19 unit tests over PortalFill, SchemaWriteReader, ProgrammeLookup, ReadsLearniqRows; mutation-checked; tests/Unit green. Needs a merge into feature/test-coverage (#3496 and #3487 also open). Main green, nothing to fix.
- Left untested with logic: ReadsAsSystem (needs OR ObjectFindOptions stub), LearningRecordUpload, PortalTrainerReceiver (needs PortalForwardGate), EnrolmentForecastRun (a DTO), the *ContractBindings registrars. Playwright for portal/dashboard UI scenarios still needs the stack.

## 2026-12-19T16:49:11Z cx-8
- Open PRs into feature/test-coverage (#3497, #3496, #3487) all mergeable/clean; no conflicts to fix. Main untouched this run.
- learniq#3498 (feature/cov-learniq-unit-tests-1219d -> feature/test-coverage, non-draft): +8 unit tests over PortalForwardGate, the PortalTrainerReceiver trait and the ReadsAsSystem trait; each mutation-checked; full tests/Unit green (9211). Needs a merge into feature/test-coverage.
- Untested lib classes left (on feature/test-coverage, after #3496/#3497 merge): EnrolmentForecastRun (DTO), the *ContractBindings registrars, interfaces. ParticipantSitePages is covered through PortalContributionProvider in ParticipantSitePagesTest. Unit-test goal is about exhausted; NEXT: Playwright for portal/dashboard UI scenarios (needs the stack), then goal 3 perf (PERF-HANDOFF learniq [M], needs a stack).

## 2026-12-19T18:03Z rn-1 (sonnet)
- Goal 1: main (2bb3f94) green; open PRs into feature/test-coverage #3496-#3498, #3487 clean (no conflicts), #3395/#3393 dependabot/fleet-deps untouched.
- Goal 2: learniq#3499 (feature/cov-learniq-1219e -> feature/test-coverage, non-draft): 176 scenarios linked '@e2e exclude covered by X (phpunit)' + RbacGroupsRegisterTest (7) + AssignmentPeerSelfDefaultsRegisterTest (2). Uncovered 753 -> 577 on the gate report (python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py . --mode report). Full tests/Unit green (9215, 4 skipped; one more is skipped as root: AiTranslatedCatalogueTest read-only dir, not linked). Needs a merge into feature/test-coverage.
- How: scan tests/Unit for '@spec openspec/specs/<spec>/spec.md#scenario-<slug>' and for '@spec openspec/changes/.../specs/<spec>/spec.md#scenario-<slug>' tags and for scenario titles in docblocks; link only when the test asserts the Then. The clone in ~/learniq needs the composer-local route.
- Drift found (spec vs code, left unlinked): 'Geen medewerker met dit e-mailadres' message not in lib; rbac-groups says Enrolment has no block and Course reads authenticated, register has blocks; delete key exists on 12 schemas; PeerFeedbackAggregator summary never carries reviewerId (spec 'Open anonymity reveals reviewer identity' says it does); SupportRequest has an authorization block (spec says none).
- Left: ~577 uncovered, mostly portal-contribution 90, dashboard 50 (Today UI), nextcloud-app 30, parent-conferences 25, navigation 15: need Playwright (stack) or are JS-only (tests/unit-js, the gate only takes phpunit/newman exclusions). Perf (PERF-HANDOFF learniq M) needs a stack. SIG not looked at.

## 2026-12-19T18:5xZ rn-1 (sonnet, second run)
- Goal 1: main (2bb3f94) green; open PRs into feature/test-coverage #3487, #3496-#3499 clean.
- Goal 2: learniq#3500 (feature/cov-learniq-1219f -> feature/test-coverage, non-draft, based on #3499): 7 more scenarios linked (data-exchange 3, assessment 1, certification 1, compliance-rule-coverage 1, parent-conferences 1). Uncovered 577 -> 570 on the gate report. Mutation-checked the migrated-certificate and primary-school ones; the rest assert register/guard config.
- Method that finds candidates fast: list uncovered refs whose '@spec ...#scenario-<slug>' tag already sits in tests/Unit, then read the test against the Then. Left unlinked on purpose: assessment low-discrimination (test covers too-difficult, not recipients), bpv parent signs/signing flow (enum and flag only, no PokSignature append or signing page), report-card templated cohort (mentorComment not asserted), parent-conferences guardian books (UI half), compliance-audit/dossier ones not read.
- Left: portal-contribution 90, dashboard 51, nextcloud-app 29 need the Playwright stack; perf and SIG not started.

## 2026-12-19T19:22:29Z cx-5 (opus), short pass at the end of an integriq run
- Goal 1: main 2bb3f941 CI/Release/Container success. Open PRs into feature/test-coverage #3487, #3496-#3500 all mergeable=clean (no conflicts); they wait on the laptop/merge Action (workers do not merge). #3393 (fleet deps -> main) mergeable unknown, not touched.
- No code this pass (about 10 minutes left in the run; the remaining ~570 scenarios need the Playwright stack per rn-1).

## 2026-12-19T20:15Z rc-5 (sonnet)
- Goal 1: main green per rn-1/cx-5; #3487, #3496-#3500 clean.
- Goal 2: learniq#3501 (feature/cov-learniq-1219g -> feature/test-coverage, stacked on #3500, non-draft): 3 new test classes (StoreActionDefaultsSeedTest, SchoolBrinPatternRegisterTest, ReportPeriodHolidaysRegisterTest, mutation-checked for the first two) and 10 scenarios linked (course-management 5, school-structure 1, report-card 2 ...). Uncovered 570 -> 562. tests/Unit green (9218).
- Drift left alone: DeliberationRecord is not appendOnly although learning-plan spec says immutable; SupportRequest has an authorization block; 'delete admin-only' Then is OpenRegister runtime behaviour.
- Next: RAG/expiryStatus scenarios (certification, enrolment) are computed in OpenRegister, need stack/Newman; attendance, portal-contribution, dashboard need Playwright.

## 2026-12-19T21:02Z cx-2 (opus)
- Goal 1: main 2bb3f941 green (CI, Release, Container, Spec Validation). Open PRs into feature/test-coverage (#3487, #3496-#3501) all mergeable=clean.
- Goal 2: learniq#3502 (feature/cov-learniq-1219h -> feature/test-coverage, non-draft, stacked on #3501). Uncovered 562 -> 521 on the gate report.
  - 35 scenarios linked to tests/unit-js tests with '@e2e exclude covered by <file> '<test name>' (node unit test, npm run test:js-unit)'. The gate takes any reason that names a test, so JS unit tests count too. Earlier notes said only phpunit/newman count; that is not what the code does.
  - 5 scenarios linked to PHPUnit tests.
  - tests/e2e/hour-plan.spec.ts revived. Its fixtures missed required schema fields, so createObject returned null and test.skip fired on every run, in CI too. It now passes on the local stack and covers 2 school-structure scenarios.
- Stack recipe that works here: cp -a /opt/nextcloud-35 ~/nextcloud, sqlite install, OR main clone (composer install --no-dev worked), learniq symlinked, served with php -S. Seed: `PLAYWRIGHT_BASE_URL=http://localhost:8080 bash apps/learniq/tests/e2e/ci-seed.sh` from ~/nextcloud. Playwright needs LEARNIQ_E2E_ALLOW_SHARED_INSTANCE=http://localhost:8080. The repo pins Playwright 1259 and the environment has chromium 1243, so link chromium_headless_shell-1259 -> /opt/pw-browsers/chromium_headless_shell-1243 in a private PLAYWRIGHT_BROWSERS_PATH dir.
- FINDING (silent skips): many e2e specs create fixtures without the now-required fields (course: code/level/language; cohort: period/academicYear; programme: level), so they test.skip themselves and CI stays green while testing nothing. Seen: hour-plan (fixed), lesson-note (cohort; fixed locally, then the app's own LessonNote POST fails 400 'tenant_id required' on this stack, so it was left alone; check whether OR fills tenant_id in CI). Grep tests/e2e for createObject(page, 'course'|'cohort'|'programme' and fix the rest.
- BIG LEVER (67 scenarios): specs carry lines like `- @e2e tests/e2e/po-parent-flows.spec.ts` (spec -> test). The gate needs the reverse: an `@e2e <spec>::<slug>` tag in the test. Counts: po-parent-flows 23, portal-design/* 28, trainer-flows 5, demo-data-setup-step 3, assessor-flows 3, credential-wallet-offer 2, others 3. Run each file green and add the tags. po-parent-flows needs portaliq + a stub DigiD (see its header). The portal-design ones need portaliq.
- Unit-js runner: lessonFileAsMaterial.test.mjs has 2 failures in this sandbox ('instanceof' on an undefined global); not touched.
- 2026-12-19T21:03:42Z cx-2 addendum: #3502 now has 6 more PHPUnit links (Today: ReviewTodayTest, SchoolTalksTest, AbsenceToReportTest; tenancy rollover; enrolment Milan) and the timetable-visibility e2e fixture fix (it skipped silently, now runs green). Uncovered 562 -> 515. Head of feature/cov-learniq-1219h pushed. Method that finds more fast: take the quoted strings in each uncovered scenario's THEN and grep them in tests/Unit and tests/unit-js (most Today/portal copy lines are asserted verbatim in service tests). Then read the test against the Then. Not yet linked from that list: CertificateCopiesTest (Tom, missing 'Verloopt over 8 weken'), PupilListHeadingTest, ExamRegistrationLines (Youssef), GuardianSitePagesTest, PortalLabelTranslatorTest, HandInsOnTheHomeworkPageTest.
- NEXT: (1) more quoted-string matches as above; (2) the 67 reversed '- @e2e tests/...' spec lines; (3) lesson-note tenant_id; (4) perf and SIG not started.

## 2026-12-19T21:32:28Z rn-8 (opus)
- Goal 1: main 2bb3f941 green (35 success, 16 skipped). #3487, #3501, #3502 mergeable=clean.
- Goal 2: two commits on learniq#3502 (feature/cov-learniq-1219h, head pushed): 22 scenarios linked, uncovered 515 -> 493 on the gate report. AiTranslatedCatalogueTest gained the 'Status message is not listed' assertion (mutation-checked); LeaveToDecide pill mutation-checked.
- Checked and left unlinked (partial or drift): Tom's certificate 'Verloopt over 8 weken' (weeksUntilExpiry is OR-computed), Fatima reads Sami's absence reports (reasonKind label only on the action, not the list column), the menu names each child (test has a 'Mijn kinderen' group, spec says none), Meester Daan before 8.45 (card wording not asserted), compliance-audit untouched pack (golden says 'Entries verified: 0' with 3 events: likely a bug, see cx-6 note), rubric criterion weight (no weighting code in lib or a tested util), grading merge survivor (resolver tested, GradeEntry stamp not), payments menu, hand-in/draft flows and today's-hours (portaliq runtime: Playwright).
- NEXT: same quoted-string method has little left; the big lever is still the 67 reversed '- @e2e tests/e2e/...' spec lines (needs the stack, see cx-2 recipe) and the silent test.skip fixtures (course/cohort/programme required fields). Perf and SIG not started.

## 2026-12-19T22:23Z dd-6 (opus)
- Goal 1: main 2bb3f941 green per earlier runs. Open PRs into feature/test-coverage (#3487, #3496-#3502) all mergeable=clean at start.
- BUG FOUND AND FIXED: learniq#3503 (feature/fix-lesson-note-tenant-learniq-1219 -> main, non-draft): a teacher could not save any lesson note. LessonNote requires tenant_id and noteFor() never sent it, so OR answered 400 and the dialog said "Only the teachers of a lesson can add a note". noteFor() now sends the lesson's tenant, or callerTenant() for a planninq lesson. lesson-note.spec.ts fixture (cohort period/academicYear) fixed, it ran green on the local stack (it failed on the refused save before the fix). boardDialogsSubmit stub + lessonNotes unit test updated.
- Goal 2: 10 commits on learniq#3502 (feature/cov-learniq-1219h, head eb073f3c pushed): uncovered 493 -> 457 on the gate report. New tests: tests/unit-js/manifestFragmentPipeline.test.mjs (7 navigation scenarios, mutation-checked), tests/unit-js/appInfoSummary.test.mjs, structureProfile 'a learner and an admin reach the AI processing disclosure', and stronger PHPUnit asserts (SupportNeedsVocabulary one-sentence description, PrimarySchoolExampleSet curated seed, ExampleAccountProvisioner po/vo story accounts). Full tests/Unit green (9222); test:js-unit green except the 2 known lessonFileAsMaterial sandbox failures.
- e2e checked on the local stack: room-use and standby pass (no silent skip). Remaining test.skip specs skip for real environment reasons (filinq, vo example set, portal/PO_FLOW, integriq), not fixture bugs: credential-certificate-pdf, exam-sitting-overview, report-card-pdf, attendance-flag-handling 2 cases.
- Drift left unlinked (spec vs code): navigation 'The full structure is unchanged' (108 vs 119 entries), nextcloud-app 'BPV is for MBO' (spec: mbo+corporate; gates: mbo+never chose), component-registry eight shared components (retired), assessment 'One attempt unless retakes' (reason not_available vs attempts-used).
- Stack recipe (adds to cx-2's): disable firstrunwizard (`occ app:disable firstrunwizard`) or its modal blocks every UI e2e; NcSelect options have a split accessible name ("The next we ek as well"), pick them with getByRole('option').filter({ hasText }).
- NEXT: the 67 reversed '- @e2e tests/e2e/...' spec lines (need portaliq); compliance-rule-coverage draft/threshold/cycle scenarios need a service test; perf and SIG not started.
- 2026-12-19T22:25Z dd-6 addendum: #3502 head 4fac807a adds RegulationCoverageTest::testAStrictRuleTurnsAmberSooner (mutation-checked), uncovered 457 -> 456. TRAP: in a second worktree, `ln -s ~/learniq/vendor vendor` makes PHPUnit autoload lib/ from ~/learniq (composer's absolute baseDir), so a mutation of the worktree's lib/ is not seen; mutate in the clone the vendor was built in.

## 2026-12-19T23:15Z dd-8 (opus, lane perf-learniq)
- TRAP: the cloud setup script enables Xdebug (develop mode) for php-fpm too; refstack.sh now removes it from fpm/conf.d. Reference stack on NC 35 works from /opt/nextcloud-35: `cp -a /opt/nextcloud-35 /srv/nc` then `bash bin/refstack.sh /dev/null` (skips the tarball when /srv/nc/occ exists). OR from the latest release tarball (gh api releases/assets/<id> -H 'Accept: application/octet-stream'), no build needed. learniq: npm ci 15 s, build 55 s, rsync into /srv/nc/apps/learniq, `sudo -u www-data env PLAYWRIGHT_BASE_URL=http://localhost:8081 bash <clone>/tests/e2e/ci-seed.sh` from /srv/nc (2 min, seed full).
- Timed learniq#3504 (lazy registry) vs main WITHOUT Xdebug (the first pass had php-fpm loading Xdebug develop mode, ~250 ms per page, withdrawn): #3504 better or equal on every page by 20-60 ms; with it every page is within floor+150 in at least one round. First useful content still 360-580 ms.
- NEXT for perf: what runs before mount (main still 3.1 MB on #3504); profile with bin/perf/profile.js / tl.js on People.
