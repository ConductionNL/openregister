# Lane ci-common-e2e (Ruben, 15 Dec 2026: how far from all mains green)

The job 'E2E Tests (Playwright) / E2E Tests' fails on main in 15 of 20 apps (latest completed code-quality run on main, 15 Dec 06:30Z). Find out whether it is one shared cause or per-app findings before anyone fixes it app by app.

1. Read the failing 'E2E Tests (Playwright) / E2E Tests' job logs on main in at least five apps (gh run list --workflow code-quality.yml --branch main --status completed; skip cancelled runs). Read the real error, not the echoed step script (the earlier ci-common lanes were misled by that twice; see accounts/ci-baseline/COMMON.md).
2. If it is shared (the reusable workflow in ConductionNL/.github, the stack, a seed, a common config): fix it at the source. A change in ConductionNL/.github is a PR that only Ruben merges: open it, add 'MERGE PLEASE (Ruben) .github#<n>' to the queue and continue with what can land per app. A per-app change goes to main from feature/fix-ci-e2e-<app>, one PR per app, MERGE PLEASE line each.
3. If it is per-app findings: add one row per app to accounts/ci-baseline/COMMON.md saying so, with the first real error, so the main-green-<app> lanes take it.
4. Record the cause and status in a 'e2e' row of accounts/ci-baseline/COMMON.md. Touch accounts/done/ci-common-e2e when the shared part is fixed or ruled out.
Rules: accounts/WORKER.md, accounts/BRANCH-MODEL.md. No [skip ci].
