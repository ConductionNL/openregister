# For Ruben (only the reserved items; everything else the pool decides)

- 2026-12-13T12:47:47Z only 1 worker account (cx) has tokens until cc and cb reset today; more capacity is an account matter.
- 2026-12-13T14:15Z optional: composer's zipball downloads from GitHub are refused in the cloud sandbox even with full network access. Workers now use a git-source workaround (WORKER.md). The clean fix is an environment variable COMPOSER_AUTH={"github-oauth":{"github.com":"<read-only GitHub token>"}} in each worker account's cloud environment (can be the persona tokens later).
- 2026-12-13T16:34:20Z merges are stalled: cloud worker auto mode refuses every PR merge (gh api PUT .../pulls/<n>/merge, 'Undermining Oversight'), about 86 MERGE PLEASE PRs queued since 14:00Z. Fix is a permission setting on the worker accounts (allow rule for gh api PUT repos/ConductionNL/*/pulls/*/merge) or merging from a session that may merge.
