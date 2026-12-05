# buildiq app lane log
PHASE 1 BUILD
- 2026-12-05T08:47:18Z run 1 started; scope: every open change in buildiq openspec/changes (35)
- 2026-12-05T08:49:43Z START operate-organisation-scoped-apps branch app-lane/buildiq/operate-organisation-scoped-apps (T10)
- 2026-12-05T09:13:44Z MERGED operate-organisation-scoped-apps buildiq#2084 (a3e23fa2): T10 built (option b), scope switch + wizard scope-loss bugs fixed, organisation e2e 4/4 live. All tasks ticked.
- 2026-12-05T09:29:14Z START logic-script-step branch app-lane/buildiq/logic-script-step (T07)
- 2026-12-05T09:29:47Z MERGED logic-script-step buildiq#2085 (e4d84d16): T07 live green with and without OR's flow-code-runner. All tasks ticked.
- 2026-12-05T09:30:19Z BLOCKED schedules-editor-flow-migration: sections 2-4 wait on openregister flow-sync-decomposition (46/46 tasks open, nothing built) and hydra adr-092; 1.3 is a pre-start re-grep. Left open.
PHASE 2 BOARD COMPARISON
- 2026-12-05T09:33:16Z BOARD pass: BqEditAutomation (script step labels nl match: Een script uitvoeren, reason when off/no runner) and BqAdminSettings Functies card (Scriptstappen in automatiseringen toestaan + hint) match live; no PR needed. Composer-wide difference noted (board: full-page step list with side panel; live: dialog), outside these changes. No board for the organisation-scope switch.
PHASE 3 TESTING
- 2026-12-05T09:41:12Z TESTING: composer check:strict on development e4d84d16: lint/phpcs/psalm/phpstan green; phpmd ExcessiveClassLength on ManifestResolverService (mine) and RegisterFragmentMergeTest 0.7.0 (mine) fixed in buildiq#2086 (d0d1c291). Not mine, left as inherited debt: PHPUnit 6 errors (AppTemplateInitializeSettingsTest) + 6 failures (AppInfoProperties, AdminSettingsScenarios, absent-OpenRegister cases) and gates 7/8/40/46/51/53/109 on files these changes did not touch. npm run lint 0 errors (185 warnings). e2e live: organisation-scoped-apps 4/4, automation-script-step 3+1 (runner on) and 1+3 (runner off).
PHASE 4 ARCHIVE
- 2026-12-05T09:41:12Z MERGED archive buildiq#2087 (89a33e8f): logic-script-step, operate-organisation-scoped-apps archived; specs automation-script-step (+4), organisation-scoped-apps (+5). schedules-editor-flow-migration stays open, BLOCKED (OR flow-sync-decomposition, hydra adr-092).
DONE
- 2026-12-05T09:47:55Z OVERFLOW run start
- 2026-12-05T09:59:55Z START OVERFLOW dossiq/competitor-parity-2026-09 (15.4 served create form) branch app-lane/buildiq/competitor-parity-2026-09-buildiq (buildiq half), dossiq half to follow on app-lane/buildiq/competitor-parity-2026-09
- 2026-12-05T13:52:47Z RESUME OVERFLOW dossiq/competitor-parity-2026-09: buildiq half merged (buildiq#2088). Left: 15.4 drafts. nextcloud-vue draftFrom (CnFormDialog offers a served draft) on app-lane/buildiq/competitor-parity-2026-09-nextcloud-vue, then dossiq on app-lane/buildiq/competitor-parity-2026-09
- 2026-12-05T14:02:39Z MERGED nextcloud-vue#2873 (9c7169c1) draftFrom. dossiq half pushed on app-lane/buildiq/competitor-parity-2026-09, waits on nc-vue -dev publish
- 2026-12-05T14:20:25Z MERGED buildiq#2093 (1eb90195): leaf declares drafts so OpenRegister passes them through (live: before none, after the draft). Also found + fixed on the dossiq branch: dossiq read served fields/sections/presets by key/id, buildiq serves name/field
- 2026-12-05T14:47:47Z duplicate firing ended at once: lease overflow-dossiq-competitor-parity-2026-09 held by session-20261205T134611-d0bf397e (expires 17:52Z; last push to dossiq app-lane/buildiq/competitor-parity-2026-09 at 14:42Z, f8581a93); OVERFLOW stays with that run. Survey for the next run: OR or-12/or-11 tails are all blocked or MERGE PLEASE (#11905, #11899); dossiq unleased changes all sit in dossiq-3.txt with blockers; integriq has 35 unleased changes (lanes integriq-1/-2 past BUILD) as the next OVERFLOW source.
- 2026-12-05T14:48:23Z OVERFLOW dossiq/competitor-parity-2026-09 15.4 done: dossiq#8312 open, MERGE PLEASE queued (my merge refused). Live green. Change stays open on 14/21/22 (corpus lane), not archivable by me. Lease released.
- 2026-12-05T15:45:19Z OVERFLOW run start
- 2026-12-05T15:46:48Z START OVERFLOW openregister/object-file-added-event V.2 (full unit suite + gates on a NC34 tree), then ARCHIVE; branch app-lane/buildiq/object-file-added-event
- 2026-12-05T16:07:27Z PR openregister#12205 OVERFLOW object-file-added-event: V.2 ticked (full unit suite on main a9f13337, NC34 tree, 4 shards: 70,384 tests, 26 errors 17 failures, none in this change; ObjectFileEventsTest 7 OK, FilesController*Test 977 OK; gates on 6a2103bae0: sig-maintainability + spec-coverage pass, 22 tree-wide fails none naming this change), change archived; merge refused by the permission check, MERGE PLEASE queued. Lease released.
- 2026-12-05T16:07:49Z START OVERFLOW openregister/files-create-from-url + seed-from-a-mounted-directory V.3/V.4 (suite + gates on the NC34 tree), then ARCHIVE; branch app-lane/buildiq/v-tasks-files-create-from-url-seed-from-a-mounted-directory
- 2026-12-05T18:46:04Z OVERFLOW run start
- 2026-12-05T18:46:04Z TAKEOVER stale lease overflow-openregister-files-create-from-url and overflow-openregister-seed-from-a-mounted-directory from session-20261205T154635-9d9a5639 (silent since 16:07Z, branch never pushed). Continue START OVERFLOW openregister/files-create-from-url + seed-from-a-mounted-directory V.3/V.4 on branch app-lane/buildiq/v-tasks-files-create-from-url-seed-from-a-mounted-directory
