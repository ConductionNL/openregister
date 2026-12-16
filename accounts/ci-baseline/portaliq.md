# portaliq main-green notes

## 2026-12-16 jc-4
- Latest completed full run on main: dispatch 49707809338 (03:11Z), red: Hydra Gates (14 gates + maintainability floor), PHP Quality (phpmd), Frontend Check (format), Newman, every PHPUnit leg. Push runs on main are cancelled by newer pushes or queued for hours (49788984150 queued since 11:45Z), so no newer completed run exists.
- phpmd, run locally on main 537566d: 85 findings in lib/ (19 ExcessiveClassComplexity, 17 CyclomaticComplexity, 14 CouplingBetweenObjects, 12 NPathComplexity, 7 TooManyMethods, 3 each StaticAccess / ExcessiveParameterList / ExcessiveClassLength / BooleanArgumentFlag, 2 TooManyPublicMethods, 1 ShortVariable, 1 ExcessiveMethodLength). Report: run `php -d memory_limit=2G vendor/bin/phpmd analyze lib --format text --ruleset phpmd.xml`.
- Fixed: portaliq#4649 (two StaticAccess findings). Left: ClientContactLink -> ClientLinkConfig::fromPortal (static factory, tests call it), SearchSuggestController `$q` (public query param name), the rest are real refactors (DisplayKeys, ListBlockNormaliser, SchoolBlockKeys, CitizenCaseController 1194 lines / 42 methods, ...).
- Not yet looked at: Hydra Gates list, Frontend Check (format) file list, PHPUnit leg cause, Newman functional failure.
- Local setup that worked: composer-local route from accounts/WORKER.md; vendor/bin/phpmd, phpcs, phpunit (`-c phpunit-unit.xml --no-coverage`) all run.
- 2026-12-16 ag-2: Frontend format now only 5 files; fixed in portaliq#4651. Still red/unread: phpmd (83 left), Hydra Gates, PHPUnit, Newman.
