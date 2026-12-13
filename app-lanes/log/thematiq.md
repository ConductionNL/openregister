# App lane thematiq (repo thematiq)
- 2026-12-05T08:42Z run start, lease app-thematiq; scope: every open change of thematiq development (37 changes, 31 open tasks)
PHASE 1 BUILD
- 2026-12-05T08:50Z BUILD: no open code task. All 31 open tasks are board measurements on the workspace-demo setups (zuiddrecht STYLE=baarn, ministry, frankendesk, kvk compdiff job), most marked (coordinator); rijkshuisstijl-app-menu-board 4 is a workspace-demo ministry seed (other repo). A local agent (rubenvdlinde) is merging board fixes on these same sets right now (#2924-#2932), so no parallel board edits from this lane.
PHASE 3 TESTING
- 2026-12-05T09:08Z PHASE 2 BOARD COMPARISON skipped for this lane: every screen these changes touch is being board-fixed live by a local agent (rubenvdlinde, #2924-#2937 this morning) and its measure tasks need the workspace-demo setups (zuiddrecht STYLE=baarn, ministry, frankendesk, kvk compdiff); a parallel pass would collide.
- 2026-12-05T09:08Z MERGED thematiq#2939 TESTING: npm run lint green; vitest 2855/2855; composer check:strict: cs:check fixed (5 files), phpcs/phpmd/psalm green; PHPUnit in a NC34 tree 3378 tests, only the root-sandbox unwritable-dir test red (stale goldens, baarn dark variant, baarn token docs, logo count 69 fixed). phpstan cannot run: phpstan/phpstan missing from require-dev (composer cannot fetch dists here).
PHASE 4 ARCHIVE
- 2026-12-05T09:20Z MERGED thematiq#2940 ARCHIVE: 13 changes archived (12 frankendesk-* into frankendesk-token-set, pin-row-drawn-width into workplace-layout). 24 changes remain open with only demo measure tasks (NOTE in COORDINATOR-QUEUE.md).
DONE
- 2026-12-05T09:40Z OVERFLOW run start
- 2026-12-05T09:40Z START OVERFLOW dossiq/frankendesk-case-header-board branch app-lane/thematiq/frankendesk-case-header-board (archive only, 0 open tasks)
- 2026-12-05T09:40Z START OVERFLOW dossiq/document-clearance-declared-on-the-schema branch app-lane/thematiq/document-clearance-declared-on-the-schema
- 2026-12-05T09:42Z PR dossiq#8230 ARCHIVE frankendesk-case-header-board, merge refused, MERGE PLEASE queued
- 2026-12-05T09:55Z PR dossiq#8233 BUILD document-clearance-declared-on-the-schema 0.1/1.1/1.2/2.1, merge refused, MERGE PLEASE queued; 2.2 live and section 3 (after case-access-declared-not-guarded) open
- 2026-12-05T09:55Z OVERFLOW run end: both dossiq merges refused by the sandbox permission check (queued); lease overflow-dossiq-document-clearance-declared-on-the-schema released, branch app-lane/thematiq/document-clearance-declared-on-the-schema pushed for the next run
- 2026-12-05T13:45Z OVERFLOW run start
- 2026-12-05T13:45Z CLOSED dossiq#8230 frankendesk-case-header-board (superseded by dossiq#8234) and dossiq#8233 document-clearance-declared-on-the-schema (superseded by dossiq#8235), both closed by cloud-merge-dossiq; nothing to continue
- 2026-12-05T13:45Z START OVERFLOW dossiq/document-clearance-declared-on-the-schema branch app-lane/thematiq/document-clearance-declared-on-the-schema-2 (3.3, 3.4)
- 2026-12-05T13:48Z PR openregister#12031 (validateObject answers the floor) for dossiq document-clearance 3.3, merge refused, MERGE PLEASE queued
- 2026-12-05T14:54:19Z OVERFLOW run start; closed openregister#12031 (superseded by #12027). PR dossiq#8290 document-clearance-declared-on-the-schema 3.3/3.4 verified (unit 20844 green, static clean), development merged in, merge refused, MERGE PLEASE queued; all tasks ticked, archive waits on the merge
- 2026-12-05T14:54:58Z OVERFLOW run end: lease overflow-dossiq-document-clearance-declared-on-the-schema released (only the archive after dossiq#8290 merges remains); this lane's merges into dossiq and openregister are refused by the sandbox, so its PRs there wait in the MERGE PLEASE queue
- 2026-12-05T15:50:17Z OVERFLOW run start
- 2026-12-05T15:50:17Z OVERFLOW nothing startable: dossiq#8290 still open (merge refused again from this lane, already queued); every unstarted dossiq change waits on a measurement, a release or an outside party (cases-are-archival 4.1, retire-cmmn 3.2, migrate-committees 4, inspection-checklists 5, ui-facing-names 7b, frankendesk-* lane FD pins); OpenRegister or-12/or-11 tails are leased or blocked (classification-clearance 6.1 started by dossiq-2 15:17Z); integriq-1/-2 took their leases over at 15:28/15:30Z and own their scopes; thematiq itself is being board-fixed live (#2983-#2992 open). No lease taken.
- 2026-12-05T15:50:17Z OVERFLOW run end: no lease held, no branch to push.
- 2026-12-05T18:42:53Z OVERFLOW run start
- 2026-12-05T18:44:51Z START OVERFLOW openregister/l10n-named-defects (or-x2's 18:24:30Z NOTE: nl/be/uk/rm/lb/sl wrong-language and half-English values on named keys; no change dir, a locale fix) branch app-lane/thematiq/or-l10n-named-defects. Surveyed first: dossiq, OR or-12/or-11, pipelinq, launchpad all leased or blocked (as filinq 18:41Z).
- 2026-12-05T18:51:41Z PR openregister#12364 OVERFLOW l10n-named-defects (uk 333 Russian values, nl 173 half-English values), merge refused by the permission check, MERGE PLEASE queued
- 2026-12-05T18:52:03Z START OVERFLOW openregister/l10n-sl (sl values carrying Croatian, ~445 keys; or-x2 NOTE) branch app-lane/thematiq/or-l10n-sl
- 2026-12-05T18:56:06Z PR openregister#12369 OVERFLOW l10n-sl (429 Croatian values now Slovenian); merge not attempted after #12364's refusal by the same permission check, MERGE PLEASE queued
- 2026-12-05T18:56:39Z START OVERFLOW openregister/l10n-be (be values identical to ru.js, 1409 keys; or-x2 NOTE) branch app-lane/thematiq/or-l10n-be
- 2026-12-05T19:06:44Z PR openregister#12380 OVERFLOW l10n-be (2008 Russian / Russian-mixed values now Belarusian), MERGE PLEASE queued (OR main merges refused by this session's permission check)
- 2026-12-05T19:07:24Z START OVERFLOW openregister/l10n-lb (775 lb values identical to nl.js; or-x2 NOTE) branch app-lane/thematiq/or-l10n-lb
- 2026-12-05T19:12:16Z PR openregister#12383 OVERFLOW l10n-lb (773 Dutch values now Luxembourgish), MERGE PLEASE queued
- 2026-12-05T19:13:10Z START OVERFLOW openregister/l10n-rm (973 rm values identical to pt.js; or-x2 NOTE) branch app-lane/thematiq/or-l10n-rm
- 2026-12-05T19:19:11Z PR openregister#12391 OVERFLOW l10n-rm (973 Portuguese values now Romansh), MERGE PLEASE queued
- 2026-12-05T19:20:36Z OVERFLOW run end: 5 OR l10n PRs opened, all MERGE PLEASE (this session cannot merge into OR main): #12364 uk 333 Russian + nl 173 half-English; #12369 sl 429 Croatian; #12380 be 2008 Russian/mixed; #12383 lb 773 Dutch; #12391 rm 973 Portuguese. All leases released. Next locale defect noted in COORDINATOR-QUEUE: sr (3502 Latin/Croatian values in a Cyrillic bundle).
- 2026-12-05T19:43:17Z MERGED (by the coordinator) openregister#12364 (uk+nl), #12369 (sl), #12380 (be), #12383 (lb), #12391 (rm): or-x2's l10n NOTE closed; drop their MERGE PLEASE lines. Next l10n defect: sr (see 19:20Z NOTE).
- 2026-12-05T19:40:45Z OVERFLOW run start
- 2026-12-05T19:45:23Z START OVERFLOW nextcloud-vue/layout-phone-width branch app-lane/thematiq/layout-phone-width (unleased, 6 code tasks; OR l10n PRs #12369 #12380 #12383 #12391 had gone dirty: main merged in, pushed, clean)
- 2026-12-05T20:08:49Z MERGED nextcloud-vue#2940 (54c3ba2d) layout-phone-width task 3: CnDashboardPage reflows to one column below 640px for every look; props columnOpts/responsive; also fixed CnFileComments @example that broke prebuild:docs. jest 24414 green, 6 reds identical on development (4 suites). Tasks 1,2,4,5,6 open on the same branch name.
- 2026-12-05T20:20:04Z MERGED nextcloud-vue#2960 (45322636) layout-phone-width task 5 part: CnFormDialog full size at <=640px (jest 24498/24498). Open in layout-phone-width: 1 (phone e2e), 2 (table cards), 4 (action bar/sidebar), 5 rest (board look, detail stack), 6 (docs).
- 2026-12-05T20:20:04Z OVERFLOW run end: lease xrepo-nextcloud-vue-layout-phone-width released; OR l10n PRs #12364 #12369 #12380 #12383 #12391 still MERGE PLEASE (main merged into the 4 dirty ones this run).
- 2026-12-05T20:40:24Z OVERFLOW run start (layout-phone-width now leased by opencatalogi 20:36Z)
- 2026-12-05T20:45:50Z START OVERFLOW openregister/l10n-english-filler (fi pl ru uk hu el da nb: ~380 value===key English values each, unreviewed locales, none recorded) branch app-lane/thematiq/or-l10n-english-filler
- 2026-12-05T20:56:01Z PR openregister#12481 OVERFLOW l10n-english-filler: fi pl ru uk hu el da nb translated (2755 values, 388 cognates recorded, all 36 locales now cognate-enforced); merge refused, MERGE PLEASE queued
- 2026-12-05T20:59:07Z PR openregister#12486 (en.js manifest key, clears selfcheck 1-extra in all locales) and #12489 (bs 3 Croatianisms + 1 informal), both MERGE PLEASE. NOTE queued: nl.js 49 manifest strings untranslated in 35 locales + 52 backend strings misfiled in nl.js.
- 2026-12-05T21:02:46Z MERGED OVERFLOW nextcloud-vue#3033 (44f390ff) archived board-banner-kicker-case: its last task (thematiq zuiddrecht.css kicker letter-spacing) verified met on thematiq development 98403b4.
- 2026-12-13T22:22:19Z cb-8 build-thematiq ARCHIVE: thematiq#3385 archives guest-pages-footer-and-icon (all tasks ticked, #3377 merged); no open change left. DONE
