# Lane WSP3: the ADR-124 budget measures the page, not the test harness (Ruben, 13 Dec 2026)

Ruben decided (13 Dec 2026, AskUserQuestion to the coordinator apps-extra-27): "fix the measurement first". In nextcloud-vue `testing/performance.js`, measure "usable" with a page-side signal (a PerformanceObserver or `performance.mark` the page records) instead of Playwright locator polling. Playwright's own polling (~110 ms inside the measured window on launchpad's Workspace) must stop counting against every app. Then re-measure launchpad's Workspace and report the remaining gap. This is an approved measurement change; the budget values and allowances stay the same.

## Background
- Lanes WSP and WSP2: `log/WSP.md` and `log/WSP2.md` on ConductionNL/openregister branch `kvk-demo/state`.
- launchpad#4329 (merged) rebased the Workspace floor on a page with the same core scripts. The gap is now about +460 to +646 ms against a 150 ms allowance: launchpad eval+mount ~205 ms, GC ~80 ms, Playwright selector polling inside the window ~110 ms.
- launchpad#4330 (the split, -33 KB) is open and not merged, because its gain was within the noise. Leave it.

## Do
1. **The PR in nextcloud-vue** (base `development`, its default; it releases as `@conduction/nextcloud-vue` -dev versions):
   - make the "usable" point a page-side timestamp: the first time the measured landmark/element is present and visible, recorded in the page (MutationObserver plus `performance.now()`, or the element-timing API), and read back after the fact, not by polling from the test;
   - keep the floor and subject measured the same way;
   - add a unit test for the harness, and document the change in the harness's docs or ADR-124 note.
2. **NEVER merge nextcloud-vue yourself.** Write `MERGE PLEASE nextcloud-vue#<n> (<title>, head <sha>, needs a -dev release for launchpad)` in `COORDINATOR-QUEUE.md` on `sig-pipeline/state`. Then write `accounts/waiting/WSP3` = "<UTC> waiting on nextcloud-vue#<n> merge + release", and leave the lane.
3. **Re-measure.** When the release is out (check with `npm view @conduction/nextcloud-vue dist-tags.dev`), bump launchpad to that exact version in a small PR. Prove it with one launchpad Code Quality run, and merge it if vitest, lint and the e2e specs are green: `gh pr merge <n> -R ConductionNL/launchpad --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`.
4. **Report** the Workspace numbers (floor, total, gap) before and after in `log/WSP3.md` on `kvk-demo/state`.
   - If the budget is green: end with DONE.
   - If not: end with DONE and the remaining gap broken down, so Ruben can choose between a lean Workspace entry and a Workspace-specific allowance.
   - Create `accounts/done/WSP3`.

## Rules
- No Co-Authored-By, no Signed-off-by.
- Never touch ConductionNL/.github.
- Kill processes by PID only. Keep gh calls few.
- Before any launchpad dispatch: `PLAYWRIGHT_BASE_URL=http://127.0.0.1:9 npx playwright test --list` loads, and `npx -y npm@11 ci --ignore-scripts --dry-run` on openregister main passes.
