# PX log
- 2026-12-01 06:34 UTC: run 1 started; cloning kvk-demo, zuiddrecht, design-system main
- 2026-12-01 06:43 UTC: design-system #1290 merged (76ed841): compdiff --chrome (header/nav/appmenu were out of scope, so chrome boards measured nothing), --live-region alone, gate.mjs (high=components, medium=elements, baseline gate). Next: kvk-demo PR (pins env/inputs, thematiq/launchpad buildable from a ref, compdiff step), then zuiddrecht PR + baseline
- 2026-12-01 06:45 UTC: kvk-demo PR #2 open (feat/compdiff): compdiff step after smoke (report only), pins env+inputs, thematiq/launchpad via build-app.sh. Waiting on its Image run; meanwhile zuiddrecht PR
- 2026-12-01 06:46 UTC: zuiddrecht PR #15 open (feat/compdiff): build stage for 5 apps by ref, pins, compdiff gate step (baseline file not yet committed: first run records it). Next: read both PR runs, fix, commit baseline, merge
RUNNING 2026-12-01T07:04:48Z
- 2026-12-01 07:05 UTC: run 2 (lease): both PRs have a 06:57 fix (runner's own Chrome; ubuntu 26.04 Playwright deps failed). Waiting on runs kvk-demo 46594436911, zuiddrecht 46594431843
- 2026-12-01 07:10 UTC: zuiddrecht #15 run works (runner Chrome; ubuntu 26.04 has no Playwright deps). 4 boards refused as stale -> design-system #1291 rebuilt DqHeader/DqSidebar/AppMenu/LpStart (merged). Rerunning both PRs
- 2026-12-01 07:18 UTC: run 2 yields: run 1 is still active on both PRs (pushed 07:10, after this lease). Run 2 measured on the 06:57 commits: kvk all 7 boards measured (high/medium AppMenu 10/8, Dashboard 9/7, Header 2/1, LpStart 14/8, LpTeamLead 17/8, Sidebar 1/0 with 0 components on both sides: check its --live-region, SignIn 8/9); artifacts are not downloadable from the cloud (blob host blocked), the counts are in the job log. Run 2 pushed nothing.
- 2026-12-01 07:23 UTC: kvk-demo #2 merged (1b7cf86). KvK counts high/medium: Header 2/1, Sidebar 1/0, AppMenu 10/8, SignIn 8/9, Dashboard 9/7, LpStart 14/8, LpTeamLead 17/8. Waiting for main run + zuiddrecht #15 rerun (baseline)
- 2026-12-01 07:27 UTC: zuiddrecht #15 run 46596266238 green, all 9 boards measured; baseline committed (5de67ef): AppMenu 8/7, DqHeader 0/0, DqSidebar 1/0, LpDepartment 15/7, LpIntranet1440 20/8, LpManagement1440 22/8, LpStart 17/5, LpToday 29/11, NcLogin 2/7. Waiting for gated run (checks run-to-run stability), then merge
RUNNING 2026-12-01T07:34:04Z
- 2026-12-01 07:34 UTC: run 3: waiting on zuiddrecht #15 gated run 46598510589 and kvk-demo main run 46598000076; READMEs checked in both
RUNNING 2026-12-01T07:34:26Z
- 2026-12-01 07:43 UTC: zuiddrecht #15 gated run green with identical counts (stable); merged to main 11e3cf2. kvk-demo main run 46598010868 green incl. pixel step + push. Waiting for zuiddrecht main run
- 2026-12-01 07:52 UTC: run 3 yields: the 07:43 run is finishing (zuiddrecht main run 46600640163 in progress); run 3 pushed nothing to the repos
RUNNING 2026-12-01T08:05:25Z
- 2026-12-01 08:08 UTC: zuiddrecht main run 46600640163: pixel gate vs baseline green + reports uploaded (only the Nextcloud image push still running, outside PX scope). kvk-demo main run 46598010868 green incl. pixel step. Both repos measure on main; Zuiddrecht baseline committed. DONE
- 2026-12-01 08:10 UTC: main runs green with the pixel step and image push: kvk-demo 46598000076 (1b7cf86, report only), zuiddrecht 46600640163 (11e3cf2, gated on .github/compdiff/baseline.json, no board above baseline). Known limits: DqHeader/DqSidebar and kvk-Sidebar measure few components (nav lists not recognised as components by compdiff), so they guard weakly. Lanes measure a branch by setting <APP>_REF in image.yml env in a draft PR (README "Pixelmeting"). DONE
- 2026-12-01T10:30Z coordinator: REOPENED (measure header, sidebar and app menu; right user per board), see LANE-PX.md.
RUNNING 2026-12-01T10:30:26Z
- 2026-12-01 10:33 UTC: run 4 (reopen): no local stack (ghcr blobs + quay blocked). Draft dump PRs kvk-demo #13, zuiddrecht #16 print the live chrome DOM; building compdiff chrome part detection on design-system px/chrome-parts
- 2026-12-01 10:44 UTC: design-system px/chrome-parts pushed (chrome.js: role-based header/nav/appmenu parts, pairChrome, state flags, tests green). Zuiddrecht dump PR is #17 (not #16). Waiting on dump runs to tune against live DOM
- 2026-12-01 10:46 UTC: clickIf step added (tour close). Measure drafts: kvk-demo #15 (Dashboard as sanne, tour closed), zuiddrecht #24, both on design-system px/chrome-parts
- 2026-12-01 10:53 UTC: live chrome DOM read from kvk-demo #13; chrome.js adapted (aria-hidden user chip, ::before logo, masked icons, counters beside nav links, unified search button). Real live gaps already visible: 'Handelsregister' is a nav item not a caption, no user role under the name, search drawn as grey pill
- 2026-12-01 10:53 UTC: ALERT zuiddrecht main is RED on the PX baseline gate since #16 (launchpad from source at 812bbd4, merged 09:41 with the gate failing, run 46619037143): LpDepartment high 15->17, LpIntranet1440 20->23, LpManagement1440 22->25. Not a PX change; the launchpad lane must fix or justify before a rebaseline
- 2026-12-01 11:03 UTC: first live measure (kvk-demo #15 run 46629813456): Header 20/15 parts, Sidebar 18/19, AppMenu 41 (tiles missed on live). Fixed tiles, band, counts-as-captions, off-board areas, summarize prefix. design-system draft #1294. AppMenu specs ignore #app-content. Reruns on kvk-demo #15, zuiddrecht #24
RUNNING 2026-12-01T11:04:32Z
- 2026-12-01 11:05 UTC: run 5: zuiddrecht #24 run.sh now prints each board's report in the job log (c55bd48; earlier zuiddrecht run 46629844052 gave counts only: AppMenu 35 board/53 live, DqSidebar paired 3 of 18). Waiting on kvk-demo run 46632731667 and the new zuiddrecht run
