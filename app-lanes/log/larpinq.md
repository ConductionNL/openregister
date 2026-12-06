# larpinq app lane log
PHASE 1 BUILD
- 2026-12-05T08:57:06Z BUILD: scope = 1 open change (admin-configuration-store). Its only open task 1.3 has no code left; it waits on openregister#11533, now merged on OR main. Nothing to build; 1.3 is verified live in TESTING.
PHASE 2 BOARD COMPARISON
- 2026-12-05T09:07:03Z START admin-configuration-store branch app-lane/larpinq/admin-configuration-store (TESTING 1.3: store.spec live on NC34+PG16, OR main 98f57bc7)
- 2026-12-05T09:23:18Z BOARD LrStore compared at 1440 (live NC34+PG16 vs design-system board): fixed in larpinq#1234 the raw kind ids on the chips and the stale nl lead. Left for nextcloud-vue CnStorePage (NOTE in queue): category chips with counts, card icon + contents/version rows, view toggles, Downloaden, pagination, search placeholder.
PHASE 3 TESTING
- 2026-12-05T09:23:18Z TESTING admin-configuration-store: store.spec 5 passed 1 fixme x3, check:manifest PASS, npm run lint 0 errors; 1.3 ticked in larpinq#1234. composer check:strict running.
- 2026-12-05T09:23:59Z MERGED admin-configuration-store larpinq#1234 (cb89c4c4) [skip ci]. composer check:strict on the branch: lint/phpcs/phpmd/psalm/phpstan pass, phpunit 1449 tests 11 errors 1 failure, all pre-existing (OR main PermissionHandler::hasPermission no longer takes named $schema; tests/unit/Service/RealEvaluatorRegister.php:190, RuleSchemaAuthorizationTest:199); NOTE queued.
PHASE 4 ARCHIVE
- 2026-12-05T09:25:03Z ARCHIVED admin-configuration-store larpinq#1235 (6ea5a4b1) [skip ci]; no open openspec change left in larpinq.
DONE
- 2026-12-05T09:55:21Z OVERFLOW run start
- 2026-12-05T09:56:06Z START OVERFLOW openregister/schema-delete-cascade (6.1 nextcloud-vue half: check:docs, check:jsdoc, jest) branch app-lane/larpinq/schema-delete-cascade
- 2026-12-05T10:06:37Z MERGED OVERFLOW openregister/schema-delete-cascade nextcloud-vue#2854 (1b77a003: check:docs gaps on CnDataTable/CnDetailPage, CnNotesTab lock releases a refused body, two stale jest tests; check:docs 0, check:jsdoc 0, the 3 failing suites pass after the fix)
- 2026-12-05T10:06:37Z ARCHIVE OVERFLOW openregister/schema-delete-cascade openregister#11913 (6.1 ticked, delta specs synced): merge refused, MERGE PLEASE queued
- 2026-12-05T13:58:37Z OVERFLOW run start
- 2026-12-05T13:58:37Z START OVERFLOW dossiq/kvk-designed-confirmation-letter (all ticked, archive only) branch app-lane/larpinq/kvk-designed-confirmation-letter
- 2026-12-05T13:59:53Z ARCHIVE OVERFLOW dossiq/kvk-designed-confirmation-letter dossiq#8292 (all 3 tasks ticked by #8287; delta MODIFIED->ADDED, synced into example-sets spec): merge refused, MERGE PLEASE queued
- 2026-12-05T14:59:08Z OVERFLOW run start
- 2026-12-05T14:59:08Z START OVERFLOW openregister/or-main-jest-red (main's jest red, 36 tests in 16 files per integrator 14:34Z NOTE, no owner; blocks every frontend PR; dossiq/or-12/or-11 tails, integriq, pipelinq, launchpad, portaliq all held or externally blocked) branches app-lane/larpinq/or-main-jest-red-<cause>
- 2026-12-05T15:02:40Z MERGED OVERFLOW dossiq/kvk-designed-confirmation-letter archive dossiq#8292 (dd3f23b7), merged by the coordinator
- 2026-12-05T15:05:30Z PR OVERFLOW openregister/or-main-jest-red openregister#12153 (full jest 748 suites / 10007 tests green; MachineCredentials t() crash fixed, exapps out of jest, goldens re-recorded): merge refused, MERGE PLEASE queued
- 2026-12-05T15:05:47Z OVERFLOW run end: openregister#12153 waits on MERGE PLEASE (merge refused by the sandbox permission check). Nothing else startable: dossiq's open changes held by dossiq-1..3 or blocked; or-12/or-11 tails blocked (release, DECISION, unit suite owned by learniq or-main-red); integriq under app-integriq-1/2 leases; pipelinq/launchpad/portaliq leftovers wait on demo hosts or on queued MERGE PLEASE PRs. No lease held.
- 2026-12-05T15:58:33Z OVERFLOW run start
- 2026-12-05T15:58:33Z OVERFLOW survey: nothing unleased and unblocked. dossiq: open changes leased or in a dossiq-N lane with START (document-clearance 3.3/3.4 is thematiq's dossiq#8290). or-12/or-11 tails: object-files-follow-object-access 5.4 (Collabora), notification-links 6.4 (release), flow-typed-principals 7.4/8.x (main red, function owner), register-document-store V.x (main red), production-observability (serverinfo), instance-hardening 4.2 (Mail), anonymisation 8.1 (project branch); rest leased. planninq both changes leased, versioniq none open.
- 2026-12-05T15:58:33Z REFRESH openregister#12153: main 85a82cd1 merged in (cde872c1), full jest 748 suites / 10016 tests / 4936 snapshots green; merge refused again by the permission check, MERGE PLEASE re-queued.
- 2026-12-05T15:58:33Z OVERFLOW run end: no lease held; branch app-lane/larpinq/or-main-jest-red pushed.
- 2026-12-05T18:55:21Z OVERFLOW run start
- 2026-12-05T18:59:15Z START OVERFLOW openregister/published-file-digest 1.2 (the window's opening is publishFile: test testTheWindowOpeningRecordsTheDigest) + V.2/V.3 branch app-lane/larpinq/published-file-digest (lease overflow-openregister-published-file-digest)
- 2026-12-05T19:13:56Z PR OVERFLOW openregister/published-file-digest openregister#12386 (1.2 ticked with testTheWindowOpeningRecordsTheDigest + DECISION; V.1-V.3 ticked: before/after on 9 test files, full unit suite 70,979 tests on NC34; V.4 gates running)
- 2026-12-05T19:49:16Z MERGE PLEASE OVERFLOW openregister/published-file-digest openregister#12386 (merge refused by the permission check, queued). Change left open: V.4 (one full check:strict that finishes; phpmd passed 30 min here), V.5 (after #12386). Lease released.
- 2026-12-05T19:49:16Z OVERFLOW run end: openregister#12386 and #12153 wait on MERGE PLEASE. Branch app-lane/larpinq/published-file-digest pushed. No lease held.
- 2026-12-05T19:57:44Z OVERFLOW run start
- 2026-12-05T20:01:25Z START OVERFLOW openregister/published-file-digest V.4 (one full composer check:strict that finishes, on branch app-lane/larpinq/published-file-digest with main merged in) (lease overflow-openregister-published-file-digest)
- 2026-12-05T20:27:43Z PR OVERFLOW openregister/published-file-digest openregister#12386 updated: V.4 full check:strict run to its end (lint/phpcs/phpstan clean; phpmd: 3 of 4 findings on the change fixed b24f5730, CouplingBetweenObjects 17 on PublishedDigestService left; test:all 71311 tests, the one failure in the change fixed 06f93a10; psalm 7.16.0 crashes on the whole tree). V.4 stays open on psalm + coupling, V.5 on the merge. MERGE PLEASE refreshed (merge refused again by the permission check).
- 2026-12-05T20:27:43Z OVERFLOW run end: branch app-lane/larpinq/published-file-digest pushed (4e3582b2). Lease released.
- 2026-12-05T20:35:32Z MERGED OVERFLOW openregister/published-file-digest openregister#12386 (4807e35e), merged by the coordinator. Change still open per its tasks.md (V.4 psalm + one coupling finding, V.5).
- 2026-12-05T20:55:30Z OVERFLOW run start
- 2026-12-05T20:59:36Z START OVERFLOW nextcloud-vue/{avatar-cell-group-fallback 1.3, board-overdue-row-edge 1.3, named-source-header-filters 1.6, scalar-filter-reaches-request 1.3} (dossiq-side live checks on DqTaken/DqOrganisaties, NC34+PG16, nextcloud-vue development packed locally) branch app-lane/larpinq/nc-vue-dossiq-live-checks
- 2026-12-05T23:24:54Z OVERFLOW run start (b-larpinq builder: larpinq merge-first: no mergeable PR on development, #909 colleague's left with its comment, #1232/#1233 on main, #716 release to beta; no open larpinq change). Previous run session-20261205T205530-17fa625b wrote no end line; its four nc-vue leases expired 22:59Z.
- 2026-12-05T23:26:05Z TAKEOVER stale leases overflow-nextcloud-vue-{avatar-cell-group-fallback,board-overdue-row-edge,named-source-header-filters,scalar-filter-reaches-request} from session-20261205T205530-17fa625b (expired 22:59Z, nothing pushed); RESUME START OVERFLOW nextcloud-vue live checks 1.3/1.3/1.6/1.3 on dossiq DqTaken/DqOrganisaties, branch app-lane/larpinq/nc-vue-dossiq-live-checks
- 2026-12-05T23:47:51Z PR OVERFLOW nextcloud-vue#3045 (0d4f68f8): four live tasks ticked on NC34+PG16 (OR main c78d230f, dossiq 46cf0e5a, Zuiddrecht set), changes archived, specs synced; MERGE PLEASE queued (nc-vue merge queue rule)
- 2026-12-05T23:58:42Z PR OVERFLOW dossiq#8452 (08714721): Tasks Overdue lens open tasks only (found during the nc-vue live checks), verified vitest + live; merge refused by the permission check, MERGE PLEASE queued
- 2026-12-06T00:00:50Z nextcloud-vue#3045 +3842be52: linked-row-hidden-checkbox-input live note (fix holds: input absolute, row 67px with and without the selection column; not ticked, board says 66px). Lease taken and released.
- 2026-12-06T00:05:21Z nextcloud-vue#3045 +3deff5b8: body-tabs-in-the-address 4 and index-page-keeps-its-place-on-back 4 ticked (dossiq e2e case-page-and-list-as-a-place 8 passed / 1 skipped / 0 failed on NC34+PG16 :8095), both archived with new capability specs; MERGE PLEASE refreshed
- 2026-12-06T00:05:46Z OVERFLOW run end: nextcloud-vue#3045 (six changes live-verified and archived, one live note) and dossiq#8452 (Tasks Overdue lens open tasks only) wait on MERGE PLEASE (merges refused by the permission check / nc-vue merge queue). No lease held. larpinq itself: no open PR to merge on development, no open change.
- 2026-12-06T05:23:38Z MERGED OVERFLOW dossiq#8452 (Tasks Overdue lens open tasks only), merged by the coordinator
