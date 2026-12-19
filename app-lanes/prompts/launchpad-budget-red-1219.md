# Lane launchpad-budget-red-1219 (coordinator, 19 Dec 2026)

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.

Finding: a full CI dispatch on launchpad main bf4329c0 (run 50485363266, 19 Dec 12:25Z, the push runs skip E2E) shows the Workspace speed budget RED, which was green after #4345/#4351/#4403 (allowance 600 ms total, 700 ms first content, Ruben approved):
- performance budget (ADR-124) "Workspace is usable within its budget": 2080 ms median (2080/1979/2305), 968 ms over the 1112 ms floor (max +600).
- performance.spec.ts:63 workspace-first-paint: first useful content 340 ms (limit 300), total 1922 ms (limit 1712).
- Slowest warm-load requests: recommendations/api/v1/recommendations/always 668/638 ms, launchpad widgets/calendar/8/events 509/423 ms, activity/api/v2/activity/self limit=200 431 ms, launchpad api/weather/5 ~420 ms (x3).
Also red in that run: 27 other E2E tests across shards (widgets-nc-widget.spec.ts x8, performance, admin-templates*, demo-seed-kvk-boards, image/video widget file pickers, quicklinks empty state, people cache refresh, tiles discovery, widget-card-head-*), Newman (functional failure), and every shard's skip-discipline step (check_e2e_skips.py and the Playwright HTML report not found).

Task:
1. Budget first. Find what regressed it: bisect the merges on main since the last green budget measurement (the lane logs and COORDINATOR-QUEUE.md name it; the hex-wave work is OFF by default and only on in the Conduction template, check whether the E2E seed turns it on). Likely suspects: widgets the seed now places on the default dashboard (recommendations, calendar, activity limit=200, weather asked 3 times). Fix in code: dedupe repeat requests, defer below-the-fold widgets, smaller activity page; do NOT raise the allowance (that is Ruben's decision; if only a raise can fix it, write NEEDS RUBEN with the numbers).
2. Then the functional E2E reds and Newman, grouped per cause; one PR per cause. A test that is wrong gets fixed, never skipped without a reason that names the cause.
3. Prove with workflow_dispatch of ci.yml on your branch (E2E runs only on dispatch/schedule), MERGE PLEASE with the before/after budget numbers in the PR body.
