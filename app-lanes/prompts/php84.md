# Lane php84-<app> (Ruben, 16 Dec 2026): the whole fleet moves to PHP 8.4

Args: LANE, REPO. Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first (no AI trailers, no [skip ci]; PR to main from feature/php84; open it as a normal non-draft PR when ready, draft while not).

Ruben decided to raise every fleet app's minimum PHP to 8.4 at once, so security fixes that need 8.4 (azjezz/psl via php-soap/veewee in integriq, 16 Dec) can be installed, and because main now tests only the newest PHP (ADR-142).

In ConductionNL/$REPO:
1. composer.json: `"php": "^8.4"`, `config.platform.php` "8.4.x" (use the current 8.4 patch the fleet's CI image runs, e.g. 8.4.16; check .github quality.yml's php setup), then `composer update --lock` (or the composer-cloud route in WORKER.md) and, where audit advisories now have a fix on 8.4, update those packages (`composer audit` must exit 0 or list only advisories already ignored with a reason).
2. appinfo/info.xml: `<php min-version="8.4" .../>` (keep other attributes like min-int-size).
3. Workflow callers: if the app's code-quality.yml passes `php-version` or `php-test-versions` with 8.3, change to 8.4 (php-test-versions: ["8.4"] or ["8.4","8.5"] when the app already tests 8.5).
4. Code: PHP 8.4 deprecations that turn the suite red (implicitly nullable parameter types `Foo $x = null` -> `?Foo $x = null`, etc.): fix what PHPUnit/psalm/phpstan report; no unrelated refactors. Psalm/phpstan config phpVersion 8.4 where set.
5. Run the diff check, the PHPUnit suite and composer audit locally (WORKER.md 'No Nextcloud in this environment?' for a stack). Say in the PR what ran.
6. If integriq: the main-green-integriq lane may already have done this (07:56Z decision); then only finish what is missing.
One PR, then touch accounts/done/$LANE.
