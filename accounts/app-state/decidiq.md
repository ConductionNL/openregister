# decidiq (app-decidiq lane)

## 2026-12-19 cx-2 (12:32Z-)

### Goal 1, main green
- Main CI (run 50485120414 on fa6dc2e9) was red only on `PHP Quality (psalm)`, plus `Quality Report` downstream of it: an UnusedMethod `writeFor` false positive. Psalm could not see that Nextcloud builds NotificationPreferenceController from routes.php, so the whole preference-update chain read as unused.
- decidiq#3095 (MERGED into main 14:14Z; CI green on a7c7ad1 after wrapping the exemption lines from 9b4619c): `@psalm-api` on NotificationPreferenceController and StepDownScheduleController drops 45 false-positive baseline entries. Also fixes the array-to-string warning in DelegationRequest::clears(). Psalm green in CI. Its Hydra Gates is red on gate-7/46/113, which are not from its files (both gates pass on the changed files locally); Hydra Gates is red on main too.
- decidiq#3069 (copyright headers) passes no-new-red, so the merge routine takes it.
- decidiq#3026 (chore/fleet-shared-deps-20261214) has many new reds (phpcs, PHPUnit pgsql matrix, Newman, check-branch, schema-l10n). The branch is 4 days stale; not touched.
- PATTERN: psalm reports private members as unused when the only caller chain starts at a routes.php controller. Fix: `@psalm-api` on that controller class, then `psalm --update-baseline` (removals only), never a new baseline entry. Same on UrgencyTriggerGuard (some listener chain), so a split there needs its entry point tagged first.
- Hydra Gates was red on main on 17 Dec (gate-4 composer-audit, gate-16 spec-coverage). Re-check after #3095 merges, because psalm used to skip it.

### Goal 2, coverage
- decidiq#3096 (MERGED into feature/test-coverage 13:15Z, merge commit 2c7346cc):
  - unit tests for 17 classes that had no direct test (incl. ConsultationCloseRun, ProcessTemplateChecks, ReadsRoomSystemObjects, AfterSaveSubscriptions, AbstractRenderLeafListener, PortalFieldSets); full phpunit green (6813 tests)
  - 88 backend scenarios marked `@e2e exclude ... proven by <test> (<method>) (phpunit)`, each THEN checked against the test, all named tests run green
  - e2e report: 1467 -> 1379 uncovered
