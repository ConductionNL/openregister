# Lane remaining-work-<part> (Ruben, 19 Dec 2026): how much performance and coverage work is really left

Read accounts/WORKER.md first. Ruben wants to know the real amount of work left, so we can estimate time to done. This lane only measures and cleans up lists; it builds nothing. Write your result to accounts/remaining-work/<part>.md and the numbers to accounts/remaining-work/<part>.json, then touch accounts/done/$LANE.

## PART=perf (PERF-HANDOFF.md, about 703 open items)
The checklist was written 24 Nov to 8 Dec; 220 items were added on 12 Dec; almost nothing was ticked off since. For every open `- [ ]` item:
1. Check main of the repo it names (and nextcloud-vue development): is it already done (the code, a merged PR, a measurement in a later section)? Then tick it `[x]` and add `(done: <PR or sha>, checked 19 Dec)`.
2. Is it obsolete (the page, component or budget rule no longer exists, or a later item replaces it)? Tick it and add `(obsolete: <why>, 19 Dec)`.
3. Otherwise leave it open and add a size tag: `[S]` under an hour, `[M]` a lane run, `[L]` several runs, plus `[laptop]` if it needs a local measurement.
Commit PERF-HANDOFF.md in batches. The JSON holds: per repo the count of open items by size, done-now, obsolete-now, and laptop-only. Never delete lines.

## PART=cov (test coverage, all 20 fleet apps)
For each app on main:
1. Unit: line coverage % of the latest completed PHPUnit coverage run (or run `phpunit --coverage-text` on a fresh clone if CI does not publish it), and the number of lib/ classes with no test at all.
2. Scenarios: openspec scenarios on main covered by a Playwright test or a reason-bearing `@e2e exclude`, versus the total (the gate-19 counting, using the checker in ConductionNL/.github hydra-gates).
3. Frontend: vitest/jest coverage % if the app publishes one.
4. Estimate the work left per app in lane runs (a run covers about 3 to 8 scenarios or 5 to 15 classes; take the average of the last cov-* lane results in accounts/lastrun).
The JSON holds per app: unit_line_pct, untested_classes, scenarios_covered, scenarios_total, frontend_pct, est_runs_left. Run apps in parallel clones; keep logs under your own clone directory.

Both parts: plain prose, no em-dashes. Say clearly what you measured and what you estimated.
