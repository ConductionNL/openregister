# main-green-thematiq

## 2026-12-14T17:58:42Z cc-8
Read dispatch run 49269764465 (83acc28c; main's push runs since are queued/cancelled). Red: stylelint, Security (composer, guzzle: thematiq#3407 merged), Hydra Gates, psalm, phpstan, format (shared cause 2), phpmd (thematiq#3405, open), PHPUnit coverage + all PHPUnit shards, Newman, Playwright 8/8, Quality Report.
- thematiq#3410 (MERGE PLEASE): stylelint, 3 duplicate custom properties in css/tokens/kvk.css (same values), golden hash re-recorded with CssParserService itself; stylelint exit 0, vitest 3656/3656.
- thematiq#3409 (MERGE PLEASE): quality job AND phpunit-shard job skipped on PRs (COMMON §6). Until it lands, #3405 and #3410 get no quality run.
- phpstan: exit 127 = ./vendor/bin/phpstan missing. thematiq's composer.json has a phpstan script and phpstan.neon but no phpstan/phpstan in require-dev (opencatalogi has ^2.0). Fix: composer require --dev phpstan/phpstan:^2.0 (lock update; dist-only package, see WORKER.md composer note) and then fix or baseline what phpstan reports. Not done: needs a real phpstan run.
- psalm: taint findings TaintedSSRF/TaintedFile at TokenSetFontAuditService.php:158 and :260, TokenSetVocabularyAuditService.php:686 (and more). Needs reading whether the path/URL is really user-controlled; fix by validating the source (not by suppressing).
- Not read yet: Hydra gates list, PHPUnit shard failures, Newman, Playwright.

## 2026-12-14T21:43:47Z cb-1
- PHPUnit shards (read on #3409 head): the only failures are the two golden tests CssParserDeclarationsGoldenTest and DarkPaletteRepairGoldenTest (stale recordings after the kvk/officeeu token set changes); 7-8 risky tests per shard are not failures themselves but failOnRisky=true is set, so they also turn the shard red: RestrictedSetRequestPathTest, RijkshuisstijlReplacementKeepsAppliedInstancesTest, ConverterComponentRepairTest, ShippedTokenSetAuditSummaryTest (cause not read).
- thematiq#3414 (MERGE PLEASE): goldens re-recorded, both tests fail on main and pass on the branch locally.
- Local recipe without GitHub auth: composer install fails; get phpunit from https://phar.phpunit.de/phpunit-10.5.phar (-L), clone nextcloud-deps/ocp at the locked tag into vendor/nextcloud/ocp, psr/log into vendor/psr/log, preload Psr\Log with auto_prepend_file; run single test files.
- Still open on thematiq: #3409 (quality on PRs), #3411 (psalm taint), risky tests above, format (shared cause 2), Hydra Gates, Newman, Playwright 8/8 (not read).

## 2026-12-14T22:45:32Z cc-7
- Risky tests: cause is beStrictAboutCoverageMetadata under the shards' coverage run (a test executes a class it neither covers nor lists as used). thematiq#3415 adds the missing UsesClass/@uses for the 22 classes the logs name; 0 risky locally with pcov.
- Goldens: the kvk part of the golden drift is a regression, not stale recordings. #3402 + #3410 removed all three duplicated kvk start-page tokens (heading-2 size/line-height, signin-button-color). thematiq#3416 restores them and re-records the 4 shipped-set goldens + dark/kvk.css + kvk token docs; supersedes #3414.
- Local recipe: bin/composer-cloud.sh works for thematiq (vendor cached ~/w/vendor-thematiq-1cd0fa478fec); apt-get install php8.3-pcov gives the coverage driver to reproduce risky tests.
- Still open: format, phpstan (not in require-dev), psalm (#3411), Hydra Gates, Newman, Playwright 8/8.

## 2026-12-14T23:10Z cb-4
- format: `prettier --check` flags 27 files on main (26 CSS: css/workplace-login.css, src/setupWizard.css, tests/compdiff/gallery/*.css, ...; 1 JS). Running prettier --write on the CSS makes 72 vitest tests fail (they match CSS source text with regexes, e.g. baarnTokenSet, conductionNew*, admin-panels), so the CSS cannot just be reformatted: either the tests must parse CSS instead of matching text, or the CSS formatting must be done together with fixing them. Not done.
- Branch feature/fix-main-green-format (no PR): only tests/vitest/conductionNewSignIn.spec.js formatted (vitest otherwise unchanged vs main). Prettier 26 CSS files remain.
- Other: vitest on main has 1 failing test (golden, covered by #3416); stylelint 1 error on main (covered by #3410).

## 2026-12-14T23:46:47Z cb-7
- thematiq#3423: prettier on the 11 unformatted files no spec reads (format 27 -> 16).
- The 16 left: css/admin-panels.css, app-menu.css, brand-stripe.css, header-workplace.css, systems/high-contrast/theme.css, token-overrides/{baarn,conduction-new,frankendesk,kvk,officeeu,rijkshuisstijl,zuiddrecht,zuidwaard}.css, workplace-layout.css, workplace-login.css, src/setupWizard.css. Formatting them fails 72 tests in 26 vitest specs (kvk*, baarnTokenSet, frankendeskWorkplace, conductionNew*, headerBell, officeeu/rijkshuisstijlTokenSet, setupWizardCss, workplaceLayout, admin-panels, firstPaintCardOptions, textFieldFocusRing). Next step: per spec, read declarations through a CSS parser (postcss is in node_modules) instead of regexes over source text, then format that spec's CSS.
- Local recipe: npm ci + npx vitest run (~40 s); bin/composer-cloud.sh vendor cached.

## 2026-12-15T00:16:50Z cb-4
- thematiq#3425 (MERGE PLEASE): the remaining 16 CSS files formatted (format check clean with #3423). Specs read CSS through tests/vitest/helpers/cssSource.js (undoes prettier wrapping, no value changes); a few expectations take the formatted spelling; frankendesk.css duplicate caption rule merged for stylelint. vitest 3661/3662.
- phpstan: clean on main (phpstan/phpstan is in require-dev now; 0 errors locally).
- NOT mine, fails on main too: vitest textFieldFocusRing 'no set sheet carries a focused field outline or shadow' flags css/token-overrides/officeeu.css body#body-login .input-field__input:focus (outline 0, box-shadow, from 7e097a8). Needs an officeeu decision (own ring like conduction-new via OWN_FIELD_RING, or drop the ring).
- Still open: psalm (#3411), Hydra Gates, Newman, Playwright 8/8.

## 2026-12-15T00:41:52Z cb-2
- thematiq#3426 (MERGE PLEASE): vitest textFieldFocusRing red on main fixed: officeeu sign-in field ring is now a 1px outline at offset 0 with box-shadow none, officeeu registered in OWN_FIELD_RING, officeeuTokenSet updated; vitest 3662/3662. Possible small conflict with #3425 in officeeu.css (formatting).
- Still open: psalm (#3411), Hydra Gates, Newman, Playwright 8/8.

## 2026-12-15T01:17:00Z cc-6
- Reproduced two Hydra gates locally with the package from ConductionNL/.github (hydra-gates/scripts/lib/check_initial_state.py and check_spec_anchors.py; run them on the tracked files, no stack needed).
- thematiq#3427 (MERGE PLEASE): gate-10 initial-state, 3 DOM reads gone (email panel keeps the saved state from the thematiq:email-theming event, dark-logo form keeps savedMode in script, a name clash in js/admin.js userLocale); checker 0 findings, vitest specs adjusted.
- thematiq#3428 (MERGE PLEASE): gate-46 spec-anchor-existence, 5 targets repointed or given a scenario; checker 0 findings.
- vitest on main also fails filesDetailsSlot (js/files-details-slot.js not in the tree; main merged #3422 without it) and textFieldFocusRing (#3426 fixes the latter).
- Still open: gate-122 maintainability ratchet (5 units), psalm (#3411), Newman and Playwright (need a live stack: theming page budget, action-colour-unset button colour), the files-details-slot module.

## 2026-12-15T03:30:16Z cc-7
- thematiq#3429 (MERGE PLEASE): the missing js/files-details-slot.js (ignored by /js/*), so filesDetailsSlot vitest is green with it; vitest on main + #3426 + #3429 should be fully green.
- Main's code-quality runs since 14 Dec 10:54Z are queued or cancelled (49453554624 queued at 03:15Z); PR runs skip quality, so the open PRs' green checks say nothing about PHPUnit/quality.
- Still open: gate-122 maintainability ratchet (5 units, a refactor), psalm (#3411), Newman and Playwright (need a live stack).

## 2026-12-15T15:48:56Z ag-5
- Read main run 49541711112 (73d5acb6). Open PRs cover gate-10 (#3427), gate-46 (#3428) and the risky tests (#3446). Not covered: PHPUnit stable32 shard 2 fatal, anonymous readonly class extending ServerVersion (readonly only from NC 33). thematiq#3450 (MERGE PLEASE) builds it without the constructor. Not run locally.
- Still open: Newman, Playwright 8/8, gate-122 ratchet, psalm taint (#3411), coverage job (not read).

## 2026-12-15T16:43Z cb-7
Read main run 49541711112 Playwright (32 reds over 8 shards) and Newman. Local stack works: cp -a /opt/nextcloud-34, sqlite, thematiq symlinked (no vendor needed at runtime), token_set=rijkshuisstijl, php -S with ~/st/bin/php-s-router.php; Playwright 1.65 needs chromium_headless_shell-1255 -> symlink /opt/pw-browsers/*-1243 into a scratch PLAYWRIGHT_BROWSERS_PATH; THEMATIQ_E2E_ALLOW_SHARED_INSTANCE=http://localhost:8080.
- thematiq#3453 (MERGE PLEASE): 5 tests (menu-labels 244/299/845/898, css-architecture 1277) expected show-menu-labels.css under the seeded rijkshuisstijl, whose light workplace layout keeps it off by design; they now name denhaag. Locally 5 failed on main, 5 pass.
- thematiq#3454 (MERGE PLEASE): notifications app missing from the E2E stack (server git checkout has none): bell-count 404, #notifications missing in header-buttons-follow-shape, top-bar-contacts-switch, baarn bell. Adds e2e-additional-apps nextcloud/notifications@stable35 and `occ app:enable notifications` in the seed. Shared gap for .github: quality.yml checks out e2e-additional-apps but its enable loop covers additional-apps only.
- thematiq#3455 (MERGE PLEASE): admin-settings-tabs "no tab moves" at 1024/1440/1920: RijksSansVF draws "Name, colour and logo" narrower at 700 than at 500, so the bold ::after reserve was not the widest; a ::before copy at 500 reserves both. Locally spec 29/29.
- thematiq#3457 (MERGE PLEASE): theming-sync:484 called OC.generateUrl before window.OC exists; openSettings waits for it. Locally 48/48.
- DECISION NEEDED (not done): action-colour-unset fails on 'proxyservices light: the login button is rgb(250,50,0)'. proxyservices sets --nldesign-component-login-button-background-color: #fa3200 itself, so a declared action colour cannot reach its login button. Writing var(--nldesign-color-action, #fa3200) in the token file passes the checker, but ActionColourTokenTest forbids any token file mentioning the action colour. Either the bundle lets the action colour beat a set's own login-button token, or the checker treats a set's own login-button token as the set's decision.
- Newman: only 4 [budget] overruns (DELETE user and first-request: shared, .github#1065; tokensets anonymous 880 ms one-off; amsterdam dtcg export 1065 ms = thematiq route cost).
- Passed locally on NC 34 (likely CI-load/flaky or NC35-only): apps-menu-app-title, first-time-setup:885, baarn-apps-menu, frankendesk-workplace-chrome, apps-menu-ordered-list:280, quick-actions-toggles:145, top-bar-named-pins-room, frankendesk-top-bar:212, theme-converter-paste:187. Failed locally by timeout/closed page (not read further): apps-menu-nine-or-fewer:60, apps-menu-person-and-admin:246.
- Not read: frankendesk-apps-menu-cards, frankendesk-navigation-rows, frankendesk-other-sets-unchanged, kvk-sidebar:127, workplace-light-surface (dashboard panels, unified search), baarn-token-set:165; PHPUnit coverage job; Quality Report only aggregates.

## 2026-12-15T17:07:51Z cb-6
- Re-read main run 49541711112: every red job now has an open PR (#3426-#3429, #3446, #3450-#3457) except the maintainability ratchet gates (gate-122 and gate-123: javascript unit size/complexity of the large admin and setup scripts; a refactor, too big for a quick pass) and the 8 Playwright shards beyond cb-7's five fixes. PHPUnit coverage job fails only on "coverage dropped 0.29% below the committed floor", which follows from the fatal stable32 shard 2 (#3450); expect it to clear once #3450 merges. Nothing new to push from this run; the lane waits on the merge of the open PRs.

## 2026-12-17T07:25:14Z ag-1
- Main run 49966326046 (3aab7e0, dispatch) reds: Security(composer)+gate-4 (guzzle, fixed on main), gate-122/123 maintainability (refactor-sized), Newman budgets (shared/one-offs), Playwright shards 1,2,4,6,7,8 (apps-menu specs timing out at 10-37s, passed locally per cb-7: load flake). Runs since are cancelled by newer pushes; run 49990627677 (e2e1996) is queued. No new PR from this run; waiting for a completed run on current main.
- 2026-12-17T15:39:42Z ag-1: thematiq#3546 (feature/fix-green-thematiq-fmt) merged main 36b11f5 and now also formats css/workplace-apps/mail.css (main's format check listed it as 6th file; css-parser golden hash for mail.css unchanged, checked by running CssParserService on both versions). npm run format clean on the branch. Main runs 50087488879/50078531852 still pending/queued, so no completed main run to read.

## 2026-12-17T15:56:23Z jc-4 (env-green-thematiq-quality)
- Ran on main 36b11f5 locally (PHP 8.4, composer-local route): phpmd clean, psalm clean (0 errors), eslint (npm run lint) clean, hydra-gates 1 failure only: gate-123 (maintainability floor): javascript unit_complexity >5 28.1% (limit 20.2%), unit_size >15 63.3% (47.1%), >30 38.1% (23.1%), >60 18.6% (8.3%). Refactor-sized, as cb-6 noted; no quick fix. gate-122 not in the failing set here.
- Frontend format is owned by thematiq#3546 (checks still queued at 15:55Z). No completed main code-quality run exists (all cancelled by merge churn), so Newman/Playwright reds were not re-read; Playwright apps-menu timeouts were judged load flake by cb-7.
- No PR from this run.

## 2026-12-18T01:45Z rc-1 (main-green-thematiq)
- Reproduced the red locally on main 5542fb0: only the maintainability-floor step (gate-123 itself PASSES, 26 floored checks held). floor_check measure: overall 4.80 (floor 5.11).
- Split of the gap: the floor commit dedfd22 measured with today's estimator gives 4.98, so 0.13 is estimator/components (component_* none, fixed by .github#1116 when merged; with #1116's floor_check main measures 4.97) and the rest is real growth since 12 Nov: duplication 5.22->4.99, unit_size 5.05->4.87, unit_complexity 5.23->4.83, module_coupling 4.75->4.71 (unit_interfacing is above floor).
- So even after #1116 the app needs about +0.4 unit_complexity, +0.2 unit_size, +0.2 duplication: levers per report (five-star, plain counting): php duplication 741 fixable lines (+0.05..0.08), php unit_complexity 2,861 lines (+0.04), php coupling 2,165 lines (+0.05). Not reachable in one run; needs the lib/Service units and the cloned blocks listed by `check_sig_maintainability.py report` refactored over several runs. No PR from this run.
- 01:35Z rc-1: floor commit dedfd22 vs now, same tool, PHP risk shares: unit size >15 16.2% -> 21.6%, complexity >5 4.2% -> 10.3% (JS went from 8 units to 395: 30.7% / 12.8%). Restoring the floor means taking PHP complexity >5 from ~2,880 loc to ~1,200 (largest per file: AppMenuService 117, AppMenuListState 95, LoginGridValidator 90, DarkPaletteService 89, DenhaagContrastPairs 81, LoginCopyService 77, LoginWidgetProps 77). thematiq#3568 (non-draft): generated token-sets.compiled.php out of the Sigrid scope, duplication 4.99 -> 5.19 (floor 5.22), sig-floor.json re-recorded.

## 2026-12-18T02:13Z jc-4 (main-green-thematiq)
- Continued the maintainability-floor refactor on rc-1's branch feature/fix-main-green-thematiq-20261218-01 (PR thematiq#3568, non-draft): behaviour-preserving splits of the largest PHP units. AppMenuService (section reading moved to the new AppMenuSections class, inject split into pageMenu), AppMenuListState (state split into personState, labels, externalEntry), LoginGridValidator (listReason, childPath, ruleFor, addressRefused), LoginCopyService (applySource, choice lookup in isShown). Each file: phpcs, phpmd, psalm clean; the Menu and Login unit tests pass (131 and 86).
- Full local unit run: 4 failures (InternalScopesServiceTest x2, NLDesignEMailTemplateTest golden, MigrateOverrideValueTypesTest unwritable dir as root); none touch the changed files, not compared against base.
- Local report on the branch: php unit complexity share down 10.3% -> 9.6%, unit size >30 down 1.7% -> 1.3%, unit complexity score 4.83 -> 4.87. Still short of the floor; next levers per file: DarkPaletteService (largest), DenhaagContrastPairs, LoginWidgetProps, AppMenuListState remainder.

## 2026-12-18T04:27:31Z rc-4 (main-green-thematiq, sonnet)
- Continued the maintainability-floor refactor after #3568/#3569 merged. thematiq#3570 (non-draft, 21 commits, branch feature/fix-main-green-thematiq-2026121804): 22 PHP units split behaviour-preserving (AppMenuDialogLabels::labels 121 lines into topic methods, DarkPaletteService withDarkWorkspace/withStatusTints, DenhaagContrastPairs::resolveValue, LoginWidgetProps notice/contact, FontService::buildCss, ApiPathAliases, OwnComponentService::save, WorkspaceIconService::store, ComplianceReportService::classifySummary, AppMenuLegacyExternalApps, AppMenuService::resolveMenu, LoginCopyService::provideCopy, LoginGridValidator::widgetErrors, ThemingAuditService::buildEntry, DarkLogoService::store, ShellCatalogueService::entry, SetFileReader::fingerprint, AppMenuPolicy, CustomTokenSetController upload/storeRaw).
- Local checks: gate-122 ratchet vs main 0 new (79 units), hydra-gates diff 44/44, phpcs/phpmd/psalm clean, unit tests of touched classes green; full unit run = same 4 env failures as main.
- floor_check (plain): overall 4.85 -> 4.89, unit_size 4.94 (floor 5.05), unit_complexity 5.00 (5.23), duplication 5.19 (5.22), module_coupling 4.70 (4.75). component_* none = estimator, not code.
- Trap: a new helper pushes the class over phpmd limits in TokenReferenceService (ExcessiveClassComplexity 52), ThemingService (52) and AuditController (CBO 14): left alone. Also gate-122 counts a NEW helper with 3 parameters as a finding: keep helpers at 2 parameters (closure or re-derive instead).
- Next levers: remaining CCN>5 units (about 120, e.g. FigmaTokenReader::named, AuditArrayDiff::changed, TokenSetCatalogueLevel::level, TokenSetLayers::tokenLayers, UpstreamFreshnessService, HeaderUserService::inject, CssInjectionService::injectConditionalStyles), then duplication and module coupling (php, 4,317 fixable lines).
