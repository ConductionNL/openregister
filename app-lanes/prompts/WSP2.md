# Lane WSP2: launchpad Workspace budget, Ruben's decision of 13 Dec 2026

Ruben decided (13 Dec 2026, AskUserQuestion to the coordinator apps-extra-27): do BOTH of these.
1. **Rebase the Workspace floor** on a page that loads the same core Nextcloud scripts, so the ADR-124 budget measures launchpad's own cost, not core's.
2. **Split launchpad-main.js** (3.08 MB minified) so the entry holds only the Workspace shell plus the on-screen widgets; everything else loads on demand.

## Background (read first)
- Lane WSP's findings: `log/WSP.md` on ConductionNL/openregister branch `kvk-demo/state` (clone `--depth 1 --single-branch --branch kvk-demo/state`). Diagnostic branch `perf/workspace-mount-profile` in launchpad, NEVER merge it; its profiling runs are 49088983961 and 49105913412.
- The gap is ~690 ms over a 781 ms floor:
  - core-main and core-common: ~135 ms;
  - core's unsupported-browser check plus chunk 7883: ~110 ms, on every logged-in page;
  - notifications and user_status: core-owned;
  - launchpad eval plus mount: ~205 ms;
  - GC: ~80 ms;
  - Playwright polling in the window: ~110 ms.
- The budget harness is nextcloud-vue `testing/performance.js`; find where the Workspace floor page is defined (launchpad specs and/or the harness).

## Do
- **Floor.** Make the floor page carry the same core scripts as the Workspace page (for example an empty launchpad-routed page, or a core page that loads the same core bundles), so floor and subject differ only by launchpad's own work.
  - If the change is in launchpad's specs, do it there.
  - If it's in nextcloud-vue, open a nextcloud-vue PR (base `development`) and NEVER merge it. Write `MERGE PLEASE nextcloud-vue#<n>` in COORDINATOR-QUEUE.md on sig-pipeline/state and wait for the release and bump.
  - Document the change and why in the spec (openspec) and in the PR. This was explicitly decided by Ruben.
- **Split.** Measure with build stats, and move non-shell code and off-screen widgets behind dynamic imports. Keep the first-paint shell matching the mounted page to the px (first-paint-shell, responsive-grid-breakpoints and first-paint-subline-and-tiles specs green). No access-rule changes.
- **Prove** each PR in a launchpad Code Quality cloud run.
  - Before dispatching: `PLAYWRIGHT_BASE_URL=http://127.0.0.1:9 npx playwright test --list` loads, and `npx -y npm@11 ci --ignore-scripts --dry-run` on openregister main passes.
  - When a run is still going, write accounts/waiting/WSP2 and leave the lane.
- **Merge** launchpad PRs proven in the cloud (vitest, lint and the e2e specs above green; the Workspace budget green or clearly better): `gh pr merge <n> -R ConductionNL/launchpad --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`.
- **Log** each step with before and after numbers in `log/WSP2.md` on `kvk-demo/state`. When the Workspace budget is green on launchpad main, or a new wall needs Ruben, end the log with DONE and a summary, and create accounts/done/WSP2.

## Rules
- No Co-Authored-By, no Signed-off-by.
- Never touch ConductionNL/.github.
- Kill processes by PID only. Keep gh calls few.
- Generic code, named by what it does.
