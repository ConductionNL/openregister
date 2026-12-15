# lint-main: make the PR-only lint check pass on main (one app per lane)

Args: LANE, REPO. Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first.

The `lint-check` workflow (and on some apps `validate`) runs only on pull requests, so main is never checked by it, yet every PR to main, including the daily feature/test-coverage promotion, inherits its red and is held by the coordinator's no-new-red gate. Your one job: make it exit 0 on main.

1. Clone ConductionNL/$REPO, branch `feature/fix-lint-main` from main (if it exists on the remote, merge main into it and continue).
2. `npm ci`, then run exactly what `.github/workflows/pull-request-lint-check.yaml` runs (read it; usually `npm run lint`). Fix ERRORS only (warnings may stay unless the workflow uses --max-warnings): prefer `npx eslint --fix <file>` on the reported files, then hand-fix the rest. No rule disables, no changes to the eslint config, no unrelated files.
3. Rerun the exact command until it exits 0. Run the touched files' unit tests if any.
4. Commit (conventional commit, `Assisted-by: ClaudeCode:<model>` trailer, no Co-Authored-By, no Signed-off-by, no [skip ci]), push, open the PR to main, and add one queue line: `- <UTC> $LANE (pool <worker>) MERGE PLEASE ConductionNL/$REPO#<n> <sha8> (base main, feature/fix-lint-main): lint-check exits 0 locally`.
5. Touch accounts/done/$LANE and end. If the repo's lint is already green on main, touch done and end.
