# Lane iafc-reconcile-chunked: reconcile flows must run in bounded memory (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. integriq package `configurations/atlassian-jira-tempo/` (jira-reconcile, tempo-reconcile, and any CRM/GitHub reconcile), plus the openregister engine where needed; PRs to main.

## Found on the local :8080
The `jira-reconcile` dry run drove the nextcloud container to 5.72 of 6 GB in 3 minutes (one Apache worker at 2.2 GB and climbing), and WP7 stopped it.
- It reads everything into one run: `jira-issue-keys` (all ~18,400 Jira issues, keys only) plus a stored-read of all ~19,800 cases (fanOut, limit 100000), merged into one anti-join.
- `tempo-reconcile` is about twice that: ~39,000 worklogs against ~40,700 time entries.

## Build
Pick the design that keeps memory bounded and is generic:
- **(c) reverse direction per stored page (recommended):** page the stored objects (100 at a time), and ask the provider whether each still exists, in batches (Jira: JQL `key in (...)`; Tempo: the worklog ids). Mark the missing ones. Memory is one page.
- **(a) a sub-flow per scope** (per project, per month), each anti-joining its own slice.
- **(b) an engine streaming anti-join** that keeps only keys (strings), with counts and a sample in the run log.
Whichever you pick, a reconcile on this data size runs under a few hundred MB, and its dry run reports what it would mark deleted, with a sample.
- **Tests:** a synthetic reconcile over 50,000 keys runs in bounded memory (assert the batched calls); deleted ones are marked, present ones are untouched.
- **Coordinate** with iafc-run-log-size: no step may hold full item lists of this size in the run log.

When the PR(s) are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-reconcile-chunked`, say finished.
