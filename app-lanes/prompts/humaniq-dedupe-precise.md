# Lane humaniq-dedupe-precise: the migration-entry cleanup must remove only the repair's own aggregate rows (22 Dec 2026, priority 0)

ConductionNL/humaniq, branch from its working branch; PR, do not merge. Follow the repo's CLAUDE.md. No AI trailers in commits or PR bodies.

## What went wrong with #1673's cleanup (dry run on the local :8080, nothing applied)
`occ humaniq:hours:dedupe-migration-entries` (dry run) planned:
`timesheets=763 migrationEntries=42796 duplicates=42033 shadowed=0`.

It counts every `origin: migration` entry beyond the first on a timesheet as a duplicate. But `origin: migration` is ALSO the origin of:
- about 39,000 real per-worklog time entries from the Python load;
- 2,294 per-worklog entries created by the integriq Tempo sync (package `atlassian-jira-tempo`, mapping `tempo-worklog-to-time-entry` sets origin `migration`, and `tempo-reconcile` filters on it).

Of the 42,033, only **1,444** rows are surplus: the repair step's own aggregate rows from two runs (2 × 722). They have no date, no description, aggregate hours per timesheet (for example 1,050), and they were created by the repair before #1673.

## Fix
1. The cleanup recognises ONLY the repair's aggregate rows, never "any migration entry beyond the first". Use every signal available:
   - the deterministic UUIDv5 per timesheet (`MigrationEntryIdentity`) for rows the fixed step created;
   - for the pre-#1673 rows: the aggregate shape (no date, no description, hours equal to or derived from the timesheet total, one per timesheet per repair run), created by the repair. Check the audit trail or the creation metadata, if it names the repair.
   A row must match the aggregate shape to be a candidate at all.
2. Of the aggregate rows on one timesheet, keep at most one, and none if the timesheet has per-worklog entries (any dated entry), because those already carry the hours (the "shadowed" rule, applied only to aggregate rows).
3. The dry run prints the counts by reason AND a few sample row ids per reason, so an operator can check them before `--apply`. It refuses to apply when the plan would remove any dated entry.
4. Tests:
   - a timesheet with 39 dated migration entries plus 2 aggregate rows removes only the 2 aggregates (or 1, if it has no dated entries);
   - a dated entry is never removed;
   - the refusal triggers when a dated row would be removed.
5. In the PR, propose (don't build) whether synced worklogs should get their own origin (e.g. `tempo`) or a marker, so `migration` means the one-off load only. Note that integriq's `tempo-reconcile` filters on `origin: migration`, and the coordinator needs Ruben's decision before changing stored data.

When the PR is open and green, create `accounts/done/humaniq-dedupe-precise` and say finished.
