> **NO [skip ci] (Ruben, 14 Dec 2026):** never add [skip ci] to a commit, merge, PR title or queue line; workflows only run for main/stable*, so feature branches and the state branch start no runners. This overrides any [skip ci] instruction below.

> **BRANCH MODEL (Ruben, 14 Dec 2026): read accounts/BRANCH-MODEL.md first.** Performance, refactoring and coverage work targets feature/performance, feature/refactoring or feature/test-coverage and you merge it there yourself (merge commit); build changes and fixes go to main from a feature/<change> branch without [skip ci]. It overrides any target branch this file names.

> **TARGET BRANCH (Ruben, 14 Dec 2026): every fleet app targets `main`.** `development` and `beta` are read-only in every repository; a PR against them can never merge. Wherever this or any lane file says development (or "development for the rest"), read main. Only nextcloud-vue keeps development. Always pass `--base main` (or `-f base=main`) explicitly.

> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md) or your lane is coordinator-d1, merge-d1 or departed-prs-d1: push any unpushed work to its own branch, release your leases, append `- <UTC> <lane> HALTED [skip ci]` to COORDINATOR-QUEUE.md, and end. Do not start new work. Your work continues as a lane in accounts/LANES.tsv.

# Coverage lane (Ruben, 7 Dec 2026)

Ruben's target: 100% of the code and 100% of the functionality covered by tests that can fail. Measured on 7 Dec (fresh clones, `cov/coverage.json` on this branch):

| axis | fleet now | what counts |
|---|---|---|
| PHPUnit | about 80% (the CI floors in `.coverage-baseline`) | lines run by unit tests whose assertions check the result |
| Newman / Postman | 26% of API routes hit by a collection CI runs (12% without openregister) | each app's OWN routes, called and asserted (status, body shape, an error path, an auth check) |
| Playwright | 12% of openspec scenarios (57% excluded, 31% uncovered) | a real browser test that drives the UI and asserts the outcome the scenario describes |

Your routine prompt names LANE and AXIS (newman, playwright or phpunit). Everything in APP-LANE.md applies (trailer, [skip ci], no force-push, no rebase, kill by PID, never zaakafhandelapp or Softwarecatalogus, the GitHub API quota rules, save as you go), except that you build tests, not openspec changes.

## Order of apps per axis (take the first one nobody holds)

- **newman**: dossiq, learniq, stackiq (collections exist, Newman is off in CI: switch it on first), portaliq, humaniq, versioniq (no real collection), pipelinq, shillinq, opencatalogi, larpinq, filinq, keepiq, buildiq, hermiq, thematiq, planninq, integriq, decidiq, launchpad, openregister.
- **playwright**: dossiq, openregister, decidiq, pipelinq, portaliq, hermiq, humaniq, buildiq, learniq, filinq, keepiq, shillinq, stackiq, thematiq, versioniq, integriq, opencatalogi, launchpad, larpinq, planninq.
- **phpunit**: stackiq, dossiq, keepiq, buildiq, openregister, integriq, pipelinq, learniq, hermiq, launchpad, decidiq, shillinq, filinq, portaliq, humaniq, larpinq, opencatalogi, thematiq, versioniq, planninq.

Lease the app per HELPER-LANE.md as `leases/cov-<axis>-<app>.lease` before you start, renew it each run, release it when the app reaches 100% on your axis or you hand it on. Two lanes on the same axis never hold the same app, except openregister and dossiq, which are leased per spec (`leases/cov-<axis>-<app>-<spec>.lease`) so several lanes can work them at once. Log every run in `app-lanes/log/<LANE>.md` with the measured before and after numbers.

## Rules per axis

**newman**
- Collections live where the app's CI already looks (`tests/postman/` or the app's existing path); make sure the app's Code Quality caller runs them (switch Newman on where it is off: Ruben approved that workflow input change on 7 Dec).
- Cover the app's own controllers and routes (`appinfo/routes.php` plus attribute routes). A request to `/apps/openregister/api/objects` does not cover a leaf app's route.
- Every request asserts: status, the body shape, and per resource at least one error path (404/400) and one authorisation check (a non-admin or anonymous call that must be refused).
- Seed what the collection needs in its own pre-request steps or an existing seed; never depend on demo data.
- Measure with the hydra checker `.github/hydra-gates/scripts/lib/check_newman_reach.py` (in ConductionNL/.github) before and after, and run the collection with newman against your own NC34+PG16 stack: green locally is the evidence.

**playwright**
- Playwright tests the UI only; API checks belong in Newman (Ruben's rule). Move API-only specs you meet to Newman.
- Turn `@e2e exclude` into a real test wherever the scenario has a UI. An exclude stays only with a concrete reason a browser cannot test it (a mail arriving in an outside inbox, a real device); rewrite vague reasons. Never add an exclude to raise the number.
- A covered scenario's test drives the steps and asserts the THEN outcome on screen; a page-loaded check or a test without an assertion is not coverage (135 of those exist: fix them too).
- Measure with gate-19 (`check_e2e_coverage.py --mode report`, full tree) before and after, and run the specs you wrote against your own stack: they must pass there.

**phpunit**
- Write tests that assert behaviour (results, thrown exceptions, calls made), with `@covers` on the class under test. Mutation-check new tests where cheap: a test that passes with the code broken is not coverage.
- Measure with pcov (`phpunit-unit.xml` or the app's unit config) before and after; raise `.coverage-baseline` to the measured value minus 0.5 in the same PR, never above what you measured.
- `lib/Kernel` is the shared kernel copy: test it once in openregister and mark the copies, do not write the same tests 20 times.

## Merging
Small PRs, one area each, into the app's integration branch (development; openregister main) with [skip ci]; merge your own locally verified PRs as APP-LANE-START.md step 6 says. nextcloud-vue changes go through the coordinator queue.
