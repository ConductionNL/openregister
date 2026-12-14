# main-green-openregister

## 2026-12-14 cb-3 (first run)
Baseline: dispatch run 49269708579 (code-quality on main, 14 Dec 10:53Z) red: Security (composer), Frontend Tests (unit), Frontend Check (format, check:schema-l10n), eslint, stylelint, phpcs, phpmd, psalm, phpstan, every PHPUnit leg, Newman, Playwright, Hydra Gates. Local main is already past the stylelint result of that run (0 errors on current main).
- check:schema-l10n: 434 uncovered vs baseline 427; the 7 extra were forms_register payment-step strings. Fixed in openregister#15929 (en.js + 35 locales, one commit each; parity/test:l10n/browser-en green, uncovered back to 427).
- Frontend Tests (unit): 3 failures, all test-side after the FilesIndex U05 refactor; eslint: 2 irregular-whitespace (literal BOM). Fixed in openregister#15930 (whole jest: 781 suites green).
- Security (composer): guzzle bump is openregister#15917 (ci-common-composer). Left after it: openai-php/client 0.19.2 (low advisory <=0.21.0). It is a transitive pin: theodo-group/llphant 1.10.12 (latest) requires openai-php/client ^0.19.2, so the lock cannot move without an llphant release or an `audit.ignore` entry. Needs a decision, not done.
- Frontend Check (format): prettier --check finds 1289 unformatted files on main. A mass reformat conflicts with every open branch; needs the coordinator to pick a moment (COMMON.md cause 2).
- eslint: 5 x @nextcloud/no-removed-globals on OC.Files.Sidebar in src/files-sidebar.js (removed in NC 33): needs a design decision (new Files sidebar API), not done.
- Next: phpcs (about 20 files, line length / inline IF / doc comments), then psalm, phpstan, phpmd; PHPUnit legs and Newman not read yet.
