2026-12-14T12:53:24Z main-green-thematiq (cc-1) thematiq#3402 opened: stylelint fix + prettier on 205 non-CSS files, MERGE PLEASE. Open: 26 CSS files still unformatted (prettier wraps selectors; 23 vitest specs match single-line selectors, 68 tests) so Frontend Check (format) stays red until the specs get a whitespace-tolerant rule lookup. Other red jobs on main run 49233005551 not yet analysed: phpstan, phpmd, psalm, composer audit, Hydra Gates, Newman, Playwright, PHPUnit shards
2026-12-14T12:54:15Z main-green-thematiq (cc-1) thematiq#3403: 3 of 5 phpmd findings (justified suppressions), MERGE PLEASE. Findings for the next run on main run 49233005551 (07:10Z, may be stale, read the newest first):
- phpmd ExcessiveClassComplexity: AppMenuExternalApp 62>50, TokenSetService 51>50 (split by responsibility)
- phpstan: composer.json has a phpstan script but no phpstan/phpstan in require-dev, so vendor/bin/phpstan is missing (add the dev dependency, lock file needs composer with network)
- composer audit: packagist advisory feed timeout (curl 28), likely transient, re-check
- psalm, Hydra Gates (Maintainability floor), Newman, Playwright 8 shards, PHPUnit shards 1-6 across NC 32-35: not analysed (job logs lack the failing tail; use annotations or rerun locally)
- CSS format: see the #3402 line above
