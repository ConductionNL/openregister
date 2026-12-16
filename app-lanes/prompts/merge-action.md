# Lane merge-action (Ruben, 16 Dec 2026): the pool merge loop as a scheduled GitHub Action

Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first. One PR in ConductionNL/.github from feature/merge-action to main; only Ruben merges .github, so end with 'MERGE PLEASE (Ruben) .github#<n>'.

Why: the merge loop (bin/pool-merge.sh + bin/no-new-red.sh on this state branch) ran in cloud routines, but the cloud session's safety check blocks admin merges past branch protection at random, and the laptop is not always on. Ruben chose a scheduled GitHub Action: deterministic, no model in the loop.

Build `.github/workflows/pool-merge.yml` in ConductionNL/.github:
- schedule every 30 minutes (minutes 13 and 43) plus workflow_dispatch; concurrency group pool-merge, cancel-in-progress false.
- checks out ConductionNL/openregister branch sig-pipeline/state and runs its bin/pool-merge.sh with `GH_TOKEN: ${{ secrets.POOL_MERGE_TOKEN }}` (REST only already). The script commits one 'coordinator (pool merge) MERGED' line to COORDINATOR-QUEUE.md and pushes the state branch: give the job a git identity (Ruben van der Linde <ruben@conduction.nl>) and push with the same token.
- the same scope and rules as the script (do not change pool-merge.sh's logic here; if it needs an Actions-specific tweak, e.g. flock on /tmp, make it a separate small commit to the state branch and say so).
- a job summary with the script's summary lines.
- if POOL_MERGE_TOKEN is missing, fail with a clear message and do nothing.
Document it in docs/claude (where the fleet's CI is described): what it merges, the token it needs (a fine-grained token of an org admin, or a GitHub App added as a bypass actor on the main rulesets, with contents/pull-requests write on the fleet repos and contents write on openregister for the state branch), and how to pause it (disable the workflow).
Touch accounts/done/merge-action when the PR is open.
