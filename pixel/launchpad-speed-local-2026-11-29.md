# launchpad speed, local lane help-launchpad-local-speed (29 Nov 2026, 15:10-19:30Z)

Rule (Ruben 27/28 Nov): total <= floor + 150 ms (floor = bare Nextcloud Dashboard in the same run; admin settings against core Sharing settings), first useful content <= 300 ms, API <= 100 ms.

## Stack and method
Local sandbox, not :8076: compose `speed-lp` on :8079, `nextcloud:34-apache` (NC 34.0.6, opcache), PostgreSQL 16, Redis (locking, distributed cache, sessions), APCu, cron mode; launchpad development from the lane's own clone with `occ launchpad:demo:load` (zuiddrecht-boards); no OpenRegister, no thematiq; setup wizard dismissed and first-visit overlays seeded. Tool: nextcloud-vue `testing/performance.js` `measureLoad` (gate 124's timing), 2 warm-ups + 5 measured loads per page, plus a Chromium trace per load (main-thread thread time, style recalcs, forced recalcs). Server time: excimer on the PHP side (`PageController::index`), curl TTFB with an app password.

The box was shared with 6+ build agents; load average 2-63. Wall totals at load > 10 are 2-5x inflated, so only interleaved deltas are claimed. Two clean windows: 17:18Z (load ~2, grid A/B) and the load-gated final run (each page set started below load 26, 3 rounds x d/e interleaved; d = development 6f1c808 on nc-vue 2.261.2, e = the same plus nextcloud-vue#2505).

## Per page, final run (medians of 3 rounds; total and CPU over the floor of the same round)
| Page | floor | total - floor d -> e | main-thread CPU - floor d -> e | rule |
| --- | --- | --- | --- | --- |
| Workspace (admin) | Dashboard | +610 -> +544 | +653 -> +491 | RED |
| Workspace (pieter, Vandaag 32 widgets) | Dashboard | +668 -> +1022 (noise) | +588 -> +612 | RED |
| Marketplace /store | Dashboard | -276 -> -157 | -58 -> -69 | green |
| Reports | Dashboard | -404 -> -67 | -54 -> -70 | green |
| Flows | Dashboard | -242 -> +885 (one 2.5 s outlier) | +48 -> +7 | green on CPU |
| Admin settings | Sharing | +107 -> +32 | -2 -> -47 | green |
| Start (public) | Dashboard | 428-566 ms total vs floor 1157-1692 | | green |
| Kiosk | Dashboard | 580-841 ms total | | green |
| Public share | Dashboard | 665-816 ms total | | green |

Quiet window (17:18Z, load ~2, nc-vue 2.259.2): floor 637-747 ms; Workspace admin 1152-1246 ms (+515..+550), pieter 995-1138 (+313..+391); main-thread CPU Workspace 777-1049 vs floor 489-572. First useful content: Workspace pieter 1140-1192 -> 428-444 ms with #2505, admin 396-452; the core Dashboard floor itself shows its first content at 428-488 ms on this box, so rule 2 (300 ms) is not reachable for any page here.

## Built
- nextcloud-vue#2505 (OPEN, my --admin merge into main was refused by the permission check; queued for the coordinator): CnDashboardGrid's scroll-stop pass measures every cell before it writes a tab stop and runs in the ResizeObserver's first report instead of synchronously after mount. Workspace forced recalcs 28-30 -> 26; pieter first useful content 1140-1192 -> 428-444 ms (quiet window); totals within noise. launchpad needs a raise to the release that carries it.
- launchpad#2727 (MERGED): app pages (store, reports, flows, features-roadmap, settings) read no workspace API reads; the manifest built without OpenRegister is kept like the OpenRegister one. /store `PageController::index` 140-146 -> 113-122 ms, TTFB 365-388 -> 340-369 ms; one request less per load without OpenRegister.
- launchpad#2683 (MERGED, finished from the cloud perf-K2 draft): widget titles cached per language and installed app versions; catalogue 13.5-16 -> 6-14 ms on core widgets (fleet profile ~20 ms). Test rewritten to the repo's phpcs style.

## Where the Workspace's ~+500 ms goes (left over budget)
- It is main-thread CPU, not network: Workspace CPU minus floor CPU ~= total minus floor. Style recalc is ~300 of it (admin 323-466 vs floor 33-70 ms): 14,455 CSS rules on the page vs 5,147 on the Dashboard, ~1,100 elements vs 570, 40-50 recalcs per load of which ~26 forced (gridstack `_updateContainerHeight` before `minRow` is set, CnDashboardGrid `syncMinRow`, NcSelect setup in the announcements widget toolbar, Vue transition style reads, `isDarkTheme`, CnAppRoot `thematiqDrawsTopBarBrand` in data()). The first full recalc costs ~200 ms whoever triggers it, so removing single readers moves the cost; the lever is fewer rules or a smaller boot DOM (the first-paint shell and the hidden mounted page are both in the DOM during the hand-over).
- Script: Vue render of the grid and widgets, gridstack, dompurify; no single hot function after the grid fixes.
- Server: Workspace HTML 300-400 ms vs Dashboard 165-260 ms under load; `PageController::index` ~150-180 ms profiled, 91 SQL queries per render (DashboardService::getVisibleToUser runs 3 times, ~12 ms each; placements read twice: `layout` (33 KB) duplicates `dashboardFirstLoad.active.placements` (46 KB); AcknowledgementService::getPending ~23 ms; announcement reactions read each announcement's likes one by one). Each is 10-25 ms and sits in feature code other lanes are changing (DashboardService, announcements), so not built here.
- The manifest cache TTL is 60 s (archived change manifest-cached-per-user): a reader who comes back after a minute always sends GET /api/manifest (and with OpenRegister, an OR read). The perf spec loads fast enough to hide it.
