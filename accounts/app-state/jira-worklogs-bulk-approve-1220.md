
## 2026-12-20T08:14:10Z cx-6
- jira-migration#5 @3a1a3fa: 386 tests pass. Sandbox run NOT started (too little run time left). Next owner: start it at the top of a run. Recipe in hub-jira-worklogs-humaniq-1219.md (NC35 + MariaDB, php -S, openregister/humaniq/dossiq main, fire_events_on_bulk_writes=true, environments file with hrmq.timeEntry/hrmq.timesheet ids, worklogs --bulk-workers 4 ~30 min), then approve-historical dry run, then JIRA_MIG_CUTOVER_MONTH=<month> --apply, read back counts into reports/humaniq-hours-load.md.

## 2026-12-20T09:46:39Z cx-8
- Sandbox run DONE on jira-migration#5 @3c4953c (NC35 + MariaDB, openregister/humaniq main; targets 3:29 / 3:32 / 3:109). Full load 38,369/38,369 (4 workers, ~40 min). approve-historical: dry run 735 timesheets; --apply 735 approved (49 sequential at ~13 s each, 686 with --bulk-workers 4 at ~3 s), 0 failed; re-run plans 0; read-back 735/735 approvedBy admin, 38,369 entries / 92,021.71 h in approved timesheets.
- Added to #5: --bulk-workers for approve-historical, duplicatePeriods tally (27 of 713 employee-months had two timesheets), 2 tests (388 pass), report section, README row. PR body updated; READY line in queue.
- Next: after #5 merges, create accounts/done/jira-worklogs-bulk-approve-1220 (cutover commands already in FOR-RUBEN).
- 2026-12-20T20:15:17Z apps-extra-ce: jira-migration#5 now CONFLICTS with main (#7, #9, #10, #12, #13, #14 and #15 were merged at 2026-12-20T20:15:17Z). Merge main into the branch (no rebase), re-run the tests plus the sandbox read-back, push, READY. The laptop merges it.
