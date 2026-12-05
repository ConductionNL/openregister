PHASE 1 BUILD
2026-12-05T08:55:43Z scope: all 3 open stackiq changes (no app-lanes/stackiq.txt); 5 open tasks: admin-settings-tabs 2.1 (live pixel re-run) + 2.2 (archive); sharing-itsm-exchange 1 (Ruben's ServiceNow instance, external); stackiq-uses-the-shared-organisation 4.3 (open QUESTION 30 Nov 15:27:04Z, access control) + 4.4 (admin-run runbook step, no lane runs it). No code task is buildable: BUILD has nothing to build.
- 2026-12-05T08:55:43Z START admin-settings-tabs branch app-lane/stackiq/admin-settings-tabs (2.1 live pixel re-run, then 2.2 archive)
- 2026-12-05T09:34:23Z MERGED admin-settings-tabs 2.1 stackiq#2420 (893152c8): live pixel pass on SkSettingsData/SkSettingsExchange/SkAdminAccess, Dutch strings, role table overflow, quiet group load, federation e2e race; Playwright+axe 16/16, vitest 3492/3492. 2.2 archive in PHASE 4.
PHASE 2 BOARD COMPARISON (done in the same pass: the only screens touched are the three admin tabs, all in #2420)
PHASE 3 TESTING
- 2026-12-05T09:45:45Z START testing-pass branch app-lane/stackiq/testing (npm run lint 22 pre-existing errors fixed at 2662490a; composer check:strict running)
- 2026-12-05T09:50:59Z MERGED testing-pass stackiq#2421 (0acb228f): npm run lint 22->0 errors; test:unit 4562/0 failures/0 warnings (stale OR-main golden, two PHP warnings fixed); phpstan OK, phpcs 0 errors. Inherited, not touched: psalm 754 errors, phpmd ~100 unbaselined, test:all bootstrap stub collision with an installed OpenRegister. Live/manual tasks left: sharing-itsm-exchange ServiceNow run (external), shared-organisation 4.3/4.4 (DECISION + runbook).
PHASE 4 ARCHIVE
- 2026-12-05T09:52:29Z START archive branch app-lane/stackiq/archive (admin-settings-tabs 2.2; sharing-itsm-exchange and stackiq-uses-the-shared-organisation stay open, blocked)
- 2026-12-05T09:53:23Z MERGED archive stackiq#2422 (dc7fab7e): admin-settings-tabs archived to archive/2026-12-05-admin-settings-tabs, REQ-FE-311..314 synced into fe-settings-ui, REQ-ART-005 into archimate-round-trip-check. Left open (blocked, NOTEs in COORDINATOR-QUEUE 08:55:53Z): sharing-itsm-exchange (Ruben's ServiceNow instance), stackiq-uses-the-shared-organisation 4.3 (DECISION: waits on an OR public-read capability) and 4.4 (admin-run runbook).
DONE
- 2026-12-05T09:53:41Z OVERFLOW run start
- 2026-12-05T09:54:24Z START OVERFLOW openregister/stored-decision-tables branch app-lane/stackiq/stored-decision-tables (1.5 half: refuse publish on blocking preflight findings, decision 30 Nov 07:41Z option a)
- 2026-12-05T09:57:01Z MERGED archive follow-up stackiq#2424 (8989602b): 56 @spec/parity references repointed to archive/2026-12-05-admin-settings-tabs (#2422 had moved the change but left them dangling). A parallel archive of mine (#2423, same content as #2422) was closed unmerged. Lane state: admin-settings-tabs archived; sharing-itsm-exchange and stackiq-uses-the-shared-organisation stay open, blocked (NOTEs + DECISION in COORDINATOR-QUEUE 08:55Z/09:51Z). Live stack torn down with the sandbox.
DONE
- 2026-12-05T09:58:19Z PR openregister#11901 stored-decision-tables 1.5 second half (refusePublishOnBlockingFindings); merge refused by the session permission check, MERGE PLEASE queued. 1.5 stays open for the live re-check; 1.6 handed to dossiq by or-11.
