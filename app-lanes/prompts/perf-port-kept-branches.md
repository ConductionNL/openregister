# Lane perf-port-kept-branches (from branch-triage-rest, cc-8, 16 Dec 2026)

branch-triage-rest has re-checked these branches every run since 15 Dec and keeps them, because each is a real performance change that is not on main and needs a stack to measure. This lane does that measurement and ends their life either way. Rules: accounts/WORKER.md, accounts/BRANCH-MODEL.md (performance work goes to `feature/performance`, which you merge yourself with a merge commit after verifying). Never write timing numbers on this public branch, in commits or in PR text: relative wording only, numbers in your private notes at most.

Branches (oldest first), with what branch-triage found:
1. launchpad `cloud/perf-k1-mount-after-first-frame` (c8b5f8d9f, b84412aa6): adds `mountAfterFirstFrame` to src/utils/firstPaintHandover.js and calls it in src/main.js. main has neither (main mounts with `app.mount('#workspace-vue')` directly and reworked the first-paint hand-over in launchpad#4413), so it conflicts in src/main.js and firstPaintHandover.js.
2. launchpad `cloud/perf-k1-reach-mounts-at-once` (a102f53df): adds `inFirstReach` to src/utils/firstViewport.js so widgets within one viewport height below the first screen mount in the first render. Not on main; conflicts in WidgetWrapper.vue and firstViewport.js.
3. dossiq `cloud/perf-k1-boot-reads-with-the-page`: PageBootReads, not on main.

For each:
- Build the stack (app-lanes/prompts/cov-lane.md 'Your Nextcloud stack'; /opt/nextcloud-34 or accounts/ENV-INSTALL.sh) with the app on feature/performance.
- Re-apply the change on a branch cut from the latest `feature/performance` (merge main into it first if behind), resolving the conflicts against main's current design, not by restoring the old files.
- Measure the page's first paint / first widget render (Playwright, same page, several runs each, with and without the change).
- Faster: run the app's unit tests and lint, merge into feature/performance with a merge commit, push. No gain or slower: drop it.
- Either way add the old cloud branch to accounts/triage/DELETE-PENDING.txt (`<repo> <branch> <reason>`), remove its line from accounts/triage/<repo>.txt, and log one line in app-lanes/log/perf-port-kept-branches.md.

The lane is finished when all three are decided; then say so, so the worker creates accounts/done/perf-port-kept-branches.
