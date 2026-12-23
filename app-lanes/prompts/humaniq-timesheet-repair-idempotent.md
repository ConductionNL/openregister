# Lane humaniq-timesheet-repair-idempotent: the timesheet repair step creates its entries again on every run (22 Dec 2026)

ConductionNL/humaniq, branch from its working branch (ConductionNL/.github `fleet-apps.json`, `main-branch`). Follow the repo's CLAUDE.md verification order. No AI trailers in commits or PR bodies. Open a PR; do not merge.

## Found on the local :8080 during the integrations-as-flow-configuration programme
The repair step "Migrate humaniq timesheets onto the hours-process entry/aggregate split" is NOT idempotent.
- Each `occ maintenance:repair` reports "772 timesheets processed, 722 entries created", and two runs created 2 × 722 time entries. They have origin `migration`, no date and no description, and aggregate hours (e.g. 1,050).
- The second batch duplicates the first (620 distinct combinations per batch; 130 combinations now exist twice).
- Time entries went from 41,377 to 42,821 because of it.

## Fix
1. Make the repair idempotent:
   - a run marker (app config) set only after a fully successful pass; and/or
   - a deterministic identity per created entry (for example a UUIDv5 over timesheet + split key), with an upsert, so a second run finds what the first created.
2. Decide and document what the step SHOULD create. Are these aggregate entries intended (one per timesheet split) or a bug? If intended, say how they relate to the per-worklog time entries from the Tempo sync, so hours are never counted twice in reports.
3. Add a cleanup (a repair step or occ command, dry-run first) that removes the surplus rows an earlier non-idempotent run created, keeping exactly one set. Say how to identify them safely.
4. Tests:
   - two consecutive runs create nothing the second time;
   - the cleanup keeps one set;
   - reports don't double-count.

When the PR is open and green, create `accounts/done/humaniq-timesheet-repair-idempotent` and say finished.
