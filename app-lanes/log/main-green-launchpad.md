# main-green-launchpad

## 2026-12-14T17:42:35Z cb-7
Baseline: dispatch 49269822540 (main fb27a763, 10:54Z), re-read on main 138c64d8. Red: phpmd, phpcs, psalm, phpstan, Frontend Tests (unit), eslint, Security (composer), Hydra Gates, Frontend Check (format), Newman, Playwright shards 2-8, every PHPUnit leg.
- Fixed in launchpad#4367 (feature/fix-main-green-launchpad fc530dbb): phpcs 1 -> 0 errors, phpstan 1 -> 0, psalm 2 (+2 taint in DemoSeedService::translation, new since #4366) -> 0, phpmd 4 -> 0 (AnnouncementCategoryTexts split, $x rename, two reasoned suppressions), eslint 1 -> 0, vitest 1 failing file -> 598/598.
- Shared, not touched: Security (composer, launchpad#4365), format (COMMON 2), Newman (COMMON 3), PHPUnit legs (COMMON 4).
- Left: PHPUnit Unit has 1 failure locally on main too: ShippedTemplateServiceTest::testAShippedTemplateRendersAsInstalled ('Mijn zaken must hide when its register is not here'); Hydra Gates and Playwright shards not read yet. Note: npm ci with npm 10.9 says package-lock.json misses @noble/hashes@2.5.0 (CI's npm install passes); not changed.
