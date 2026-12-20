
## 2026-12-20T08:14:10Z cx-6
- jira-migration#5 @3a1a3fa: 386 tests pass. Sandbox run NOT started (too little run time left). Next owner: start it at the top of a run. Recipe in hub-jira-worklogs-humaniq-1219.md (NC35 + MariaDB, php -S, openregister/humaniq/dossiq main, fire_events_on_bulk_writes=true, environments file with hrmq.timeEntry/hrmq.timesheet ids, worklogs --bulk-workers 4 ~30 min), then approve-historical dry run, then JIRA_MIG_CUTOVER_MONTH=<month> --apply, read back counts into reports/humaniq-hours-load.md.
