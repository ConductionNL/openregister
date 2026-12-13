> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane WSP: launchpad Workspace meets its ADR-124 budget (mount cost)

Ruben (12-13 Dec 2026): decide everything yourself. launchpad (ConductionNL/launchpad) develops on `main`.

## State
- Red on launchpad main: "Workspace is usable within its budget" (nextcloud-vue testing/performance.js) and `tests/e2e/performance.spec.ts:49` (workspace first paint). Everything else on main's e2e is green since 12 Dec (#4274 admin initial state, #4282 first-paint shell, ~20 test fixes).
- Cloud numbers (run 49003979449): Workspace usable 1469 ms vs a 781 ms floor (+688; allowance +150); first useful content 1118 ms (first-paint limit 931 ms).
- It is MOUNT cost, not data: with weather/calendar/activity/manifest answered instantly it stayed the same. Bottleneck: bundle size and parse, Vue mount, render; the main region's largest element attaches about 1 s in.
- Earlier speed lanes left notes and branches: launchpad `archive/2026-12-03/sig-lanes-fast-speed-*` and `archive/2026-11-01/sig-lanes/perf/*`. Read them first; do not redo what was tried.

## Do
1. Profile in CI, not locally: build stats (webpack/vite) for the Workspace entry and its chunks; what loads before first paint; the performance spec's JSON attachment and Playwright trace from a Code Quality run on main. Find the biggest costs.
2. Fix by measurement, one lever per PR: lazy-load widget components not on screen (dynamic import), split heavy libraries out of the entry chunk, defer off-screen widgets until after first paint, remove synchronous work in created/mounted of the shell and Views, cut duplicate nextcloud-vue imports.
3. NEVER relax a budget or change what it measures. Keep the first-paint shell matching the mounted page to the px (first-paint-shell, responsive-grid-breakpoints, first-paint-subline-and-tiles specs). No access-rule changes.
4. Prove with ONE Code Quality dispatch on a proving branch (`gh workflow run code-quality.yml -R ConductionNL/launchpad --ref <branch>`), read once it completes (a few spaced `gh run view` calls; e2e runs in 8 shards, about 45 min). Before dispatching: `PLAYWRIGHT_BASE_URL=http://127.0.0.1:9 npx playwright test --list` must load the suite, and `npx -y npm@11 ci --ignore-scripts --dry-run` must pass on a fresh openregister main clone (if not, regenerate that lock with npm 11 and merge, like openregister #15225).
5. Merge each PR proven in the cloud (Workspace budget green or measurably better with no regressions; vitest and lint green): `gh pr merge <n> -R ConductionNL/launchpad --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`.
6. Log each step in log/WSP.md with before/after numbers; when the budget is green (or you hit a wall that needs Ruben, e.g. an architectural change), write DONE as the last line with a summary.

## Rules
No Co-Authored-By, no Signed-off-by. Never touch ConductionNL/.github. Kill by PID only. Keep gh calls few. Generic code, named by what it does.
