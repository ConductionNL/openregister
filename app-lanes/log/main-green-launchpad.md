# main-green-launchpad

## 2026-12-14T17:42:35Z cb-7
Baseline: dispatch 49269822540 (main fb27a763, 10:54Z), re-read on main 138c64d8. Red: phpmd, phpcs, psalm, phpstan, Frontend Tests (unit), eslint, Security (composer), Hydra Gates, Frontend Check (format), Newman, Playwright shards 2-8, every PHPUnit leg.
- Fixed in launchpad#4367 (feature/fix-main-green-launchpad fc530dbb): phpcs 1 -> 0 errors, phpstan 1 -> 0, psalm 2 (+2 taint in DemoSeedService::translation, new since #4366) -> 0, phpmd 4 -> 0 (AnnouncementCategoryTexts split, $x rename, two reasoned suppressions), eslint 1 -> 0, vitest 1 failing file -> 598/598.
- Shared, not touched: Security (composer, launchpad#4365), format (COMMON 2), Newman (COMMON 3), PHPUnit legs (COMMON 4).
- Left: PHPUnit Unit has 1 failure locally on main too: ShippedTemplateServiceTest::testAShippedTemplateRendersAsInstalled ('Mijn zaken must hide when its register is not here'); Hydra Gates and Playwright shards not read yet. Note: npm ci with npm 10.9 says package-lock.json misses @noble/hashes@2.5.0 (CI's npm install passes); not changed.

## 2026-12-15T03:53:17Z cc-8
- launchpad#4391 lockfile: npm ci on main refused package-lock.json (Missing @noble/hashes@2.5.0, optional peer of jsdom/whatwg-url/@exodus/bytes); lock-only regen, npm ci OK, vitest 5585/5585.
- launchpad#4392 gate-6 second half: AcknowledgementService::isOutstanding removed (no prod caller), its 4 REQ-ACK tests ported to getPending. With #4384, gate-6 -> 0.
- launchpad#4393 -> #4394 -> #4395 (stacked, merge in order) gate-51 55 -> 0 (56 new strings in all 36 required locales).
- Checked on main 8079c1c: eslint 0 errors, check:manifest/check:schema-l10n/stylelint 0 errors, ShippedTemplateServiceTest now passes (17/17).
- Left: gate-7 (NoAdminRequired methods, see cc-4 triage / #4388), ratchets 16/26/122/123, Newman/Playwright not read (main runs 49438665301/49453508699 still queued). Open MERGE PLEASE PRs: #4370 #4373 #4378-#4385 #4387 #4388 #4391-#4395.

## 2026-12-15T11:39:20Z cc-8 (PR watch)
- New main red seen on #4391 run 49455396932 (lock-only PR): phpmd 3 in lib/Service/ShippedTemplateService.php (ExcessiveClassComplexity 63>50; StaticAccess WidgetTexts in withLanguages:468 and readTranslations:502). No fix PR yet; next lane run.

## 2026-12-15T11:50:59Z cb-8
- Format: launchpad#4405 (feature/fix-main-green-format) at 131a4f9, green locally (prettier/eslint/vitest/SFC compile). Dropped a committed vitest cache, merged main (#4404).
- Main has no completed code-quality run since 14 Dec (all cancelled by concurrency, 49524424525 pending). Left: wait for #4405 and the gate PRs (#4378-#4395, #4397, #4401) to merge, then read the next full main run.
- 2026-12-15T16:33:53Z cc-8 (PR watch): main run 49453508699 (dispatch, main 8079c1c): ALL 24 PHPUnit legs red. sqlite legs: app install fails "Primary index name on oc_launchpad_widget_placements is too long" (PlacementTableBuilder sets launchpad_placement_pk; on sqlite a later table change probably reads the PK back as "primary", so NC checks the default name oc_launchpad_widget_placements_pkey (35 > 30), to be confirmed). pgsql/mysql legs: PageControllerIndexTest (4 first-load cases) and AcknowledgementMapperTest failures, among others. Not caused by any open PR.
- 2026-12-15T16:39:51Z cc-8 (PR watch): Newman on main (49453508699 job 152479141855) and identically on #4391: embed-sdk collection 12 functional failures, GET /apps/launchpad/embed-sdk/embed-sdk.{esm.js,umd.js,esm.js.map} = 404 (bundle missing from the Newman job build: check that the Newman job builds/ships the embed SDK, or that the route serves it); plus [budget] reds incl. core setup calls (COMMON cause 3) and app routes allowed-sites PUT, /start, widgets/items, metrics, dashboards, announcements/manage.
- 2026-12-15T17:08:10Z cc-8 (PR watch): Playwright shard 4 on main (49453508699 job 152483542065) and identically on #4392: 356/356 pass, 1 skipped -> skip-discipline gate red (e2e-skip-blocking on). Find the skipped spec in the shard 4 HTML report and un-skip or delete it with its reason.
- 2026-12-15T17:10:50Z cc-8 (PR watch): Playwright shard 3 on main (job 152483541703) and identically on PRs: 360/360 pass, 2 skipped, 1 skip-discipline violation. Same treatment as shard 4: find the skipped specs in the HTML report.
- 2026-12-15T17:25:33Z cc-8 (PR watch): Playwright shard 8 on main (run 49453508699) exceeds the 1980 s global timeout (274 pass, 67 did not run) and has 2 failures: nextcloud-vue performance.js "Workspace is usable" (ADR-124 budget) and performance.spec.ts:59 workspace-first-paint. Shard 5 on main: header-search-is-core.spec.ts:148 and launchpad-spend-analytics-widget.spec.ts:389 fail. Shard 1 on main: add-widget-first-free-spot.spec.ts:82 fails. Shard 6 on main: 4 nc-unified-search-integration failures.
- 2026-12-15T17:29:07Z cc-8 (PR watch): Playwright shard 7 on main (run 49453508699) also exceeds the 1980 s global timeout (279 pass, 83 did not run); with shard 8 that is two shards that do not fit their budget on main: rebalance the shard split or raise the timeout.

## 2026-12-16T10:43Z (pool cc-8)
- launchpad: #4391-#4394 and #4385 merged. #4395: main merged in at 04:14Z (73 l10n conflicts, kept the superset side); its Code Quality run was cancelled at 10:04Z while still queued and re-run (attempt 2). New main red from 08:12Z: Security (composer) on symfony/cache CVE-2026-149635/149637 -> fix PR #4439 (symfony/cache 7.4.27).
- 2026-12-16T11:22Z (pool cc-8) main PHPUnit (stable34 legs, coverage on): 41 strict-coverage "not listed as code to be covered or used" errors from missing #[UsesClass] for Support\AnnouncementCategoryTexts (24), Service\FirstPaintPhoneNotice (14), Service\CalendarScope (2), Controller\CarriedApiRead, Entity\TenantTheme; plus StoreServiceLegacyDescriptorTest::testAnOlderEngineGetsTheFlatDescriptor. Seen on #4395 run 49732919988 job 153353831227. Not fixed by me this run.
