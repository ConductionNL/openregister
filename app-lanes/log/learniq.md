# learniq app lane log
- 2026-12-05T08:59:51Z run 1 started; scope: every open change (credentials-certificate-pdf, notices-name-their-sender-and-link-their-action, own-conformance-record-passes-wcag-aa, wilgenboom-story-data)
PHASE 1 BUILD
- 2026-12-05T09:16:52Z START notices-name-their-sender-and-link-their-action branch app-lane/learniq/notices-name-their-sender-and-link-their-action
- 2026-12-05T09:21:05Z MERGED learniq#3116 notices-name-their-sender-and-link-their-action T3 T4 T5 (T6 live check waits for TESTING)
- 2026-12-05T09:21:05Z credentials-certificate-pdf: 1.2 and 5.2 wait for a stable release after 1.1 (latest stable v0.3.11, 8 Oct; only unstable pre-releases since), left open
- 2026-12-05T09:21:05Z wilgenboom-story-data T3: block declaration in ParentSitePages/ParentRecordPage plus a portaliq card line (lane FIX-L), taking it in this run
- 2026-12-05T09:22:15Z MERGED learniq#3117 wilgenboom-story-data T3 marked BLOCKED (needs portaliq next-lesson in childStatus)
- 2026-12-05T09:22:15Z own-conformance-record-passes-wcag-aa: 1.2 needs the human judgement pass (focus order vs visual order, 1.4.11 states, charts); 2.1/3.1/3.2/4.1 follow from it; left open
PHASE 2 BOARD COMPARISON
- 2026-12-05T09:40:51Z MERGED learniq#3118 notices T6 live (warmtepompacademie Berichten rendered on NC 34 + OR main + portaliq dev); board comparison: data matches board, layout difference is portaliq's
PHASE 3 TESTING
- 2026-12-05T09:50:08Z MERGED learniq#3119 (phpmd: registerReadableCopies back under 100 lines after #3116)
- 2026-12-05T09:50:08Z TESTING: npm run lint 0 errors (13 pre-existing warnings); composer check:strict red on pre-existing debt only (psalm 1305, phpstan 1 in ExampleSetOrganisation, phpcs/phpmd in other files, he.json float drift in HigherEducationExampleSetTest); no e2e spec added or touched
PHASE 4 ARCHIVE
- 2026-12-05T09:50:08Z MERGED learniq#3120 archived notices-name-their-sender-and-link-their-action. Left open with blockers in tasks.md and COORDINATOR-QUEUE: credentials-certificate-pdf (stable release), own-conformance-record-passes-wcag-aa (human WCAG pass), wilgenboom-story-data T3 (portaliq next-lesson status)
DONE
- 2026-12-05T09:59:49Z OVERFLOW run start
- 2026-12-05T09:59:49Z START OVERFLOW openregister/platform-search-provider 2.1 (dossiq claims landed: dossiq#8224 #8227) branch app-lane/learniq/platform-search-provider
- 2026-12-05T13:57:49Z OVERFLOW run start
- 2026-12-05T13:57:49Z OVERFLOW openregister/platform-search-provider superseded: or-12 built 2.1 and archived it (openregister#12013); branch app-lane/learniq/platform-search-provider left unmerged; its lease (earlier session) expired 13:59Z
- 2026-12-05T13:58:40Z START OVERFLOW dossiq/kvk-designed-confirmation-letter (all tasks ticked; ARCHIVE only) branch app-lane/learniq/kvk-designed-confirmation-letter
- 2026-12-05T13:58:55Z DROPPED OVERFLOW dossiq/kvk-designed-confirmation-letter: lease lost to session-20261205T135828-33ac0e48 (taken 13:58:34Z), nothing built
- 2026-12-05T13:59:48Z START OVERFLOW openregister/or-main-red (coordinator 10:07Z: fix main's inherited unit reds per cause, one PR each; blocks every OR V.3) branches app-lane/learniq/or-main-red-<cause>
- 2026-12-05T14:24:44Z PR openregister#12092 or-main-red Flow goldens (6 reds), merge refused, MERGE PLEASE queued
- 2026-12-05T14:26:08Z PR openregister#12096 or-main-red store-route alias (2 reds), MERGE PLEASE queued
- 2026-12-05T14:35:45Z PR openregister#12114 or-main-red bindings (5 reds), MERGE PLEASE queued. or-main-red PRs: #12092 #12096 #12108 #12114 cover 16 of the unit reds; ComponentDependencyRules (41 edges) left to feature owners (NOTE)
- 2026-12-05T14:37:44Z PR openregister#12119 or-main-red DateTimeNormalizer goldens (3 reds), MERGE PLEASE queued; full unit suite running on main + the five PRs combined (local only)
- 2026-12-05T14:59:04Z PR openregister#12142 or-main-red (11 reds: listener order, move-done, booted-NC parsing/mocks), MERGE PLEASE queued. Six or-main-red PRs open: #12092 #12096 #12108 #12114 #12119 #12142 (35 reds); lease or-main-red kept for the next run to land/follow up
- 2026-12-05T14:59:44Z OVERFLOW run end: lease or-main-red released (supersedes 'kept' above) so any lane can land or follow up the six PRs; all branches pushed; nothing else held
- 2026-12-05T14:59:27Z OVERFLOW run start (dossiq unheld changes all release/live-gated; or-main-red: six PRs await MERGE PLEASE, my merge call refused again)
- 2026-12-05T15:02:45Z START OVERFLOW openregister/tables-bulk-jobs-and-file-search 1.1 = nextcloud-vue index-bulk-edit-and-transitions (0/14 built, unheld) branch app-lane/learniq/index-bulk-edit-and-transitions-nextcloud-vue (lease xrepo-nextcloud-vue-index-bulk-edit-and-transitions)
- 2026-12-05T15:29:21Z MERGED OVERFLOW nextcloud-vue#2877 index-bulk-edit-and-transitions (all 14 tasks, archived, 5 requirements synced into index-page): useBulkJob, CnBulkEditDialog (Change a field / Run a step as one previewed openregister:set-properties / openregister:transition job), CnIndexPage bulkEdit + bulkTransitions + Select all N matching (query selection), CnBulkJobProgress rowHref, manifest 2.230.0. Verified: jest new specs + CnIndexPage/CnActionsBar/CnBulk suites 1356 green, a11y 2, Playwright index-bulk-edit 1 passed, eslint 0 errors, check:jsdoc green. Full jest: 3 reds pre-existing on development (manifest.d.ts connectors, CnSharedWithMeWidget export + libraryWidgetKeys). Unblocks openregister tables-bulk-jobs-and-file-search 1.1/2.1-2.3 once the next -dev.N is published
- 2026-12-05T15:30:03Z START OVERFLOW openregister/tables-bulk-jobs-and-file-search 1.1/2.1-2.3/3.x (nc-vue half merged as #2877) branch app-lane/learniq/tables-bulk-jobs-and-file-search (lease overflow-openregister-tables-bulk-jobs-and-file-search)
- 2026-12-05T15:33:14Z MERGED OVERFLOW nextcloud-vue#2878 listQuery: a host-managed CnIndexPage (OR Tables page) offers Select all N matching from its own list request (11 + 1196 CnIndexPage tests green)
- 2026-12-05T15:51:31Z MERGED OVERFLOW nextcloud-vue#2880 (bulk catalogue read when bulkEdit arrives after mount; found live on the OR Tables page). OR branch app-lane/learniq/tables-bulk-jobs-and-file-search pushed (2.1 wiring + tableBulkEdit helpers + tests/e2e/ci/tables-bulk-jobs.spec.ts); live e2e running on NC34+PG16 with a local nc-vue pack
- 2026-12-05T15:57:31Z OVERFLOW run start (tables-bulk-jobs-and-file-search lease held by the previous run, active 15:51Z; not taken over)
- 2026-12-05T15:59:06Z START OVERFLOW portaliq/mijn-kvk-footer (task 4 phpunit ExampleSitePortalBindingTest, then archive) branch app-lane/learniq/mijn-kvk-footer (lease overflow-portaliq-mijn-kvk-footer)
- 2026-12-05T16:09:45Z PR portaliq#3651 OVERFLOW portaliq/mijn-kvk-footer archived (task 4 phpunit 8/8 green), merge refused, MERGE PLEASE queued
- 2026-12-05T16:10:15Z OVERFLOW run end: portaliq#3651 (archive mijn-kvk-footer) waits on MERGE PLEASE; lease released. Surveyed and left: dossiq (all leased or drain/live-gated), OR or-12..or-08 tails (leased or blocked per tasks.md; a-file-text-read 3.1 already in .github#1022/#1026), integriq-2 unbuilt changes (all external: WooCommerce shop, Haal Centraal/KvK creds, ORS key, Digipoort cert), pipelinq (kvk-demo host), launchpad (held by done-launchpad), portaliq instance-loopback T5 (:8090). learniq credentials-certificate-pdf still has no stable release (latest v0.3.37-unstable). tables-bulk-jobs-and-file-search stays with the previous run's lease (to 19:29Z). Nothing held.
- 2026-12-05T16:13:27Z PR OVERFLOW openregister#12202 tables-bulk-jobs-and-file-search 1.1/2.1/3.1 + 2.3 evidence (Tables page: Change a field + Select all N matching via nc-vue 2.312.0-dev.21; live e2e tables-bulk-jobs 2/2 on NC34+PG16; jest src/views/search 97). Merge refused here, MERGE PLEASE queued. Left open in tasks.md: 2.2 export-as-job (needs export-profile picker, library follow-up), 2.3 export half, 3.2/3.3. Lease released.
- 2026-12-05T18:57:19Z OVERFLOW run start
- 2026-12-05T18:59:38Z START OVERFLOW openregister/or-main-red: refresh my six open PRs (#12092 #12096 #12108 #12114 #12119 #12142) on main, re-verify, merge (lease overflow-openregister-or-main-red). Survey: every unleased change in dossiq, OR (or-12..or-02 + whole-base-import), integriq, pipelinq, portaliq, learniq is blocked externally or leased
- 2026-12-05T19:01:36Z or-main-red follow-up: openregister#12096 and #12114 closed as superseded by #12121 (same fixes landed on main); #12092 #12108 #12119 #12142 still open in the coordinator's MERGE PLEASE queue (main merged into #12108/#12142 by another lane)
- 2026-12-05T19:01:48Z CLOSED openregister#12202 by coordinator as superseded: main carries the same Tables-page Change a field / Select all matching via #12231 (bfe54bf9858), export as job via #12361. Nothing further from this lane on tables-bulk-jobs.
- 2026-12-05T19:03:47Z or-main-red follow-up 2: openregister#12092 (superseded by #12121) and #12119 (superseded by #12291) closed as obsolete; only #12108 and #12142 remain open in the MERGE PLEASE queue
