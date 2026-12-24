# Lane or-dependabot-parse5-1222: parse5 in openregister docs (follow-up to or-dependabot-alerts-1222)

Read accounts/WORKER.md first. Repository ConductionNL/openregister. Dependabot alert #657 (parse5, high, `docs/package-lock.json`) now has a fixed version, 8.1.1; it had none when lane or-dependabot-alerts-1222 ran.

If openregister#16749 is still open: add the fix to its branch `feature/fix-dependabot-alerts-1222` (merge origin/main in first). If #16749 has merged: branch `feature/fix-dependabot-parse5-1222` from origin/main and open a PR to main with `MERGE PLEASE`, no `[skip ci]`, non-draft. Never merge yourself.

Raise parse5 to 8.1.1 or later in `docs/` with `npm update parse5` or an `overrides` entry, never `npm audit fix --force`. Verify: in docs/, `npm ci && npm run build`, and `npm audit` before and after. Commits: Conventional Commits, no trailers of any kind. Own clone; kill by PID only.

Also on #16749: `quality / Frontend Check (format)` failed there (22 Dec, head 0ab06d678). Find out whether the lockfile change caused it (run the repo's format script locally); fix it if so, otherwise name the inherited cause in the PR body.

Hand back: append `<UTC> or-dependabot-parse5-1222 (pool <worker>) READY openregister#<pr> <sha> (parse5 <old> -> <new>)` to accounts/COORDINATOR-QUEUE.md, then say finished.
