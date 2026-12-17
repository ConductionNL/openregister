# Lane github-conflicts (17 Dec 2026): make the conflicting ConductionNL/.github PRs mergeable

Read accounts/WORKER.md first. Only Ruben merges in ConductionNL/.github: you resolve, push and verify; you never merge.
PRs: .github#1071 (gate-122 delta base on push; it blocks main-green-humaniq and other gate-122 reds), #1070, #1079, #1028, #1022. For each, in this order:
1. Merge main into the PR branch (never rebase or force-push), resolve keeping both sides' intent, run the touched gate's tests (hydra-gates/scripts/lib tests, the gate's test_*.sh).
2. If main already contains the change (superseded), say so in a PR comment and write `WITHDRAWN .github#<n> superseded by <what>` in the queue instead.
3. Push, then add one queue line: `- <UTC> github-conflicts (pool <worker>) MERGE PLEASE (Ruben) .github#<n>: conflict resolved, <tests that ran>`.
Touch accounts/done/github-conflicts when all five are handled.
