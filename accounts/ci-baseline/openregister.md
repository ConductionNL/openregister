# main-green-openregister (cb-2, 2026-12-14T16:47:06Z)
- Frontend Check (format): fixed in openregister#15927 (prettier --write, 1289 files, MERGE PLEASE). Two specs adjusted; FileAccessLinksModal.spec.js and listPages.dom.golden.spec.js fail on main already (not touched).
- Frontend Check (check:schema-l10n): ratchet grew, 434 uncovered vs baseline 427 (7 new schema strings with no en.js key). Needs the 7 keys added in en.js and translated per locale (docs/l10n-workflow.md 6.15), not a baseline bump. Find them with node scripts/check-schema-l10n.js --list against the previous baseline commit.
- Still open: phpcs, psalm, phpstan, phpmd (cancelled), PHPUnit legs, Newman (COMMON.md 3), Playwright E2E, Frontend Tests (unit) and Frontend Coverage (job logs only show step echo; reproduce locally), Hydra Gates. Main's code-quality runs after 14:28Z are queued/cancelled, so there is no fresh baseline.

# main-green-openregister (cb-1, 2026-12-14T20:11:28Z)
Reproduced locally on main 59f11a30 (composer-local route, PHP 8.3.37):
- phpcs (`--standard=phpcs.xml --warning-severity=0`): 0 errors, green. Not a cause on this main.
- psalm 7.16.0: with the CI settings (threads=1, 2G) it dies with "Allowed memory size exhausted" in the scanner. With 8G it gets through scanning and analysis, then CRASHES in the taint stage: `Undefined array key -2` at vendor/vimeo/psalm/src/Psalm/Internal/Codebase/TaintFlowResolution.php:3026 (TaintFlowGraph::connectSinksAndSources -> TaintFlowResolution::resolve -> walk -> enterSpecializedCall -> addEntryCaller). So psalm is red from a psalm crash, not from reported type issues. Next: find which psalm.xml/CLI option turns taint analysis on (grep taint in psalm.xml gave nothing; check the CI call), then either pin psalm to a version without the bug or run it without taint; also raise the memory limit in the CI call or reduce the scanned set.
- phpmd (`phpmd lib text phpmd.xml --baseline-file phpmd.baseline.xml`): ran 20+ min on one core with no output when I stopped it (killed by PID). That is why CI shows it cancelled: the job is too slow, not failing on rules. Next: check if --cache or a split by directory brings it under the job limit.
- phpstan, PHPUnit legs, Newman, Playwright, Hydra gates: not reached.
- Open PRs from earlier workers: #15927 (format), #15929 (l10n), #15930 (jest/eslint), all blocked on CI that is still queued at 19:23Z.
- cb-1 addendum: the second phpmd call (hydra-gates phpmd-unusedparams.xml over lib) exits 3 with a PDepend parser exception (stack ends in AbstractPHPParser::parseOptionalStatement); the first call only ended because I killed it (143). Next: find the lib file PDepend cannot parse (pdepend 3.x vs PHP 8.3 syntax).

# main-green-openregister (cb-3, 2026-12-14T22:47:04Z)
- No code change. Still blocked on the stack: no COMPOSER_AUTH and composer cannot fetch from github.com in this sandbox, so psalm (taint-stage crash TaintFlowResolution.php:3026, psalm.xml has no taint setting; CI runs plain psalm via enable-psalm) and phpmd (PDepend parse exception) cannot be reproduced. Needs a worker with COMPOSER_AUTH, or a pinned psalm version bump tried through a PR so CI reproduces it.
