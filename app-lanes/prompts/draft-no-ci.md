# Lane draft-no-ci-<part> (Ruben, 16 Dec 2026): drafts run no CI; becoming ready runs it all

Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first (no AI trailers, no [skip ci]).

Ruben: draft PRs are work in progress and must not start CI/CD; when a PR becomes a real (ready) PR, the full CI runs. Today: quality.yml gives drafts a 'quick lane' (lines ~849-916), every other workflow runs fully on drafts (CodeQL, lint-check, validate, deploy, merge-hygiene, branch-protection), and the app callers listen to pull_request without `ready_for_review`, so undrafting starts nothing.

## PART=github (ConductionNL/.github; only Ruben merges .github: end with 'MERGE PLEASE (Ruben) .github#<n>')
1. quality.yml: a draft PR runs NOTHING (no quick lane): the route job exits early for drafts (keep reading the draft state live, as now) and every other job is skipped; required checks must report 'skipped' (not pending) so nothing waits on them. A ready PR runs as today (ADR-142 matrix rules).
2. Every reusable workflow in .github that app callers use on pull_request (branch-protection, merge-hygiene, codeql, lint-check if central, spec-validation, documentation/deploy if central): same rule, skip on drafts.
3. The canonical caller templates (templates/app-workflows/*.yml, ADR-141): pull_request types [opened, synchronize, reopened, ready_for_review] and a job-level `if: github.event.pull_request.draft != true` (pull_request events only).
4. Document it: a short ADR-144 'draft PRs run no CI' next to ADR-142, and a line in docs/claude testing doc.

## PART=apps (the 20 fleet apps; one PR per app from feature/draft-no-ci to main, non-draft when ready)
In each app's .github/workflows/*.yml with a pull_request trigger: add `types: [opened, synchronize, reopened, ready_for_review]` and on each job (or the calling job) `if: github.event_name != 'pull_request' || github.event.pull_request.draft == false`. Do not change push/schedule/dispatch triggers. Keep the change mechanical; read back every file you changed (YAML must parse; actionlint if available).

Touch accounts/done/$LANE when your PR(s) are open.
