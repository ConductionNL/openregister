# Lane launchpad-flaky-specs-1222: make launchpad's load-dependent vitest specs deterministic

Repository: ConductionNL/launchpad (base `main`). Write `Refs #n`, never `Closes`.

## What is flaky (measured on the laptop, 21 Dec 2026, main and nextcloud-vue 2.313.0-dev.3/dev.5 alike)
- `src/components/__tests__/widgetMiniatures.registry.spec.js` > "draws active-filters from its sample with preview and sends no request": fails 2 of 3 runs EVEN ON ITS OWN (`expected 'loading' not to be 'loading'`).
- Under full-suite load (`npx vitest run`), failing intermittently and passing alone: `LaunchpadMoreMenu.spec.js` (the Powered by footer cases; the footer became an on-demand import in 580fa0bd), `ViewsDialogFocus.spec.js`, `ViewsEditorsAndRowActions.spec.js`, `ViewsNavigationAndSave.spec.js`, `ViewsPlacementActions.spec.js`, `NewsWidgetForm.spec.js`, `propDefinitions.golden.spec.js`, `Views.editKeyboardMenu.methods.spec.js`, `Views.failurePaths.methods.spec.js`, `Views.groupTiles.methods.spec.js`, `ViewsAddTiles.spec.js`.

## Reproducing it in a sandbox (laptop, 22 Dec)
A cloud sandbox with free cores runs green (ag-5: 4 full runs). The laptop fails because it is loaded. Recreate that: restrict vitest to one core and add competing load, e.g. `taskset -c 0 npx vitest run src/components/__tests__/widgetMiniatures.registry.spec.js` (fails about 2 of 3 on the laptop on its own), and for the full suite `taskset -c 0,1 npx vitest run` while `yes > /dev/null &` runs on the same cores (kill it by PID afterwards). A spec that only passes on an idle machine is the bug.

## Work
Replace fixed ticks/timeouts with waits on the actual condition (await the dynamic import, `flushPromises` until the async component resolved, `vi.waitFor` on the asserted state). Do not weaken assertions, do not skip or retry tests, do not raise global timeouts.

## Verify
`npx vitest run` five times in a row on a loaded machine: 0 failures each time. Plus lint. Merge on local green (`--admin`, `--match-head-commit`).

## Hand back
`MERGED launchpad#<pr>@<sha> launchpad-flaky-specs-1222 <one line with the 5-run result>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
