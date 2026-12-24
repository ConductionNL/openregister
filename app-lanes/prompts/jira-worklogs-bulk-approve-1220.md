# Lane jira-worklogs-bulk-approve-1220: the Tempo cutover approves historical timesheets in bulk

Ruben, 20 Dec 2026: the 38,369 historical hour entries that jira-migration loads into humaniq land in DRAFT monthly timesheets. **Approve them in bulk right after the load**, so history counts as final and nobody reviews 92k hours of drafts.

Repository: ConductionNL/jira-migration (PRIVATE), base `main`. Read `importer/pipelines/worklogs.py`, the cutover steps under `## hub-jira-worklogs-humaniq-1219` in accounts/FOR-RUBEN.md, and humaniq's timesheet approval (spec `humaniq-timesheet-approval`, TimesheetWeek and timesheet controllers).

## Do
- Add a step after the worklog load, `python3 -m importer approve-historical [--dry-run]` (dry run by default). It approves only the timesheets that hold imported entries, and only months before the cutover month. It goes through humaniq's own approval path (API), not a raw status write, so the audit trail shows it. It records an approver who is the admin running the import, and it is idempotent.
- Tests, plus a local sandbox run with a read-back (counts only in `reports/humaniq-hours-load.md`).
- Update the cutover commands in FOR-RUBEN.

Finished when merged and the sandbox run reads back. Then create accounts/done/jira-worklogs-bulk-approve-1220. Rules: accounts/WORKER.md. No trailers. Kill processes by PID only. Client data stays in this private repo.
