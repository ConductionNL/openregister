
## 2026-12-14T22:18:12Z cb-5
- Frontend Check (format): stackiq#2739 prettier --write over the format glob (463 files, needed two passes to be idempotent), plus moveToOrganisationLauncher.spec.js made whitespace tolerant; vitest 3270 green locally. MERGE PLEASE (merge late-ish: touches 463 files, open PRs will need merges).
- phpcs (run 49391823612): not reproducible locally, phpcs.xml references vendor/conduction/hydra-gates/quality-config/phpcs.xml which composer install does not provide in the sandbox. Run log lists ERROR lines per file; next worker read job 152024119319 for the errors (the visible FILE list is mostly 1-warning files).
- Still open: phpcs, psalm, phpmd, Hydra, Newman, PHPUnit legs, Playwright.
