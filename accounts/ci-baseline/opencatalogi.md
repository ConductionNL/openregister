# main-green-opencatalogi

## 2026-12-14T17:42:50Z cc-8
Read main push run 49314455120 (fb217d55, after the guzzle merge). Red: eslint, phpmd, Frontend Tests (unit), Frontend Check (format, shared cause 2), Hydra Gates, Newman, PHPUnit (all 8 legs), Playwright (still running). Security (composer), phpcs, phpstan, psalm, stylelint, l10n checks are green.
- opencatalogi#3738 (MERGE PLEASE), feature/fix-main-green-opencatalogi:
  - Frontend Tests: HarvestFeedDetail/WidgetData specs lacked an n() mock (7 failures); jest 2155/2155 locally.
  - eslint: one import-extensions error + stale eslint-suppressions (eslint exits 2 on unpruned suppressions); exit 0 locally.
  - phpmd: all 7 findings (else x2, 2 reasoned SuppressWarnings, WooService 26->25 methods and 10->9 ctor params); phpmd exit 0 locally, PHPUnit on touched services 857 OK.
  - also merges #3739 so the quality pipeline runs on the PR.
- opencatalogi#3739 (MERGE PLEASE): quality job was skipped on every PR (COMMON §6).
- Still open for the next run: Frontend Check (format) (shared cause 2, one prettier PR), Hydra Gates, Newman, PHPUnit legs, Playwright. Read them from #3738's CI once it runs (the composer route works in the sandbox: vendor installs in ~15 min with --prefer-source).

## 2026-12-14T19:58:28Z cb-8
- opencatalogi#3741 (MERGE PLEASE): PHPUnit, 21 of 23 (findAll _rbac drift, catalog version overwritten by the last fragment, object-files widget). Left in PHPUnit: WooCategoryRegistryTest::testAnOperatorCategoryEditIsAudited (CI audit 'new' values all null) and DownloadServiceTest::testTheRenderDirectoryIsCreatedWhenMissing (child process sees TMPDIR '/tmp'); both pass in the sandbox. Still open: format (shared cause 2), Hydra, Newman, Playwright.
- Fleet hint: any app calling OpenRegister's RegisterMapper::findAll() with _rbac or limit/offset now fails with 'Unknown named parameter' (seen in larpinq and opencatalogi).

## 2026-12-14T21:38:38Z cb-7
- opencatalogi#3742 (MERGE PLEASE): Hydra gates 46, 58, 83 (run 49359419455). CI's Hydra delta base is origin/development (161fcb33, stale), so gate-83 judges 104 files; reproduce with `hydra-gates --app-dir . --base origin/development`.
- Still open: PHPUnit's 2 CI-only reds (see 19:58Z), format (shared cause 2, #3740 verified), Newman, Playwright.
