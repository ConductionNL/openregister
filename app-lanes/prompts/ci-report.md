# Lane ci-report-<part> (Ruben, 17 Dec 2026): the CI backlog report's remaining fixes

Read accounts/WORKER.md first. Background: a colleague's 24-hour measurement (15-16 Dec) of ConductionNL Actions: ~815 runner-hours/day, 45% of runs cancelled, Code Quality 62% of runner time, a failing run ~140 runner-minutes over ~39 jobs. Since then ADR-142/144/145, ci-trim and draft-no-ci landed. These are the items still open. Ruben merges ConductionNL/.github: end .github PRs with 'MERGE PLEASE (Ruben) .github#<n>'. One PR per concern.

## PART=github (ConductionNL/.github)
1. Remove the Supersession watch job from quality.yml (it sleeps 60 s and polls while holding a runner slot, ~19 runner-min per full run, ~70 runner-h/day). Replace it with a cheap 'is there a newer run for this ref?' check as the first step of each expensive job, exiting early when superseded.
2. Staging (Ruben approved): PHPUnit, Hydra Gates and any remaining heavy job start only after lint, static analysis (phpcs, phpstan/psalm, phpmd) and frontend unit tests succeeded (`needs:` plus success conditions). Where more than one PHPUnit leg runs (towards releases), run one canary leg first and the rest only when it passes; keep fail-fast: false on the legs that do run (the comments call it load-bearing). Skipped jobs must report so required checks are satisfied.
3. Backport (shared backport.yml): every pull_request_target run fails at startup ('workflow file issue', 823/day). Find the faulty line and fix it; if it cannot be fixed quickly, make the caller trigger only on the label/comment it actually needs.
4. Release template (templates/app-workflows release.yml and the reusable release workflow): concurrency group per branch with cancel-in-progress: false, so a burst of merges yields one release, not one per merge; checkout with filter: blob:none.
Run quality-selftest / test-tier-gating-fixture and the existing self-tests in .github; roll staging out on one busy app first if a fixture allows it.

## PART=apps (fleet apps + nextcloud-vue; one PR per repo, feature/ci-report)
1. merge-hygiene.yml: shallow clone (fetch-depth: 2 plus the base ref) instead of full history; it only greps for conflict markers and lints PHP. Target under 1 runner-minute.
2. release.yml: concurrency per branch, cancel-in-progress: false; blob-less checkout.
3. nextcloud-vue release.yml: one job instead of two (install once; no lint, the PR gate already enforces it; no second build if prepublishOnly builds), concurrency per branch.
4. openregister: give its extra PR suites (Dark PHPUnit, Richdocuments Contract, Files Antivirus Contract, Object write budget, Modularity, api-test-coverage) the same changed-paths decision Code Quality uses, inside the job (not paths:), so docs-only pushes start none of them; skip drafts.
Read back every file; YAML must parse. Touch accounts/done/$LANE when your PRs are open.
