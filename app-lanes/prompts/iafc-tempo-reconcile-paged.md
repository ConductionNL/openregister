# Lane iafc-tempo-reconcile-paged: tempo-reconcile in bounded memory (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md`, and the iafc-reconcile-chunked result in `iafc/RESULTS.md` (jira-reconcile is paged in integriq #5053, on openregister #16737's `object-read paged`). tempo-reconcile could not use page-and-ask, because a stored time entry keeps only its hash-derived uuid, not the Tempo worklog id.
- Store the Tempo worklog id on the time entry (a `sourceRef` or `externalId` field the package writes, plus a one-off backfill for existing entries through the regular sync), or derive the check differently. Choose it, spec it, test it.
- Then page the time entries (100 per pass), and ask Tempo per page whether those worklogs still exist (Tempo's worklog lookup by ids, batched). Mark the missing ones; leave the present ones untouched. Memory is one page.
- Tests: synthetic, 50,000 entries, bounded passes; missing ones marked, present ones untouched.
PRs to main (integriq package; humaniq only if a field is needed in the schema). When open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-tempo-reconcile-paged`, say finished.
