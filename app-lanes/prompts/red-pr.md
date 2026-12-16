# Lane red-pr-<group> (Ruben, 16 Dec 2026): make held PRs mergeable

Args: LANE, REPOS (comma list). Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first (no AI trailers, no [skip ci], never rebase or force-push, REST only: no gh pr commands in the cloud).

accounts/merge-holds.txt (rewritten by every pool merge run) lists the PRs the merge held: `<repo>#<n> new red: <checks>` or `<repo>#<n> not mergeable (CONFLICTING)`. Take the entries for your REPOS, oldest PR first, and for each:
1. Merge main into the PR branch first (never rebase): a lot of 'new red' is only an old main. Resolve conflicts keeping both sides' intent; for generated files (lock files, component maps, l10n) regenerate rather than hand-merge.
2. Read the failing job's real error (gh api .../actions/jobs/<id>/logs), not the step script. Fix what the PR itself broke, in the PR branch. A red that main also has is not yours: leave it.
3. Run the touched tests / the failing tool locally. Push. Note in the PR body what you fixed.
4. If a PR is obsolete (superseded by later work, its change already on main), close it with a short comment instead.
5. If it needs a decision, leave it as a draft is not possible from the cloud: write `WITHDRAWN <repo>#<n> <why>` in the queue so the merge skips it, and a QUESTION line.
Work through as many as fit in your run (chain per WORKER.md step 6). Never touch ConductionNL/.github PRs (Ruben's). End the run with one heartbeat line: `<lane> fixed <n>, closed <n>, withdrawn <n>`.
