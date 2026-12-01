# PX log
- 2026-12-01 06:34 UTC: run 1 started; cloning kvk-demo, zuiddrecht, design-system main
- 2026-12-01 06:43 UTC: design-system #1290 merged (76ed841): compdiff --chrome (header/nav/appmenu were out of scope, so chrome boards measured nothing), --live-region alone, gate.mjs (high=components, medium=elements, baseline gate). Next: kvk-demo PR (pins env/inputs, thematiq/launchpad buildable from a ref, compdiff step), then zuiddrecht PR + baseline
- 2026-12-01 06:45 UTC: kvk-demo PR #2 open (feat/compdiff): compdiff step after smoke (report only), pins env+inputs, thematiq/launchpad via build-app.sh. Waiting on its Image run; meanwhile zuiddrecht PR
- 2026-12-01 06:46 UTC: zuiddrecht PR #15 open (feat/compdiff): build stage for 5 apps by ref, pins, compdiff gate step (baseline file not yet committed: first run records it). Next: read both PR runs, fix, commit baseline, merge
RUNNING 2026-12-01T07:04:48Z
- 2026-12-01 07:05 UTC: run 2 (lease): both PRs have a 06:57 fix (runner's own Chrome; ubuntu 26.04 Playwright deps failed). Waiting on runs kvk-demo 46594436911, zuiddrecht 46594431843
- 2026-12-01 07:10 UTC: zuiddrecht #15 run works (runner Chrome; ubuntu 26.04 has no Playwright deps). 4 boards refused as stale -> design-system #1291 rebuilt DqHeader/DqSidebar/AppMenu/LpStart (merged). Rerunning both PRs
