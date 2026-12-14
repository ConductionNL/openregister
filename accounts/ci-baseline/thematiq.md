# main-green-thematiq

## 2026-12-14T17:58:42Z cc-8
Read dispatch run 49269764465 (83acc28c; main's push runs since are queued/cancelled). Red: stylelint, Security (composer, guzzle: thematiq#3407 merged), Hydra Gates, psalm, phpstan, format (shared cause 2), phpmd (thematiq#3405, open), PHPUnit coverage + all PHPUnit shards, Newman, Playwright 8/8, Quality Report.
- thematiq#3410 (MERGE PLEASE): stylelint, 3 duplicate custom properties in css/tokens/kvk.css (same values), golden hash re-recorded with CssParserService itself; stylelint exit 0, vitest 3656/3656.
- thematiq#3409 (MERGE PLEASE): quality job AND phpunit-shard job skipped on PRs (COMMON §6). Until it lands, #3405 and #3410 get no quality run.
- phpstan: exit 127 = ./vendor/bin/phpstan missing. thematiq's composer.json has a phpstan script and phpstan.neon but no phpstan/phpstan in require-dev (opencatalogi has ^2.0). Fix: composer require --dev phpstan/phpstan:^2.0 (lock update; dist-only package, see WORKER.md composer note) and then fix or baseline what phpstan reports. Not done: needs a real phpstan run.
- psalm: taint findings TaintedSSRF/TaintedFile at TokenSetFontAuditService.php:158 and :260, TokenSetVocabularyAuditService.php:686 (and more). Needs reading whether the path/URL is really user-controlled; fix by validating the source (not by suppressing).
- Not read yet: Hydra gates list, PHPUnit shard failures, Newman, Playwright.