- Method that works: match uncovered scenario titles to test method names, but only in test files that reference that spec (`/tmp` scripts, recipe below). Leave out any scenario whose THEN shows something on screen.
- Still without a direct test: MotionSubmissionService (covered through MotionService's tests). Interfaces under lib/Kernel/Contracts have no test by nature.
- Next for scenarios: the remaining backend ones have no test named after them. Either write PHPUnit tests per scenario (largest gaps: p4-integration 60, p3-citizen-participation 58, p4-collaboration 53, p2-meeting-management 48) or write Playwright tests for the UI ones.
- Recipe: `python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py . --mode report` gives the uncovered list. Then score word overlap (Jaccard >= 0.45) between each scenario title and the test methods in files containing `specs/<spec>/`. Read each THEN against the test's asserts.
- Note: gate-19 in diff mode lists every uncovered scenario of a touched spec file. Main's Hydra Gates is already red, so this adds no new red check.

### Goal 3, performance (not started)
- PERF-HANDOFF fleet lazy registry: decidiq src/registry.js still imports 132 SFCs eagerly. Recipe: lazyComponent(() => import(...), name), as in pipelinq#4543. Needs npm install, a build (decidiq's lean build once ran out of memory on 16 GB) and an A/B measurement.

### Goal 4, maintainability refactoring
- decidiq#3097 (MERGED into feature/refactoring 13:15Z, 94a3c022): StepDownScheduleDocument::html split into four steps (56 -> 14 lines, complexity 9 -> 3). Promote after #3095, which tags its controller for psalm.
- Largest PHP units now (lizard): MigrateLegacyTemplatesToDecisionTemplate::migrateSchema 71, ApprovalRouteConclusionAnnouncer::announceRun 62, UrgencyDeclarationService::declare 60, MigrateQuestionsToAgendaItems::migrateAll 60. Highest complexity: UrgencyTriggerGuard::mayTrigger 11 (a split was built and reverted: psalm flags the new private methods until its entry point is tagged).
- feature/refactoring is behind main and its psalm baseline is stale (174 errors locally), so check psalm in a worktree of main with your file copied in.

## 2026-12-19T13:36:36Z cx-8

### Goal 1, main green
- decidiq#3095 was red only on Hydra Gates (gate-7 no-admin-idor 6 methods, gate-46 spec-anchor 9 tags / 2 targets; the push run on main skips Hydra Gates, so main shows only psalm). Pushed 9b4619c6 onto feature/fix-main-green-decidiq-20261219: gate-46 = tests/Stubs/Kernel/Contracts/{NotificationPreferencesInterface,PreferenceAddress,PreferenceWrite}.php cited OpenRegister's notificatie-engine spec, now '@spec exclude' naming REQ-NRG-002/003; gate-7 = reason-bearing @no-admin-idor-exempt on AnnotationController::counts/destroyOwn (AnnotationService filters by the session uid: canRead per row, deleteOwn) and ApiController::index/show/create/update (OpenRegister ObjectService find/findAll/saveObject default _rbac=true, _multitenancy=true; verified in openregister main lib/Service/ObjectService.php). Both checkers clean locally (hydra-gates main). CI re-running; if Hydra Gates goes green, #3095 is ready (already non-draft).
- 2026-12-19T13:50:01Z cx-8: CI on 9b4619c6 turned phpcs red (exemption lines > 150 chars); a7c7ad1 (another worker, 13:43Z) wrapped them, identical to my local fix, so I dropped mine. Hydra Gates is SKIPPED on these pushes (it ran on the earlier head), so its result on a7c7ad1 still needs reading; gate-7 and gate-46 checkers are clean locally on hydra-gates main.

### Goal 2, coverage
- decidiq#3098 MERGED into feature/test-coverage (merge commit f3379b46): tests/Unit/Service/MotionSubmissionServiceTest.php, 9 tests; MotionSubmissionService was the last lib class (outside Migration/Contracts) with no direct test. Full PHPUnit 6824 OK (8 skipped); two mutations caught. So every lib class now has a direct test.
- Next: the uncovered backend scenarios without a named test (p4-integration 60, p3-citizen-participation 58, p4-collaboration 53, p2-meeting-management 48): write PHPUnit tests per scenario and mark @e2e exclude after running them.
- Sandbox: the composer-local route (no phpstan) works for decidiq, ~8 min with --prefer-source.

## 2026-12-19T14:26Z rc-7

### Goal 1, main green
- decidiq#3095 MERGED (all checks green incl. Hydra Gates on a7c7ad1). Main's psalm red is fixed by it; re-read the CI run on the new main head next run (Hydra Gates is skipped on push runs, so read a PR run for gates).

### Goal 2, coverage (uncovered 1379 -> 1339)
- decidiq#3099 MERGED into feature/test-coverage: MeetingPauseResumeAdjournTest, MeetingControllerLifecycleTest (stage endpoint had no controller test), PublicConsultationRegisterTest, ApprovalRouteProvenanceRegisterTest; 24 scenarios marked.
- Second batch on feature/cov-decidiq-rc7-1219b (PR into feature/test-coverage): TheLastTwoDutchNamesRegisterTest, GovernanceBodyProvenanceRegisterTest; the-last-two-dutch-names, governance-body-events (all 7), audit-trail-integrity (all 3), participation vote.
- Method: /tmp match script = Jaccard of scenario title vs test method names (+0.1 when the test file cites the spec), then read each THEN against the asserts. Exact-name matches whose THEN is a screen ("shows", "page says", "button") were left (embargo date passes, provider fails, termijnagenda note).
- Spec gaps (scenario describes code that does not exist; needs a spec fix or a build, not a test): p3 panels / deliberations / QR / PDF forms / citizen calendar / notification preferences endpoints; p3 budget allocation has no per-proposal allocatedAmount; budget-proposal has no public read rule; p4-collaboration person has no officialTitle/partyAffiliation; p2-meeting-management quorum shapes (AttendanceService.calculateQuorum) and OverdueActionItemsJob do not exist; approval-routes REQ-AR-004..007 describe the retired stage engine (now flow runs).
- Next: p2-minutes-and-decisions-core-t3 (43), p4-integration (58), p4-collaboration (53) need a per-scenario read; most THENs there are UI, so Playwright is the route for those.
- phpcs.xml covers lib/ only, so new tests are not phpcs-linted; full PHPUnit 6835+ green locally.
- 14:33Z rc-7, later batches, all MERGED into feature/test-coverage: #3100 (TheLastTwoDutchNamesRegisterTest, GovernanceBodyProvenanceRegisterTest; 16 scenarios), #3101 (OriControllerTest::testOriOrganizationsEndpointReturnsJsonLd + 7 ApiControllerReadTest-proven REST scenarios), #3102 (MotionCoauthoringScenariosTest + controller 403; 3 scenarios). Uncovered now 1328 (was 1379 at run start).
- Main CI green on 12d85fe9 (after #3095). Goal 1 done unless a new red lands.
- More spec gaps: p4-collaboration comments (no Comment schema or service; parentComment nowhere in lib), "Co-author cannot be added after submitted" (addCoauthor has no lifecycle check), ORI events organization_id filter absent. These want a spec-fix change, not tests.
- Remaining p4-integration backend candidates: REQ-ICAL/FILES/TALK/N8N/OAUTH describe integrations that mostly do not exist here; check before writing tests. Next owner: p2-minutes-and-decisions-core-t3 (43) and decision-management (19).

## 2026-12-19T15:16:28Z rc-6

### Goal 1: main green on 12d85fe9 (CI, Release, Container image all success).
### Goal 2, coverage (uncovered 1328 -> 1296)
- decidiq#3103 (branch feature/cov-decidiq-rc6-1219, into feature/test-coverage) OPEN, NOT MERGED: auto mode refused the merge call. Needs a merge (merge commit) by the next owner/coordinator. Full PHPUnit 6868 green.
- New register tests: DecisionRouteStageRegisterTest (11 decision-route scenarios), OrganisationGoalRegisterTest (10 goal scenarios), ConfigurableTypesRegisterTest (5), DecisionGoverningBodyRegisterTest (1). Marked urgency guard (2), derivation (1), gift threshold and quiet rappel (2) from existing tests.
- Spec gaps (spec text differs from the register, needs a spec fix, not a test): p2-minutes lifecycle (no submitted state, no defaults), currentStage is not materialised (see x-decidesk-currentStage-note), embargo spec names the retired slug geheimhouding-grond (seeds use confidentiality-ground) and an English lifecycle (imposed/ratified/dissolved vs opgelegd).
- Next: p3-citizen-participation (50), p4-collaboration (50), p4-integration (50), p2-meeting-management (44), approval-routes (21).

## 2026-12-19T16:15Z cx-5

### Goal 1: main green on 12d85fe9 (CI, Release, Container image success); unchanged.
### Goal 2, coverage (uncovered 1296 -> 1164)
- All pushed onto decidiq#3103's branch feature/cov-decidiq-rc6-1219 (one PR per run; #3103 still OPEN, non-draft, mergeable clean, into feature/test-coverage; needs the merge routine, I did not merge). Full PHPUnit 6917 OK locally.
- New tests: tests/Unit/Settings/{DelegationScenarios,GoverningDocumentScenarios,OneConsultationSchema,PersonAndMembership,ObjectionCommitteeScenarios,CorporateBodyScenarios,SupersededSchemasKept,SeedProfiles}RegisterTest.php, tests/Unit/Service/MeetingQuorumScenariosTest.php, tests/Unit/AppInfo/InfoXmlLicenceTest.php, plus testAnEmptyActListCoversNothing (DelegatedAuthorityCheckTest) and testFourViewsAllPointAtTheCopiedRound (MigrateConsultationsToOneSchemaTest). Mutations caught (empty acts, subjectType enum, lapsed back edge, hardDelete).
- Marked as proven by EXISTING tests after reading each THEN: signature-and-outcome-authorization (all 16), records-management-archiving (12), seed-profiles (7 controller/service), objection-advisory-committee API ones, ori-api (CORS, votes), meeting-broadcast, preferential-ballot, vote-casting, urgent, leaf-integrations (4), the fold migrations (Rows survive ...).
- Method that found most: fuzzy match of scenario titles to test names (scratch script: Jaccard on camelCase-split method names, +0.1 when the file cites the spec), then read THEN vs asserts. Also: grep test files for the literal scenario title (docblocks often say 'Scenario "..."').
- Skipped on purpose (THEN is a screen or the spec differs from code): meeting-quorum fixed:N/percentage: string form not implemented (BodyQuorum reads body.quorum count; tested S1/S2/S4 through that) and REQ-MQR-002/003 HTTP 409 bodies; meeting-workflow HTTP codes (service returns refusals, controller codes differ from spec); governing-documents 'Version timeline'/'Cited-by' pages; interests-and-integrity uses retired Dutch names (spec gap); seed-profiles 'Loading twice adds nothing' (OR's slug upsert, not in decidiq).
- Next: decision-management (15, mostly UI), p2/p3/p4 (rc-7: mostly spec gaps or UI -> Playwright), approval-routes (retired stage engine), app-navigation (23, UI).
- 2026-12-19T16:24:37Z cx-5 run end: uncovered 1296 -> 1121, 33 commits on feature/cov-decidiq-rc6-1219 (decidiq#3103, non-draft, into feature/test-coverage; full PHPUnit 6927 OK). Later additions: conflict-of-interest-authorization (8, two new guard tests), PlainWordsVocabulariesRegisterTest, the two agenda-item folds, retired rooster/VvE schemas, written-round open, voting-group rounds, vote-casting, proxy revoke, rejected amendment (new VotingRoundCloser test).
- Borderline marks to re-read if a reviewer objects (THEN has a screen half that reads the stored field): records 'Permanent-retention ... routes to transfer' (dashboard counter), 'Unconfigured e-depot degrades honestly' (UI text), meeting-broadcast 'The clerk releases the reviewed subtitles' (portal row), voting-group 'Chair selects the Commissie AZ preset' (cast refusal by the existing guard).
- More spec gaps found: meeting-core (CalDAV-era API), decidesk-manifest-v1 (manifest is 2.1.0 with 36 pages), approval-route-events (retired DecisionStage engine), configurable-types allowedHoldTypes not enforced anywhere, proxy-voting cap (code: 2 by default, spec: 1), motion-forwarding lifecycles (spec submitted/debating, code proposed).

## 2026-12-19T17:2xZ rn-6
- Goal 1: main green on 12d85fe9; no conflicting PRs (#3103 clean, still open, non-draft, into feature/test-coverage).
- Goal 2: pushed 4e2c2d1 onto #3103's branch: 4 action-item-board-via-deck-leaf scenarios (Migration is idempotent, Re-run creates no duplicates, Archive only after VTODO confirmed, Delegation reassigns the VTODO) marked proven by ActionItemMigrationServiceTest (9 green, mutation on the skip-if-marked line caught). Left unmarked: 'Legacy Task projected and archived' and 'Legacy task becomes the user's VTODO' (deck card / projection half is a screen).
- Embargo specs: no tests named after the uncovered scenarios (overdue flag, opheffing never publishes, publish refused); need new PHPUnit tests.
- Sandbox: composer-local route took ~5 min.

## 2026-12-19T18:14:20Z cx-5
- Goal 1: main green on 12d85fe9 (CI, Release, Container image success); no conflicting PRs. Unchanged.
- Goal 2: uncovered 1117 -> 1068 (49 scenarios), four commits pushed onto decidiq#3103's branch feature/cov-decidiq-rc6-1219 (still OPEN, non-draft, mergeable clean, into feature/test-coverage; not merged by me). Full PHPUnit 6929 OK locally.
- New: tests/Unit/Settings/PushNotificationRulesRegisterTest.php (7 decidiq-push-notifications scenarios); two VotingServiceTallyMatrixTest rows with the motion-status-management spec figures (25/20/5, 24/12/0). Mutations caught: two-thirds boundary (VotingResultCalculator.php:392 is the live copy, :248 is not reached by computeResult), declining-first order, voteRequested condition, web-push channel, two-option floor.
- Marked from existing tests after reading THEN vs asserts: embargo lapse/postponed/date-passes, urgency fail-closed + notice floor, tied round, participation-and-engagement-authorization (7), example-set-cards (6), questions-as-agenda-items migration + example-set guards (5), governance-bodies (90-day reminder, profile refusal), ORI dangling ref, guest refusal, theme refresh, agenda-change event, agenda copy, ranked-ballot refusals, inverted urgency bounds, malformed PDF scan, rejected motion folder, BOB phase repair, active-participant notices.
- Borderline marks (re-read if a reviewer objects): embargo 'The item was postponed' (deadline overdue display is UI), agenda-publication 'Notification sent to all active participants' (test uses 2 of 3, spec 5 of 6).
- Left on purpose (spec drift or UI): vote-review-and-recount (no recount endpoint exists), real-time-ballot-distribution (no distribution/remind endpoints), proxy cap (code 2, spec 1), push 'Existing decision rules' (spec names outcomeEmitted; register has outcomeDecided/Enacted/Withdrawn), motion close lifecycle (code decided+outcome, spec adopted), p2-minutes-t3 HTTP codes/messages, first-time-setup 'unknown dataset' already names a Playwright spec but the gate still counts it uncovered (check that spec's tag).
- Next: p3/p4 are spec gaps or UI; app-navigation/global-search/decision-management are UI -> Playwright stack. Server-side leftovers are few; Goal 3 (performance) and Goal 4 not started for decidiq.

## 2026-12-19T18:55:05Z cx-1
- PRs: decidiq#3069 (fix-main-green copyright headers) was CONFLICTING: merged main in (258a5bc4; 4 conflicts were main's newer docblock wording in 3 test stubs and NotificationPreferenceController, took main's), Annotation/Api controller tests and the sfcScript vitest green; now mergeable. #3103 clean.
- Goal 1: main green (21 success, 9 skipped check runs).
- Goal 2: 4 commits pushed onto #3103's branch feature/cov-decidiq-rc6-1219 (head 541d9b93): 15 mcp-tools scenarios marked/proven (11 from existing DecidiqToolProviderTest/McpSourceFormatterTest asserts, plus 2 new tests: testStartMeetingWithoutMeetingUuidNamesTheMissingField, testStartMeetingDelegatesAndWritesNothingItself; mutations caught on unknown_tool code, missing-field message, transition call). tests/Unit/Mcp 89 OK.
- Left in mcp-tools: 'getMeetingDetails sources include sub-objects' (test uses 1/1/1, spec 3/1/2), 'Valid UUID ... not_found' (message 'Meeting not found.' not asserted), 'Admin can start any meeting' (transition stubbed, not expected once), 'Service alias resolves' (needs container), 'composer entry' check, 'Test suite covers every tool id', 'check:strict is clean'. Each wants a small new test.
- Goal 3: PERF-HANDOFF static CnObjectSidebar item: decidiq is already lazy (src/App.vue defineAsyncComponent).
- Trap: a quick scenario lister that looks only 2 lines under the heading misses '- @e2e exclude' lines further down; use the repo's own coverage scripts.

## 2026-12-19T19:37:06Z cx-7
- PRs: no CONFLICTING PRs (#3069 blocked = waits on checks/merge, not conflicts; #3103 clean).
- Goal 1: main green (37 success, 16 skipped check runs).
- Goal 2: 43 scenarios covered, 11 commits pushed onto decidiq#3103's branch feature/cov-decidiq-rc6-1219 (head d03ee71, non-draft, into feature/test-coverage; I did not merge). Full PHPUnit 6943 OK locally (8 skipped).
- New tests: DecidiqToolProviderTest +3 (admin start through one transition, 'Meeting not found.', 7 sources for 3+1+2 sub-objects); tests/Unit/Settings/PlannedAgendaLifecycleRegisterTest.php (period pattern, shift>realise walk, terminal final); WorksCouncilConsultationRegisterTest +2 (full statutory walk, terminal final). Mutations caught on each.
- Marked from existing tests (THEN read vs asserts): embargo end-date-before-start + opheffing; mcp 'suite covers every tool id'; termijnagenda portfolio holder + lapse reason; governing-documents x6 (required fields, amendment/constitutive/unique/sealed/historical); urgent declaration x3 + expedited bounds; broadcast going live / test result / no captions; formalities; voting permissions x2; attendance; substitute; minutes sent; reminder; appointment posts/candidates; onboarding mandatory step; empty voting record; agenda invitation; leaf listener; works-council no-renderer fallback; committee meeting defaults.
- Borderline (THEN has a widget half that reads the stored field): broadcast 'records what the test showed', 'service without live captions'; attendance 'clerk records apologies'; 'substitute votes'; committee meeting defaults.
- Method: python scan for scenarios without @e2e, then grep test files for the literal scenario title (lowercase); about 50 hits, a third had a screen-only THEN and were left.
- Left on purpose: mcp 'Service alias resolves' is a spec gap (provider registers via RegisterMcpToolProvidersEvent; DomainServiceRegistrarTest pins that no alias exists); embargo publish refusal naming the ground citation is not implemented (spec gap); termijnagenda overdue is computed client-side (Playwright); works-council 'Formal advies document' says markdown AND pdf, code stores one of them (spec gap); approval-routes four-step 'outcomes per node' not asserted (small new test wanted).
- 2026-12-19T19:37:39Z cx-7 (same run): +1 new test ApprovalRouteFlowCompilerTest::testEachOfTheFourNodesListsTheOutcomesItsStepAllows, 'a four-step route compiles' marked. Total this run: 44 scenarios, 12 commits, #3103 head aa8a28d. Next: Goal 2 leftovers are mostly screen THENs (Playwright stack) or spec gaps listed above; Goal 3 (performance) and Goal 4 still open for decidiq.

## 2026-12-19T20:31:41Z rn-6
- Goal 1: main green on 12d85fe9 (37 success, 16 skipped); no conflicting PRs (#3103 clean).
- Goal 2: uncovered 1068 -> 1063 (gate-19 on the PR branch). Two commits on #3103's branch feature/cov-decidiq-rc6-1219 (head 723a5e5, non-draft, I did not merge): new tests/Unit/Settings/ActionItemProjectionRegisterTest.php (projection readOnly + caldav-vtodo binding) and OutcomeCallbackRegisterTest.php (decided/enacted/withdrawn webhook rules post to outcomeCallbackUrl); marked 3 action-item scenarios and 2 hub callback scenarios. Mutations caught on both. Full PHPUnit 6942 OK.
- Remaining server-side candidates checked and dropped as spec drift: p2-meeting-management quorum (spec names AttendanceService.calculateQuorum, no such class), speaker timer (no isOvertime anywhere in lib), minutes lifecycle defaults (no submitted state), notification preferences (spec says IAppConfig panel). No lib class lacks a test mention by name.
- Goal 3: decidiq#3104 (DRAFT, into feature/performance, branch feature/perf-lazy-registry-decidiq-rn6): registry.js 132 imports -> lazyComponent. Production build entry js/decidiq-main.js 6,059,795 -> 3,293,610 B. vitest 3463 green. Needs a browser smoke test on a build before it is made ready (meeting detail, live meeting, dashboard).
- Goal 4 (SIG) not started.
- Sandbox: composer-local route is 15+ min cold (git mirrors) but warm second run was 1 min; do not rm ~/.cache/composer. npm ci 16 s, webpack build 1 min, vitest 22 s.

## 2026-12-19T21:xxZ rn-3
- Goal 1: main green on 12d85fe9; no conflicting PRs. Goal 2/3 untouched this run (leftovers are screen THENs; perf draft #3104 still needs a browser smoke).
- Goal 4 (SIG): decidiq#3105 (non-draft, into feature/refactoring): MotionAmendmentService getAmendmentsForMotion + setAmendmentVotingOrder, ApprovalRouteCommandService::recordOnRun (CCN 18 -> 3, helpers 8 and 9). Full unit suite 6756 green. StepDown html and Participation publishEvaluationResults were already split by someone else on feature/refactoring (#3097).
- Later pushes on #3105: PortalCreateOpenParentGuardListener::evaluate (12->9), OpenRegisterApprovalFlowGateway::waitingWithoutTask (11->7), ApiController::dateRange (11->9), MotionAdviceGuard::refusal (11->9). Unit suite 6756 green.
- Next SIG units (CCN 10-12): PortalCreateOpenParentGuardListener::evaluate, OpenRegisterApprovalFlowGateway::waitingWithoutTask, MotionAdviceGuard::refusal, ApiController::dateRange/show, StepDownSchedule::lines. Sandbox: composer-local install took ~12 min cold.

## 2026-12-19T21:33Z cx-8
- Goal 1: main green on 12d85fe9 (CI, Release, Container image success); no CONFLICTING PRs (#3105, #3103 clean; #3069 blocked on checks only).
- Goal 4 (SIG): 10 commits pushed onto decidiq#3105's branch feature/sig-units-decidiq-rn3-1219 (head 2026369a, non-draft, into feature/refactoring; I did not merge). gate-122 ratchet: 0 findings on every changed unit. Full unit suite 6760 OK (+4 NextOpenMeetingTest).
  - Split: MoveAgendaItemStatusToPhase::phaseToMove, SubjectClearanceService::liveStageOf, ExpeditedRoundService::decisiveStage, PublicationStaffGuard::resolveMeetingId, ParticipantResolver::resolveGovernanceBodyId, SubmissionDeadlineListener::extractReference, ParallelSessionListener::outsideEvening, ApiController::show, UrgencyTriggerGuard::mayTrigger, ApprovalRouteConclusionAnnouncer::announceRun (62 NLOC -> 7 small units), ConflictOfInterestService::persistDeclaration + recordAction.
  - The two duplicate nextMeeting loops (ConfidentialityRatifier, ConfidentialityLiftBySweep) now share new lib/Service/NextOpenMeeting (+ test, mutations caught).
  - psalm: tagged UrgentProcedureController, PublicationStaffGuard, ConflictOfInterestService with @psalm-api (the routes.php / interface entry-point pattern) and pruned ONLY the baseline blocks of files that tagging made stale (psalm --update-baseline, then kept the old blocks for every other file). Error list vs the branch base: strictly fewer, no new non-baseline error. Tagging PublicationController instead surfaced a real PossiblyUnusedReturnValue (AccessibilityOverrideLog::record), so tag the guard, not that controller.
  - feature/refactoring's own psalm has ~178 stale-baseline errors (behind main); compare error lists against a worktree of the base, never the raw count.
- 2026-12-19T21:57:28Z cx-8 (same run, later): 33 commits in total on #3105's branch (head 1c65506a; 26 files, 90 changed units, gate-122 ratchet 0 findings vs 03ce5823). Also split: RegulatorExportService::collect, BoardEvaluationScoreService::closeCycle, VotingRoundOpener::openVotingRound, UrgencyDeclarationService::declare, ProxyVoteService::transition, MotionForwardingService::forward, DecisionIntegrationService::createDecision + registerOutcomeCallback, AdvisoryVoteService::applyAdvisoryTally, AppointmentMemberships::materialize, SeedProfileService::install. Each touched service tagged @psalm-api with its now-stale baseline blocks pruned (psalm error list vs base: strictly fewer). One @psalm-suppress PossiblyUnusedReturnValue on UrgentSeedImport::run (tests read the result). Full unit suite 6760 OK.
  - Tooling recipe (scratch): psalm error list of a base worktree (vendor symlinked) sorted without line numbers, diff vs the branch; prune only files whose new lines are UnusedBaselineEntry.
  - Pre-existing phpcs error left: ProxyVoteService.php:358 line length is an l10n key (cannot split without changing the key).
  - Next SIG units (inherited findings, NLOC > 15): MotionLifecycleTransitioner::transition (5 params), StepDownSchedule::lines (6 params), the Migration/* migrateAll/migrateSchema units, ApprovalRouteController::instantiate, OpenApprovalGuard::stepsFromRunTasks, BudgetVotingService::submitProposal.

## 2026-12-19T22:23:54Z dd-7 (perf-decidiq lane)
- Goal 3: smoke-tested decidiq#3104 (lazy registry) on NC35 + OR 2.2.0-dev: 29 manifest routes, same text as main, no new errors; ref-stack A/B neutral in time, bytes -15..-33%. PR body updated; READY line in queue (still a draft until the laptop flips it).
- Other decidiq perf items in PERF-HANDOFF: en.js identity drop (done #2448), CnObjectSidebar async (already in src/App.vue), integration-init already lean. No open decidiq perf item left after #3104 merges.
- Sandbox recipe that worked fast: OR from its GitHub release tarball (no composer), decidiq has no composer runtime deps; refstack.sh with a tar of /opt/nextcloud-35 took ~1 min.

## 2026-12-19T22:5xZ cx-2
- Goal 1: main green on 12d85fe9; no CONFLICTING PRs (#3105, #3103 clean; others blocked on checks only).
- Goal 4 (SIG): 15 commits pushed onto decidiq#3105's branch feature/sig-units-decidiq-rn3-1219 (head 3a611dd, non-draft, into feature/refactoring; I did not merge). gate-122 ratchet vs 1c65506: 0 findings over 35 changed units. Full unit suite 6761 OK (+1 evaluation-summary defaults test, mutation caught).
  - Duplication: new trait lib/Migration/CopiesRenamedRows (uses ReadsLegacyRows) now holds the copy loop MigrateCommitments, MigrateConfidentialityRecords and MigratePlanningCycles each carried (-458 lines); log words come from COPY_SUBJECT / COPY_ROW constants.
  - Split: OpenApprovalGuard::stepsFromRunTasks (CCN 26), StepDownSchedule::lines, PublicMeetingRecords::meeting/decision/published, DecisionLifecycleService::emitConclusionIfDelegated (now DecisionConcludedEvent::fromEnvelope), ParticipationPublicationService::publishEvaluationResults, OriExportMapper::vote/readVote, DecidiqCommitteeStepNode::place, SubjectClearanceService::clearanceFor.
  - psalm: @psalm-api (with reason) on OriExportMapper, ParticipationPublicationService, PublicMeetingRecords, StepDownSchedule; pruned only those files' stale baseline blocks (+BudgetVotingService, freed by the same tag). Error list vs base 158 -> 151, none new.
  - phpmd: one @SuppressWarnings(PHPMD.StaticAccess) for the event's named constructor; no other new phpmd finding on touched files.
  - Next units (CCN 15-16): ApprovalRouteCommandService::assertMayComplete, DecisionIntegrationService::getOutcomeEnvelope, GoverningDocumentConsolidationService::publicPayload, MotionLinkResolver::readMeetingLink, PublicationDigestSchedule::matching. Next dup clusters: Migration constructor/getName boilerplate (MigrateTheLastTwoDutchNames family), MinutesCorrectionController/VotingRecordController (43 lines), ProxyDelegationService/VotingRoundCloser (38).
  - Sandbox: composer-local route took ~10 min cold here; sig report ~1 min.
- 2026-12-19T23:10Z cx-2 (same run, later): 33 commits in total on #3105's branch (head bfcecc6; 25 lib files, 86 changed units, gate-122 ratchet 0 findings vs 1c65506). Full unit suite 6761 OK. psalm error list vs base 158 -> 149, none new; phpcs clean on lib; no new phpmd finding.
  - Also split: MotionLinkResolver::readMeetingLink, DecisionIntegrationService::getOutcomeEnvelope, PublicationDigestSchedule::matching, GoverningDocumentConsolidationService::publicPayload, ApprovalRouteCommandService::assertMayComplete, RegulatorExportRenderer::summariseRow (now a ROW_SUMMARIES table), SyncConflictService::record, ApprovalRouteRefusals::ofStep, DecisionListService::decisions, SpeakingRequestService::register, DecidiqSearchProvider::buildEntry, BoardEvaluationScoreService::computeDimensionScores, DecidiqRequestDecisionNode::subjectOf, OndermandaatGuardService::assertAllowed, PublicationPayloadService::buildAgendaPayload, UrgentRatificationService::appendRatification.
  - New shared trait lib/Support/PicksFirstSet (first set key of a list; replaces `??` chains) used by SubjectClearanceService and GoverningDocumentConsolidationService. A static helper class was tried first and dropped: phpmd StaticAccess fires on every call.
  - More @psalm-api tags (with reason): MotionLinkResolver, GoverningDocumentConsolidationService, SyncConflictService, SpeakingRequestService; their stale baseline blocks pruned (+SpeakingSlots, freed by the same tag).
  - Next units (CCN 13-14): OpenRegisterApprovalFlowGateway::waitingStepsOfRun, VotingRecordService::row (4 params), VotingRoundPreflight::tiedOptionsOf, TranscriptRetentionJob::resolveBodyPolicy, DocumentTypeFieldsGuardListener::duplicateOf. Many private referenceId() copies across lib/Listener/* are a duplication candidate (one trait).
  - Recipe that worked: psalm on a worktree of the base (vendor symlinked) once, then compare sorted error lists without line numbers after every batch; `psalm --update-baseline` into a copy and splice only the touched files' blocks.

## 2026-12-19T23:53:10Z dd-4
- Goal 1: main CI on 83dae58 was queued at start (previous 12d85fe9 green); no CONFLICTING PRs (#3105/#3104/#3103/#3107 clean; #3069/#3068/#3026 mergeable unknown at the time).
- Goal 4 (SIG): 14 commits pushed onto decidiq#3105's branch feature/sig-units-decidiq-rn3-1219 (head 60ffe77, non-draft, into feature/refactoring; I did not merge). gate-122 ratchet vs bfcecc6: 0 findings over 40 changed units. Full unit suite 6769 OK. psalm error list vs base 149 -> 126, none new. phpcs clean; phpmd no new finding (ProofPackageService ExcessiveClassComplexity was already over on base, 62 -> 66).
  - Split: StepDownScheduleExport::export, RegulatorExportService::generate, ProofPackageService::renderMarkdown, BudgetVotingService::submitProposal, BroadcastCaptionService::release, MotionService::requestCoSignature, VotingDeadlineReminderService::remindRound, DecisionWithdrawalService::withdraw, LiveDecisionService::recordDecision, BoardEvaluationResponseService::submitResponse, ApprovalRouteRequestedListener::handleAdhoc, DossierCategory::set.
  - @psalm-api (with reason) on BoardEvaluationResponseService, BroadcastCaptionService, BudgetVotingService, DecisionWithdrawalService, LiveDecisionService, MotionService, DossierCategory, StepDownScheduleExport, DossierRefusedException; stale baseline blocks pruned for those plus the files the tags freed.
  - Dropped on purpose: ApiController::index and DecisionLifecycleService::getAvailableTransitions splits push those classes from WMC 55 to 56 (new phpmd ExcessiveClassComplexity). Split them only together with a CCN reduction elsewhere in the class.
  - Mutation: BudgetVoting amount check and ApprovalRoute open-run check caught; ProofPackage markdown section text is not asserted by any test (small test wanted).
  - Note: lizard via the gate's cache (PYTHONPATH=/root/.cache/hydra-gates/tools/lizard-1.24.3 python3 -m lizard lib --csv) gives the per-unit list; the report JSON has no unit list.
  - Next units (NLOC 40+): BoardBookService::compile, ParticipationPublicationService::publishSummary, TranscriptRetentionJob::enforceForTranscript, DecidiqRequestDecisionNode::raise, MotionLifecycleTransitioner::transition, the Migration/* migrateAll units.
