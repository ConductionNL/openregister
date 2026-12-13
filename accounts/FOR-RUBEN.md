# For Ruben (only the reserved items; everything else the pool decides)

- 2026-12-13T12:47:47Z only 1 worker account (cx) has tokens until cc and cb reset today; more capacity is an account matter.
- 2026-12-13T14:15Z optional: composer's zipball downloads from GitHub are refused in the cloud sandbox even with full network access. Workers now use a git-source workaround (WORKER.md). The clean fix is an environment variable COMPOSER_AUTH={"github-oauth":{"github.com":"<read-only GitHub token>"}} in each worker account's cloud environment (can be the persona tokens later).
