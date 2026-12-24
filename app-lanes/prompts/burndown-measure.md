# Lane burndown-measure (Ruben, 18 Dec 2026): daily measurement for the Fleet Burndown dashboard

Read accounts/WORKER.md first. Run once a day (EVERY=1440). Measure, then overwrite the three files in accounts/burndown/ on the state branch and push. The laptop coordinator uploads them to the dashboard. Keep the exact JSON shapes already in those files (`{"rows": [...]}`), one row per app or per date, so the page keeps reading them.

Fleet apps (20): openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq. REST only (`gh api`), no GraphQL.

1. apps.json, per app:
   - `open_changes`: directories in openspec/changes on main, minus `archive`.
   - `main`: conclusion of the latest completed ci.yml (code-quality.yml until 18 Dec; the ADR-141 workflow sync renamed it) run on main (`green` for success, `red` for failure, else the conclusion word).
   - `red_jobs`: the failed jobs of that run, with the "quality / " prefix and any " (...)" suffix removed, unique, without "Quality Report", joined with ", ".
   - `maintainability`: the overall value in the app's committed .maintainability-floor.json on main.
2. history.json: keep every existing row; set today's row (UTC date) and correct yesterday's:
   - `changes_archived`: per date, the count of openspec/changes/archive folders across the 20 apps whose name starts with that date.
   - `prs_merged`: `gh api "search/issues?q=org:ConductionNL+is:pr+is:merged+merged:<date>" --jq .total_count` (yesterday is final; today is partial, leave it null).
   - `lane_passes`: lines containing " end " in accounts/heartbeat/*.log for that date (yesterday final; today null).
   - `green_apps`: today's count of apps with main green.
3. snapshot.json, one row:
   - `measured`: today's date.
   - `open_changes`: the sum over the apps.
   - `apps_total`: 20.
   - `apps_green`: the count of green apps.
   - `perf_open` and `perf_done`: the counts of `- [ ]` and `- [x]` lines in PERF-HANDOFF.md.

Validate each file with `python3 -m json.tool` before pushing. Commit `burndown: measurement <date>` and push. Write `- <UTC> burndown-measure (pool <worker>) BURNDOWN READY <date>` in COORDINATOR-QUEUE.md. Never touch the dashboard yourself.

## Coverage (added 19 Dec 2026)
Add to every row of apps.json, per app:
- `unit_line_coverage`: line coverage % of the latest completed PHPUnit coverage run on main (the coverage report or the job summary of ci.yml (code-quality.yml until 18 Dec; the ADR-141 workflow sync renamed it)); null if no run reports it.
- `e2e_scenarios_covered` and `e2e_scenarios_total`: openspec scenarios on main referenced by a Playwright test or a reason-bearing `@e2e exclude`, versus all scenarios (the gate-19 counting; run the gate-19 checker from ConductionNL/.github hydra-gates over a fresh clone).
Add to snapshot.json: `unit_line_coverage_avg` (mean over apps that report one) and `e2e_scenarios_covered` / `e2e_scenarios_total` summed over the fleet. Add the same two fleet figures to today's row in history.json.
