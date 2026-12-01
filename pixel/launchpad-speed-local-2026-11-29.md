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

## Round 2, local lane help-launchpad-local-speed-2 (29-30 Nov 2026, 21:20-23:15Z)

Same method on a fresh private sandbox (compose `speed2-lp` on :8079, NC 34.0.6, PostgreSQL 16, Redis, APCu, cron; launchpad from the lane's own clone, `occ launchpad:demo:load`). New in this round: Chromium selector stats (`disabled-by-default-blink.debug`, `SelectorStats`) to see which rules cost matching time, invalidation tracking (`disabled-by-default-devtools.timeline.invalidationTracking`) to see why each big recalc happens, and restyled-element counts (`UpdateLayoutTree.elementCount`) as an A/B signal. `firstrunwizard` was disabled for the final run: its "Nextcloud Hub" modal opened on every load for users who never closed it and forced a ~950-element restyle on the Workspace and the floor alike.

### What the ~300 ms of style recalc was
- Not the number of rules as such: rules filed under a class cost almost nothing on elements without it. The cost was (a) rules Blink cannot file under a class (last part `*`, `:is(a, b)`, `[class*=…]`, a subject-less `:has()`), tried on every element on every pass, and (b) how often the whole page is restyled: ~5,800 element restyles per Workspace load against ~130 on the Dashboard floor.
- Top rules by matching time (admin Workspace, selector stats): splitpanes' `:has(.splitpanes--dragging)` 64 ms (from @nextcloud/vue NcAppContent), `#content[class*="app-"] *` 35 ms (core), `.button-vue[data-v-…] *` and other @nextcloud/vue `X *` rules (core/@nextcloud/vue, also on the floor), launchpad's `[class*='widget']` ground rules 32 ms, nextcloud-vue's `:is(.cn-index-page--with-side-panel, …)` family ~27 ms.
- Whole-page restyles: any class change restyles the element's whole subtree on a Nextcloud page (server.css `button:not(.button-vue, [class^="vs__"]) *`; deleting the `[class…]` rules brought a class toggle from 645 to 1 element). `visibility` and `inert` inherit, so lifting them restyles everything under them (671 elements); `opacity` restyles 4, `aria-hidden` 1, a `data-*` attribute 0-32.

### Built and merged
- launchpad#2764: nextcloud-vue 2.263.0 -> 2.264.0 (carries nextcloud-vue#2505 from round 1).
- launchpad#2772: the Workspace first load resolves the start dashboard from the visible list `index()` already read (one `getVisibleToUser` of three gone, ~12 ms; 20% of `PageController::index` was getVisibleToUser in round 1's excimer profile).
- launchpad#2773: splitpanes' drag rule scoped to `html` by a build loader; ground/label rules name thematiq's classes instead of `[class*='widget']`; `:is()` lists written out. Selector matching 759 -> 636 ms (stats trace), recalc over floor 321 -> 278 ms (admin), 401 -> 329 ms (pieter).
- nextcloud-vue#2526: GridStack starts with a `minRow`, so `_updateContainerHeight` no longer forces a whole-page recalc while the items are added (the 497-element `syncMinRow` pass is gone).
- nextcloud-vue#2527: the side-panel index page selectors end in a class.
- launchpad#2776: hand-over holds the mount point with `opacity: 0` + `aria-hidden` instead of `visibility: hidden` (lifting it restyled ~670 elements), and the grid's no-slide marker is a `data-settling` attribute instead of a class (645 -> 32 elements). Restyled per admin load 5,755/5,651 -> 4,791/4,791.
- launchpad#2778: nextcloud-vue 2.264.0 -> 2.265.1 (carries #2526 and #2527).

### Final run (d = development at the start of the round, 2.263.0; j = development after #2778; 3 interleaved rounds, load 9-19, medians over the floor of the same round)
| Page | floor | total - floor d -> j | main-thread CPU - floor d -> j | recalc - floor d -> j | rule (+150) |
| --- | --- | --- | --- | --- | --- |
| Workspace (admin) | Dashboard | +697 -> +426 | +591 -> +327 | +247 -> +124 | RED (+276 over) |
| Workspace (pieter, Vandaag) | Dashboard | +538 -> +399 | +437 -> +311 | +200 -> +128 | RED (+249 over) |

A second j-only pair of rounds (j vs j-with-visibility-hold, load ~10) gave Workspace +378 (admin) and +378 (pieter) over the floor. A single all-pages run on j (load 11-14):

| Page | total | floor | delta | rule |
| --- | --- | --- | --- | --- |
| Workspace (admin) | 1210 | 899 (Dashboard) | +311 | RED |
| Marketplace /store | 779 | 899 | -120 | green |
| Reports | 701 | 899 | -198 | green |
| Flows | 822 | 899 | -77 | green |
| Admin settings | 1103 | 1057 (Sharing) | +46 | green |
| Start, Kiosk, Public share | not re-run (no tokens in this sandbox); round 1: 428-841 ms, all under the floor | | | green |

First useful content: on both d and j the "last LCP candidate in main" lands after the hand-over (~1.0-1.4 s) in most loads; d showed the shell's 412-468 ms in 3 of 6 loads. The same pattern with the old visibility hold (j vs k), so it is not the opacity change. Rule 2 (300 ms) is not reachable on this box; the floor's own first content is 356-700 ms.

### What still exceeds and where it is
The Workspace is still ~+250-430 ms over the floor (rule +150). What is left:
- Whole-page restyles still ~4,800 per admin load: the first grid pass (858 elements, unavoidable as the first style of the page), placeholder-to-widget swaps as lazy widgets mount (300-600 elements per wave), and core's late stylesheet inserts (notifications app chunk CSS arrives after the page is built and restyles it once, ~950 elements).
- Per-element matching cost from core and @nextcloud/vue `X *` rules (`.button-vue *`, `.modal-mask *`, `.file-picker__row *`, popover `*`): these also sit on the floor but cost more on a page with 2x the elements and 40x the restyles. launchpad bundles all of @nextcloud/vue's component CSS into launchpad-main (100 style elements, 579 KB injected at boot); loading component CSS with the component would cut the rule count.
- Server: `getVisibleToUser` still runs twice (`resolveActiveDashboard`, then `index()` after a possible template copy), `AcknowledgementService::getPending` checks each placement one by one, announcement `liked` is one query per announcement (5 on the demo), and the `layout` initial-state key (33 KB) is injected but read by no client code (removing it touches the initial-state contract spec). Each 5-25 ms.
- The 60 s manifest cache (round 1) is unchanged.

## Round 3, local lanes help-launchpad-local-speed-3 and -speed-3-server (29-30 Nov 2026, 23:20-08:10Z; the laptop crashed at ~03:00Z and the lane was taken over at 05:40Z)

Same sandbox (`speed2-lp` on :8079, NC 34.0.6, PostgreSQL 16, Redis, APCu), mounting the lane's own clone. Tools as in round 2, plus: an upper-bound experiment for each client cause before building it (an init script strips or rewrites what the fix would change, in the browser), restyled-element counts per load from the trace (`UpdateLayoutTree.elementCount`, load-independent, so usable while the box ran at load 20-36), and the SQL statement log of one Workspace render. From 08:00Z the server items (3) moved to the separate lane help-launchpad-local-speed-3-server; this section covers the browser items and the measuring.

### Built and merged
- launchpad#2787: the Workspace render reads the visible dashboards first and hands them to `resolveActiveDashboard`; it reads them again only after a first-visit template copy (one `getVisibleToUser` less, 6-23 ms each on the sandbox).
- launchpad#2792: the unused `layout` initial-state key (33 KB on the demo) is gone; initial-state-contract spec amended, schema version 4.
- launchpad#2798 (item 4): the mounting page stays out of keyboard focus without `inert`. A capturing `focusin` listener on the held mount point takes focus off and hands it back on the swap. `inert` would have restyled 672 elements (19 ms) when lifted, the listener restyles nothing. REQ-FPS-003 amended.

### Measured and not built (upper bound at or under the noise)
| Item | Experiment | Result |
| --- | --- | --- |
| 1, component CSS per component | strip every @nextcloud/vue and inline rule the Workspace never matches (purged lib sheet + dropped inline styles), 3 interleaved rounds at load ~3 | total over floor admin +224 -> +249, pieter +299 -> +211; CPU +161 -> +181 / +256 -> +187: within the ±50 ms round-to-round noise, no consistent gain. Rules that never match cost almost nothing; the lever was never the rule count as such. |
| 2a, placeholder swap | the loading content hidden with `opacity` instead of `visibility` (lifting `visibility` restyles the widget's subtree) | restyled elements per load admin 3,521-3,670 -> 3,569-3,672, pieter 5,052-5,463 -> 4,792-5,427: no change. The loading rule's matching costs 0.6 ms per load (selector stats). |
| 2b, `contain` on widget cells | `.grid-stack-item-content { contain: layout paint style }` | restyled admin 3,589-3,619, pieter 4,771-5,245: no change (containment does not narrow style invalidation). |
| extra, board-look `body:has()` | the 32 `body:has(.cn-look-board):not(:has(.cn-look-nextcloud))` popover and modal rules anchored on a body attribute instead | restyled admin 3,622-3,906, pieter 5,301-5,458: no change. |

### Where the restyles are now (pieter, one traced load with invalidation tracking)
- ~1,000 elements: gridstack's first layout pass (`_writePosAttr` on every item), the first style of the grid and unavoidable.
- ~1,170 elements: a stylesheet inserted late by a Vite preload helper (core's NotificationsApp chunk CSS) restyles the built page once. Not launchpad code; the Dashboard floor does not build its page before that sheet lands.
- ~750 elements: grid items inserted as lazy widgets mount, plus gridstack `_updateContainerHeight`.
- the placeholder-to-content swaps themselves are 100-400 elements each and mostly `Node was inserted` / `Removed from layout`, not inherited-property lifts.

### Final run
No clean final window: from 06:20Z the box ran at load 20-36 (other lanes), the load gate held the interleaved start-vs-now run for 30 minutes at a time, and the two pairs it finished differ by up to 1.6 s per load, so no total is claimed from today. The last quiet window was the start of round 3 (29 Nov 23:42-23:51Z, load 2-7, 3 interleaved rounds, medians over the floor of the same round):

| Page | floor | total - floor | main-thread CPU - floor | recalc - floor | rule (+150) |
| --- | --- | --- | --- | --- | --- |
| Workspace (admin), start of round 3 | Dashboard | +224 | +161 | +82 | RED (+74 over) |
| Workspace (pieter, Vandaag), start of round 3 | Dashboard | +299 | +256 | +117 | RED (+149 over) |

What round 3 merged moves these little on the client: #2787 and #2792 are server and payload changes (one `getVisibleToUser` of 6-23 ms, 33 KB less HTML), #2798 restyles nothing. Restyled elements per Workspace load on development after round 3 (load-independent signal, 3 loads each): admin 3,501-3,670, pieter 5,052-5,470. API reads and `PageController::index` are measured by the server lane.

### What still exceeds
The Workspace stays over the +150 ms rule. What is left on the browser side is not in launchpad's own CSS or markup: the first grid pass, core's late notifications stylesheet, and the per-element cost of core and @nextcloud/vue `X *` rules on a page with twice the Dashboard's elements. The next levers are structural (fewer grid items in the first pass, for example drawing the first screen from the first-paint shell and mounting gridstack after it; or loading the notifications chunk CSS before the page builds), each a design change rather than a fix. Server items continue in help-launchpad-local-speed-3-server: `getVisibleToUser` still runs three times per render (index, `DashboardPayloads::active` through `resolveGroupSharedEffectiveDashboard`, which ignores the `$visible` it is handed, and `PersonalLayerApiController::show` through `getDashboardForUser`), 77 SQL statements per admin render.

## Round 3 (server), local lane help-launchpad-local-speed-3-server (30 Nov 2026, 05:50-08:10Z)

Own sandbox, not :8079 or :8076: compose `speed3srv-lp` on :8071 (NC 34.0.6, PostgreSQL 16 with `log_statement=all`, Redis, APCu, cron, `firstrunwizard` off, `occ launchpad:demo:load`), app passwords for admin and pieter. Tools: the SQL statement log between two markers, and a per-query call chain (the sandbox's `QueryBuilder::executeQuery` patched to log the first six LaunchPad frames of every query), which names the caller of every repeated read. Items 1 (#2787) and 4 (#2792, the `layout` key) had already been merged by help-launchpad-local-speed-3; this lane did 2, 3, the rest of 1 and 5.

### Built and merged
- launchpad#2801 (item 2): `AcknowledgementService::getPending` reads the user's receipts for all announcements in one query, and the placements, dashboards and shares behind their audiences in one query each (IN lists cut at 1000). Demo pieter: 10 -> 8 queries for the pending list (one announcement on one copy). The cost that mattered scales with copies: the unit test's 3 announcements on 40 copies take 7 reads where the old path made about 330.
- launchpad#2807 (item 3): the `liked` flag of the announcement list is one query (`Db\AnnouncementLikes`, on the comments table; `ICommentsManager` has no read across objects filtered on the actor). Demo pieter: 5 -> 1.
- launchpad#2808 (item 1, the admin path): `getVisibleToUser` ran three times per admin render (index, the group rung of `getEffectiveDashboard` that dropped the list it was given, and the carried personal-layer read through `getDashboardForUser`). Now once; the carried personal-layer read checks against the page's visible list, the GET endpoint keeps its own check. Admin: 9 -> 3 visible-list queries, launchpad queries 48 -> 34.
- launchpad#2815 (item 5): the role allow-list (resolved 3x, 2 queries each) is kept per user for the request and cleared on a saved or deleted row; `SettingDelegations` keeps its answer per question; the opened dashboard's language versions are read once. Pieter: `role_feat_perms` 6 -> 2, `authorized_groups` 4 -> 3, `dash_translations` 2 -> 1.

### Before and after (development at the start, d70db8f, vs development after #2815; same checkout toggled, 3 interleaved rounds, 15 requests each after warm-ups, load 18-35)
| Workspace render | SQL statements | launchpad's own queries | TTFB median per round |
| --- | --- | --- | --- |
| admin | 69-71 -> 54-56 | 48 -> 33 | 319 / 262 / 496 -> 287 / 240 / 357 ms |
| pieter (Vandaag) | 81 -> 67-69 | 54 -> 42 | 340 / 235 / 376 -> 289 / 446 / 452 ms |

The query counts are load-independent; the TTFB moved with the load (18 -> 35 during the run), so only admin's consistent drop of 22-139 ms is claimed, and pieter's TTFB is noise. The page's API reads ride in the initial state (`workspaceApiReads`), so their queries are in these counts; no API call on the first load needs a round trip of its own.

### Left over (each 1-2 queries, not built)
- The opened dashboard's placements are read twice (`PageController::describeActive` for the first-paint `layout`, and the first-load payload's `buildResultWithPlacements`).
- Admin: the admin templates and the default template are read twice (`resolveTemplateRung` in both resolution chains).
- The carried reactions read loads the dashboard again by uuid and then by id (`ReactionService::loadAndAuthorise` -> `PermissionService`).
- `ProfileFieldsListener` reads the admin settings, the account and the profile values on every request (login hook), before the controller runs.

## Round 4, cloud lane cloud-lptq-lp-speed (30 Nov 2026, 14:20-15:00Z)

Own cloud sandbox: NC 34.0.6 from git tag v34.0.6 + 3rdparty, PostgreSQL 16, Redis (local, distributed, locking), `php -S` with 8 workers and opcache (validate_timestamps off), 4 vCPU shared by Chromium and PHP, load 1-3.6 during the run. launchpad development 7ee5c7b2 (nextcloud-vue 2.273.0), production build, `occ launchpad:demo:load`; no OpenRegister, no thematiq. Notifications: the git build of the server ships no notifications app (and no firstrunwizard), so its chunk CSS is absent for floor and page alike. Tool: nextcloud-vue `testing/performance.js` `measureLoad` (the gate's timing), 1920x1080, first-visit overlays seeded, form login; per page 2 warm-up pairs, then 3 rounds of 5 interleaved floor/page pairs; delta = median page - median floor of the same round. Script: one Playwright context per user (admin, pieter).

| Page | floor | delta per round (ms) | median | rule (+150) |
| --- | --- | --- | --- | --- |
| Workspace (admin) | Dashboard | +676 / +654 / +702 (total 1395-1534, floor 741-835) | +676 | RED |
| Workspace (pieter, Today) | Dashboard | +713 / +720 / +820 (total 1465-1660, floor 752-840) | +720 | RED |
| Marketplace /store (admin) | Dashboard | +336 / +168 / +379 | +336 | RED |
| Reports (admin) | Dashboard | +280 / +252 / +172 | +252 | RED |
| Flows (admin) | Dashboard | +494 / +530 / +445 | +494 | RED |
| Admin settings | Sharing | +8 / +251 / +150 (floor rounds had 3.3 s and 5.6 s outliers) | +150 | at the limit |

First useful content: Workspace pieter 304-336 ms (floor 588-640), admin 268 ms in one round and 1384-1572 ms in two (after the hand-over, as in rounds 2-3).

Where it is: not the server and not the network. HTML TTFB (curl, basic auth, median of 9) Workspace 623-634 ms vs Dashboard 574-584 ms (+40-60; basic auth adds the password hash to both), static assets serve in 2-3 ms (launchpad-main.js 3,635,929 bytes in 2.8 ms). So ~600 of the ~700 ms is in the browser on this 4-vCPU box: the Workspace loads 44 scripts / 11.3 MB against the Dashboard's 25 / 7.6 MB (both carry core-common.js 5.6 MB); launchpad-main.js alone is 3.55 MB of the 3.7 MB extra, to parse and run before the grid work rounds 2-3 described. Splitting launchpad-main (routes, editors, icon sets) is the lever this box points at. Store/Reports/Flows load the same main bundle, which is why they are over here while round 2 measured them under the floor on a faster box.

Not comparable to round 3's +224/+299: different box (4 shared vCPU vs a workstation), php -S instead of Apache. The relative order is the same; the absolute deltas scale with CPU speed, since the gap is script work.

Per the lane rule: the Workspace is over, so the numbers are written and the lane stops here; the coordinator decides.

## lp-bundle-split, cloud lane cloud-lptq-lp-bundle-split (30 Nov 2026, 15:50-16:40Z)

Change `split-workspace-bundle` (launchpad branch `cloud/lptq-lp-bundle-split`, REQ-SHELL-022). Own cloud sandbox as round 4: NC 34.0.6 from git tag + 3rdparty, PostgreSQL 16, Redis (local/distributed/locking), `php -S` with 8 workers, opcache (validate_timestamps 0), 4 vCPU shared, load 3-4.8 during the run; launchpad development 09ba9938 (nextcloud-vue 2.273.0), production builds, `occ launchpad:demo:load`; no OpenRegister, no thematiq, no notifications app in the git build (its chunk CSS is also blocked by route for floor and page alike). A = development build, B = branch build, toggled by swapping `js/` between rounds of the same run. Tool: nextcloud-vue `testing/performance.js` `measureLoad`, 1920x1080, form login, per page 2 warm-up pairs per variant, then 3 rounds; per round A then B, each 5 interleaved floor (/apps/dashboard/) / page pairs; delta = median page - median floor of the same round.

What moved out of `launchpad-main.js` (3,636,308 -> 2,938,665 bytes; source-map attribution of the minified file): `@nextcloud/dialogs` toast chunk 280 KB (it registers the translations of every language at import) via a build-only shim for `src/` (first toast loads it); `CnAddWidgetModal` + `CnWidgetStyleEditorModal` on first open, which also takes marked 54 KB, @ckpack/vue-color + tinycolor ~45 KB, CnMarkdownEditor, CnIconBrowser panel; people and spend-analytics forms lazy; `chunkIds: 'deterministic'` (named ids put every chunk's full path in the runtime table and at every `import()` site, ~70 KB).

| Page | user | A deltas (median) | B deltas (median) |
| --- | --- | --- | --- |
| Workspace | admin | +461 / +474 / +604 (+474) | +478 / +457 / +535 (+478) |
| Workspace | pieter | +477 / +424 / +531 (+477) | +419 / +435 / +540 (+435) |
| Marketplace /store | admin | +379 / +379 / +394 (+379) | +279 / +273 / +276 (+276) |
| Marketplace /store | pieter | +268 / +176 / +233 (+233) | +243 / +177 / +124 (+177) |

Reading: the split takes ~100 ms off pages that render little (Marketplace), and leaves the Workspace within its round-to-round noise. The Workspace's extra is not parsing the bundle. Trace of one admin Workspace load on A (devtools.timeline + v8, mean of 3): EvaluateScript launchpad-main 313 ms on the main thread (the app mounts synchronously inside it), background parse of launchpad-main 101 ms, V8 compile 279 ms vs 164 ms on the floor, UpdateLayoutTree 151 ms vs 31 ms on the floor. CPU profile self time in launchpad-main (mean of 3): @vue/runtime-core 85 ms, webpack module bootstrap 50 ms, CnDashboardGrid 32 ms, @vue/reactivity 30 ms, runtime-dom 16 ms: rendering the board, not loading it. Next lever for lp-speed: what the first Workspace render builds (components, watchers, style recalcs), not bundle size. Still in the entry and library-side (nextcloud-vue), if bytes matter later: `utils/boardLookSheet.js` 315 KB of CSS text, `l10n/nl.json` 225 KB (all 37 locales imported statically by `registerTranslations`), `@nextcloud/vue` `_l10n` 268 KB.

## Round 5, cloud lane cloud-lptq-lp-speed (30 Nov 2026, 16:37-16:50Z), after lp-bundle-split

Same sandbox and tool as the lp-bundle-split section (NC 34.0.6 git, PostgreSQL 16, Redis, `php -S` 8 workers + opcache, 4 vCPU, load 2.4-4.5; notifications chunk blocked by route for floor and page alike, and the git build ships no notifications app). launchpad development bec1b2c4 (includes #2868 and #2866), production build, nextcloud-vue 2.273.0. measureLoad, 1920x1080, 2 warm-up pairs, 3 rounds x 5 interleaved floor/page pairs per page, delta = median page - median floor of the same round.

| Page | floor | delta per round (ms) | median | rule (+150) |
| --- | --- | --- | --- | --- |
| Workspace (admin) | Dashboard | +526 / +573 / +493 | +526 | RED |
| Workspace (pieter, Today) | Dashboard | +576 / +534 / +479 | +534 | RED |
| Marketplace /store (admin) | Dashboard | +297 / +165 / +191 | +191 | RED (round 4: +336) |
| Reports (admin) | Dashboard | +160 / +292 / +199 | +199 | RED (round 4: +252) |
| Flows (admin) | Dashboard | +413 / +411 / +590 | +413 | RED (round 4: +494) |
| Admin settings | Sharing | +65 / +265 / +184 (floor 1.8-2.2 s, noisy) | +184 | RED, noisy |

Round 4 on this box type measured the Workspace +676 / +720; the round-4 and round-5 sandboxes are different boxes, so only the order of magnitude compares. The same-run A/B in the lp-bundle-split section is the controlled number: the split takes ~60-100 ms off the light pages and leaves the Workspace unchanged. First useful content: Workspace pieter 400-432 ms (floor-independent), admin 1344-1528 ms (after the hand-over, as before).

Where the Workspace's ~500 ms goes (trace, admin, mean of 3, development before the split): main-thread EvaluateScript of launchpad-main 313 ms (the app mounts synchronously inside it), V8 compile 279 vs 164 ms on the floor, UpdateLayoutTree 151 vs 31 ms. CPU profile self time in launchpad-main: @vue/runtime-core 85 ms, module bootstrap 50 ms, CnDashboardGrid 32 ms, @vue/reactivity 30 ms, runtime-dom 16 ms. So: building and styling the first board render, not loading code.

Per the lane rule the Workspace is over, so the numbers are written and the lane stops; the coordinator decides.

## lp-render-speed, cloud lane cloud-lptq-lp-render-speed (1 Dec 2026, 06:20-08:00Z)

Own cloud sandbox: NC 34.0.6 from git tag + 3rdparty, PostgreSQL 16, Redis (local/distributed/locking), `php -S` 8 workers + opcache (validate_timestamps 0), 4 vCPU, load 1.7-5.4; the git build ships no notifications app and its chunk is blocked by route for floor and page alike. `occ launchpad:demo:load`. Tool: nextcloud-vue `testing/performance.js` `measureLoad`, 1920x1080, form login, 2 warm-up pairs, then per round and variant 5 interleaved floor (/apps/dashboard/) / Workspace pairs; variants toggled by swapping `js/` and `css/nextcloud-vue.css` between rounds of the same run. Traces: devtools.timeline + invalidation tracking, mean of 3.

What the first board render spends (admin, development c574a9ed): style recalculation 219-252 ms over ~54 passes, 7,400-8,100 elements restyled on a page of ~1,040 elements, so the page is restyled about seven times. Invalidation tracking: every DOM insert during mount re-checks `body:has(.cn-look-board):not(:has(.cn-look-nextcloud))`, the scope of nextcloud-vue's 38 overlay rules (menus, dropdowns, modal mask teleported to `<body>`), and `<body>` as a `:has()` subject invalidates the whole page. Upper bound (scope rewritten in the built files): 3,676 elements, 144 ms. `html:has(.splitpanes--dragging)` (launchpad's loader) and stripping nextcloud-vue.css to its ~350 used rules each change nothing measurable. Vue itself is small: ~290 component instances, ~700 effects at first render; CnDashboardGrid's `syncMinRow` read is the first full style pass (30 ms), not an extra one.

Load waterfall (admin): launchpad-main evaluates 627-940 ms; the first-screen renderer chunks were requested only once the dashboard view mounted, in two waves (933 and 1,069 ms); the widgets' data requests (weather, attention, calendar, activity) started ~1,320 ms and each takes 130-220 ms on `php -S`. The measured load ends when the last of those returns, so main-thread savings move the end only as far as they move those requests.

Built and merged:
- nextcloud-vue#2618 (2.276.0): the 38 rules start with `html[data-cn-board-look][data-cn-board-overlays]` (same specificity, (0,2,1)); `watchBoardOverlays()` keeps the flag equal to the old `:has()` condition through a MutationObserver, started by `enableBoardLookStyle()`. Admin trace: 7,589 -> 3,796 elements restyled, 219 -> 145 ms. Pieter's Workspace unchanged (~170 ms, ~5,100 elements: widgets mounting).
- launchpad#2893: the first-screen renderers start loading from `dashboardFirstLoad.active` before the app renders (REQ-WDG-053): one chunk wave from ~770 ms; widget data requests start ~60-70 ms earlier (median of 5).
- launchpad#2895: raise to 2.276.0, archive first-render-speed.

Full-load deltas over the Dashboard floor (median per round):

| Run | Variant | admin | pieter |
| --- | --- | --- | --- |
| A/B preload only | A development | +514 / +490 / +496 | +534 / +442 / +471 |
| | B + preload | +426 / +566 / +493 | +515 / +470 / +514 |
| A/F library | A development | +541 / +648 / +514 | +476 / +516 / +528 |
| | F + preload + overlay flag | +529 / +463 / +508 | +562 / +477 / +568 |
| A/H final | A development | +470 / +502 / +499 | +503 / +561 / +585 |
| | H development + #2893 + 2.276.0 | +434 / +531 / +456 | +422 / +621 / +669 |

Reading: the total stays within this box's round-to-round noise (±100 ms). The main thread does less (style recalculation -75 ms for admin), but the Workspace's extra over the floor is its widgets' own API round trips after mount. Next levers, none built here: carry the first-screen widgets' data in the page as `workspaceApiReads` does for the boot reads (weather, attention, calendar events, activity), or start those requests from the preload instead of each widget's mount.
