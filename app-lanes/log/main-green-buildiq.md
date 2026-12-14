# main-green-buildiq
- 2026-12-14T16:52:56Z cc-7: latest completed main run with jobs is the dispatch 49269801671 (f59a75fe); push run 49309600449 cancelled, 49312715004 (70189aac) still queued. Red there: phpcs, psalm, phpmd, eslint, Security (npm), Security (composer) (= COMMON.md 1, fixed by buildiq#2436), Hydra Gates, check:schema-l10n, format (COMMON.md 2), Newman (COMMON.md 3), SBOM, all PHPUnit legs (COMMON.md 4), Playwright.
- Done: check:schema-l10n -> buildiq#2437 (MERGE PLEASE).
- Next: phpcs (job 151601365378: many files with warnings; find the ERROR lines), psalm, phpmd, eslint, Security (npm), SBOM, then PHPUnit's first error.
