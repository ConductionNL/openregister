# Lane WSP4: a Workspace-specific allowance, and the dev.129 bump (Ruben, 14 Dec 2026)

Ruben decided (14 Dec 2026, AskUserQuestion to the coordinator apps-extra-27): give launchpad's Workspace page its own ADR-124 allowance of about 400 ms in budget.json. That's the mount cost of a dashboard host. The budget goes green and still catches regressions. Other pages keep the default allowance.

## Background
Lanes WSP, WSP2 and WSP3: `log/WSP*.md` on ConductionNL/openregister branch `kvk-demo/state`.
- The floor was rebased in launchpad#4329.
- nextcloud-vue#3568 (dev.129) measures "usable" in the page, so Playwright polling no longer counts.
- With the fair measurement, Workspace is about +372 ms over the floor (allowance 150): launchpad eval+mount ~205 ms, GC ~80 ms, first-load reads ~85 ms.
- launchpad#4337 (branch `chore/nextcloud-vue-dev129-wsp3`) pins nextcloud-vue 2.312.0-dev.129. It is OPEN, not merged. Its e2e had 4 reds that main does not have:
  - manifest-cached-per-user "a warm reload does not ask for the manifest";
  - widgets-nc-widget "horizontal mode renders wrapping ~120px cards";
  - container-tile-sorting "forget my usage";
  - launchpad-spend-analytics-widget REQ-SAW-005.

## Do
1. **The dev.129 bump first.** The Workspace budget is only fair with dev.129's page-side "usable".
   - Bring #4337 up to main (merge main into it, never rebase).
   - Classify each of the 4 reds: a real dev.128 → dev.129 regression (fix it in launchpad, or report the nextcloud-vue cause with a nextcloud-vue PR, base development, never merged by you, MERGE PLEASE in COORDINATOR-QUEUE.md on sig-pipeline/state), a stale test, or flaky (retry before you call it that).
2. **The allowance.** In launchpad's budget.json (or wherever the ADR-124 allowance per page is configured; read nextcloud-vue testing/performance.js for the schema), set the Workspace page's allowance to the smallest round value that passes today's runs reliably, about 400 ms. Add a one-line comment that says it covers a dashboard host's mount cost, and cite this decision. Don't change other pages or the floor.
3. **Prove** both in launchpad Code Quality cloud runs. Before dispatching, check that `PLAYWRIGHT_BASE_URL=http://127.0.0.1:9 npx playwright test --list` loads and that `npx -y npm@11 ci --ignore-scripts --dry-run` passes on openregister main.
   - Merge when the Workspace budget specs are green and there are no new reds against main: `gh pr merge <n> -R ConductionNL/launchpad --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`.
   - When a run is still going, write accounts/waiting/WSP4 and leave the lane.
4. **Log** in `log/WSP4.md` on `kvk-demo/state`. When the Workspace budget is green on launchpad main, end the log with DONE (with the numbers) and create accounts/done/WSP4.

## Rules
- No Co-Authored-By, no Signed-off-by.
- Never touch ConductionNL/.github.
- Kill processes by PID only. Keep gh calls few.

## Proving on a moving main (coordinator, 14 Dec 2026)
Runs on `main` (49274213502, 49279267860) were cancelled before they got a runner, because every new push to main cancels the previous Code Quality run. Don't prove on main. Instead:
1. Push a branch `ci/wsp4-budget-proof` at the current `origin/main` head (it carries dev.130 and the Workspace exception 600/700).
2. Dispatch Code Quality on it: `gh workflow run code-quality.yml -R ConductionNL/launchpad --ref ci/wsp4-budget-proof`. A separate ref isn't cancelled by main pushes.
3. Read the Workspace budget spec and workspace-first-paint from that run.
4. If green, write DONE with the numbers, and delete the proof branch.
