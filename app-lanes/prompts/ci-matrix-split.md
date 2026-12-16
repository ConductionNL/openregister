# Lane ci-matrix-split (Ruben, 16 Dec 2026): small matrix on main, full matrix towards beta and stable

Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first (no AI trailers, no [skip ci], one PR in ConductionNL/.github from feature/ci-matrix-split to main; only Ruben merges .github, so end with 'MERGE PLEASE (Ruben) .github#<n>').

## Ruben's rule
- Every pull request INTO main and every push ON main: the PHPUnit matrix is ONLY the newest PHP version x the newest Nextcloud branch the app declares, on ONE database.
- Pull requests and pushes towards beta and towards stable* (main -> beta, main -> stable*): the FULL matrix (every php-test-versions entry x the declared Nextcloud range x every database leg).
Why: 801 workflow runs were queued against ~160 running on 16 Dec 06:20Z; openregister alone runs 8 to 12 PHP x NC x database combinations per PR. Breadth moves to the release line, where it belongs.

## Where
`.github/workflows/quality.yml` already has the mechanism, opt-in: `reduce-pr-matrix` (default false) and `reduce-pr-base-branches` (default ["development"]). The same condition appears in five places (around lines 4154 php-version, 4173 nextcloud-ref, 5292 GROUP_PHP, 5293 GROUP_NEXTCLOUD, 5536 COVERAGE_LEG):
`inputs.reduce-pr-matrix && github.event_name == 'pull_request' && contains(fromJSON(inputs.reduce-pr-base-branches), github.base_ref)`.
Change it so that:
1. The reduction applies by default (no opt-in needed) when (event is pull_request AND base_ref is main) OR (event is push AND ref is refs/heads/main). Keep `development` in the list for nextcloud-vue, the one repo still on development. Keep a way for one app to opt OUT (an input that forces the full matrix), default off.
2. The reduced PHP version is the NEWEST entry of php-test-versions (highest version), not the primary php-version. Derive it with a small step or a fromJSON expression; do not hard-code a version.
3. The reduced Nextcloud is the newest declared branch (`needs.nextcloud-matrix.outputs.single-server` today; verify that is the newest and not the oldest).
4. beta, stable*, workflow_dispatch and schedule keep the full matrix.
5. Databases (Ruben, 16 Dec, added): the extra database legs are a release check too. On main (PRs into main, pushes on main) PHPUnit runs on the single primary `database` input only: database-test-matrix collapses to that one database and database-install-matrix legs are skipped. Towards beta and stable* (and on dispatch/schedule) every database-test-matrix and database-install-matrix leg runs as today.
6. The coverage leg must still exist on the reduced matrix (it runs on the newest PHP now, so check COVERAGE_LEG logic and the coverage gate that reads it).
7. Update the input descriptions to the new behaviour.

## Document it
- New ADR `openspec/architecture/adr-142-ci-matrix-small-on-main-full-towards-release.md` (follow ADR-141's format): the rule, why (the queue numbers above), what runs where (a small table: event x base -> matrix), the opt-out, and that version drift is caught on the release line and by the weekly full run that ADR-141's caller schedules.
- One paragraph in docs/claude (the CI or testing doc that describes quality.yml) pointing to ADR-142.

## Verify
Parse the YAML; run the workflow's own self-tests if there are any; write in the PR body the expected matrix for: PR into main, push to main, PR into beta, PR into stable2.1, dispatch. If actionlint is available, run it on quality.yml.

Touch accounts/done/ci-matrix-split when the PR is open.
