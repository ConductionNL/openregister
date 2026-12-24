# Lane cov-map-<app> (Ruben, 19 Dec 2026): cover the non-browser scenarios with Newman and PHPUnit

Read accounts/WORKER.md first. Args: LANE, REPO. accounts/remaining-work/cov.md (19 Dec) measured 24,350 openspec scenarios on main without a test; one Playwright test each would take about 260 days. Most are API, backend, occ or cross-app scenarios that a browser cannot drive. Ruben's decision: those get Newman (API) or PHPUnit tests; only browser scenarios get Playwright.

Per run, for REPO on a branch from feature/test-coverage (PR into feature/test-coverage, one PR per run):
1. List the uncovered scenarios with the gate-19 checker (ConductionNL/.github hydra-gates), one spec at a time, starting with the spec that has the most.
2. Classify each scenario: BROWSER (a person does it in the UI) or NON-BROWSER (API call, background job, occ command, event, cross-app hook, data rule).
3. NON-BROWSER: find an existing Newman request or PHPUnit test that really exercises the scenario's Given/When/Then (read the test, do not match on names). If one exists, add the scenario reference to that test (`@spec <path>#<scenario>`) and mark the scenario in the spec with `@e2e exclude covered by <test file>::<test name> (<newman|phpunit>)`. If none exists, write the test (Newman collection item for API behaviour, PHPUnit for service logic), run it green, then add the same reference and exclude line. Never exclude a scenario without naming a test that you ran and that asserts the Then.
4. BROWSER: leave them for the cov-pw lanes; list them in accounts/lastrun/$LANE.
5. Mutation check one new test per run (break the code the Then depends on, confirm the test fails, restore).
6. Run the gate-19 checker before and after and write `covered X -> Y` in your end heartbeat. Format what you touch (WORKER.md). Non-draft PR when green locally.
