# thematiq app state
- 2026-12-19 rn-4: main green (CI success at 817f878c, 12:32Z). Open PRs into main are drafts or dependabot (no red work done there).
- Coverage: thematiq#3610 merged into feature/test-coverage: unit tests for 36 lib classes (value objects, ThemeImage*, ImageResponseTrait, BrandedMailButtons, GenerateDarkVariantsRepairStep, IconPackSupport, CustomSetMetaReader, AppMenuFormerCreateSwitch, EmailLogoAddress, CopyValues, AuditEntryBuilder, PackageZip, AppMenuValueRules, AppMenuSections, TokenReferenceCells, CoreThemingState, AppMenuDialogLabels, AuditLogStore, ProvidesLicenceGate). Mutation checked per batch.
- Classes without a test reference left: TokenRegistryInterface (interface, nothing to test), ConfigBundleCommand (abstract base, only a constructor). Re-run the reference scan to confirm (the list was 39).
- Next: scenarios (852 uncovered of 2391; classify API-only ones as phpunit/newman, browser ones as Playwright), starting from feature/test-coverage.
- Setup notes: the app must sit in /opt/nextcloud-35/apps-extra/thematiq (symlink) for phpunit; composer needs composer-local.* without phpstan. Full tests/Unit run takes over 7 minutes there; run touched files only. php-cs-fixer with several paths needs --config=.php-cs-fixer.dist.php (without it it errors silently).
- Perf: PERF-HANDOFF items for thematiq are done or dropped as of 19 Dec.
