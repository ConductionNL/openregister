- 2026-12-05T12:56:51Z START object-event-sync-async-split branch app-lane/or-x1/object-event-sync-async-split
PHASE 1 BUILD
- 2026-12-05T13:06:29Z live stack up: NC 34.0.6 on PG 16.16 (embedded-postgres :55432), OR main e7732d1e
- 2026-12-05T13:28:59Z MERGED object-event-sync-async-split openregister#12006 (all tasks ticked; 5.1 relies on .github#1024 MERGE PLEASE; ready for ARCHIVE)
- 2026-12-05T13:39:28Z START relation-types-with-inverses branch app-lane/or-x1/relation-types-with-inverses (C61.8 dossiq side)
- 2026-12-05T13:39:28Z MERGED relation-types-with-inverses dossiq#8279 + openregister#12018 (all tasks ticked; ready for ARCHIVE)
- 2026-12-05T13:54:41Z START working-calendar-admin branch app-lane/or-x1/working-calendar-admin (C67.8 humaniq + dossiq)
- 2026-12-05T13:54:41Z MERGED working-calendar-admin humaniq#1431 + dossiq#8288 + openregister#12041 (all tasks ticked; ready for ARCHIVE). dossiq#8288 also fixes ServiceCatchReturnsNullTest that #8279 tripped.
- 2026-12-05T14:07:45Z START object-files-follow-object-access branch app-lane/or-x1/object-files-follow-object-access (open: 2.5 narrow managed path; 5.4 Collabora save)
- 2026-12-05T14:20:03Z MERGED object-files-follow-object-access openregister#12085 (2.5 done; 5.4 open: needs Collabora CODE, sandbox has no container runtime)
- 2026-12-05T14:24:58Z START apphost-settings-plane branch app-lane/or-x1/apphost-settings-plane (3.3 petstore reference consumer + 4.4 hydra ADRs; petstore branch app-lane/or-x1/apphost-settings-plane-petstore)
PHASE 4 ARCHIVE
- 2026-12-05T14:25:33Z ARCHIVED openregister#12093: object-event-sync-async-split, relation-types-with-inverses, working-calendar-admin (no screens touched, so no BOARD pass; TESTING evidence in each change's PR)
- 2026-12-05T14:26:09Z RUN END or-x1 run 1: 3 changes built and archived (#12006 #12018 #12041 #12093; dossiq#8279 #8288, humaniq#1431). Open: .github#1024 (gate 61 registrar fix) waits on MERGE PLEASE. Left unclaimed: consolidate-organisation-on-or, organisations-are-objects (opencatalogi/stackiq data migrations), migration-pack-editor-ui (stackiq rig), large-file-handling V.x (or-04 list), referenced-by-reads-every-database (MariaDB), or-silent-field-loss / register-scoped-slug-resolution (operator steps on a named instance), openregister-legacy-quality-cleanup (debt lanes).
DONE
- 2026-12-05T14:26:41Z NOTE the DONE above ends only the session that built object-event-sync-async-split, relation-types-with-inverses and working-calendar-admin. A parallel or-x1 session (same id) still holds apphost-settings-plane (START 14:24:58Z) and rbac-cross-organisation-is-explicit; the lane is not done until those close.
PHASE 1 BUILD
- 2026-12-05T14:38:01Z MERGED apphost-settings-plane openregister#12095 (registerSettingsServices) + petstore#99 (reference consumer, live green) + petstore#100 (e2e 7 passed x3, NC34+PG16) + openregister#12120 (tasks 3.3/4.3 ticked). Open: 3.1 (DECISION or-07), 4.2 (check:strict red on main, inherited), 4.4 (hydra ADR-076 acceptance is human-owned)
- 2026-12-05T14:38:38Z BUILD done for or-x1: no startable unowned OR change left (rbac 5.1 DECISION; leaf-mount waits on human ADR-066 amendment; rest owned by or-01..12 or leased)
PHASE 2 BOARD COMPARISON
- 2026-12-05T14:39:15Z BOARD COMPARISON: no board on design-system main covers what this lane's open changes touched (object-files 2.5 no UI; apphost petstore settings has no board); working-calendar-admin / relation-types / object-event already archived by another lane
PHASE 3 TESTING
- 2026-12-05T15:00:32Z OVERFLOW run start (or-x1-overflow-20261205T150023). Log has DONE; parallel or-x1 session holds PHASE 3 TESTING of its own changes, so this session takes overflow work only.
- 2026-12-05T15:00:32Z START OVERFLOW openregister/object-write-at-instance-floor branch app-lane/or-x1/object-write-at-instance-floor (lease overflow-openregister-object-write-at-instance-floor; tasks 10/12/18 first)
- 2026-12-05T15:01:12Z TESTING: npm run lint on OR main 0 errors (828 warnings); object-files 2.5 live on NC34+PG16: upgrade repair step on a clean instance sets object_files_move_done=1, occ openregister:files:move-to-account moved a person's folder (1 folder, 1 file, 0 left) and kept it done; petstore settings-plane e2e 7 passed x3. check:strict running
- 2026-12-05T15:09:59Z MERGED OVERFLOW openregister/object-write-at-instance-floor openregister#12161 (batch uuid lookups read the object index: no magic-table UNION once complete, live NC 34.0.6 + PG 16.9 same 49 objects index on/off; tasks 9/10/18 ticked, 1-4/6/8/15 reconciled with object-write-sub-500ms). BOARD: no screen touched. Open, with reasons in tasks.md: 7 (design: job arg 4 KB cap), 12 (openconnector push refused), 14/16 (floor-relative CI gate / UI floor), 17 (production data, or-10 DECISION), 19 (Codeberg .github). Not archivable.
- 2026-12-05T15:11:32Z OVERFLOW run end: merged openregister#12161 (object-write-at-instance-floor: batch uuid lookups through the object index; lease released, not archivable, blockers in tasks.md + 2 NOTEs queued). Next pick checked and left: dossiq (dossiq-3 14:47Z, nothing unleased buildable), or-12..or-01 tails unleased are blocked or only V.*/check:strict gate tasks, integriq in integriq-1/2 scope (TESTING resumes after 15:18Z), pipelinq/launchpad/portaliq leftovers wait on demo-runner compdiffs, operator drains or external hosts.
- 2026-12-05T15:31:17Z TESTING: composer check:strict on OR main b71e7309 (NC34+PG16 sandbox): lint ok; check:migration-version no verdict (wants origin/development); check:modularity FAILED (inherited exposures, none from this lane); phpcs ok; phpmd: ObjectFileMigration complexity 52 was this lane's (#12085) -> fixed openregister#12180, rest inherited; psalm OOM at 2G; phpstan OK; test:all cut at the 50 min cap (70k tests). npm run lint 0 errors.
PHASE 4 ARCHIVE
- 2026-12-05T15:31:17Z ARCHIVE: nothing to archive; object-files-follow-object-access (5.4 Collabora) and apphost-settings-plane (3.1 DECISION, 4.2 check:strict inherited red, 4.4 human ADR) keep blocked tasks; leases released
DONE
- 2026-12-05T15:57:34Z OVERFLOW run start (or-x1-overflow-20261205T155721). Released stale own lease overflow-openregister-rbac-cross-organisation-is-explicit (run 1 ended; 5.1 DECISION).
- 2026-12-05T15:57:34Z START OVERFLOW openregister/whole-base-import-matches-the-board 2.2 (attachments as files) + 2.1 remarks, branch app-lane/or-x1/whole-base-import-matches-the-board (lease overflow-openregister-whole-base-import-matches-the-board; or-x5 released it 15:33Z)
