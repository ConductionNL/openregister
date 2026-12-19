# app-opencatalogi state

- 19 Dec rc-3: main CI green on 101e1b2a (CI, Release, Container image success). Docs capture failed once on an older sha at "Install Nextcloud" (environment). Open red PRs not touched: #3791 (draft, 175 files, gates 122/123), #3166 (stale, base main, from fix/live-test-issues).
- Goal 2 (coverage): branch feature/test-coverage-opencatalogi-rc3, PR #3795 into feature/test-coverage. e2e-coverage uncovered 280 -> 223. Done specs: public-api-caching, maintenance-commands (4 of 5), citizen-collections (9), saved-searches (11), woo-metadata-suggestions (6), woo-category-mapping (7), publication-document-references (5), publication-inspection (6), retention extend.
- Tool: python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py <repo> --mode report. Marker: `- @e2e exclude covered by <file>::<test> (phpunit)` as last bullet of the scenario.
- Env: composer install works with COMPOSER_ALLOW_SUPERUSER=1 and composer-local.json (phpstan removed), --prefer-dist. Tests needing OpenRegister classes (SlaAddition, ObjectDeletion) error locally; CI has them.
- Next: ooapi-catalog-publication (12, needs new tests), open-data-tables (7), woo-transparency (22, mostly UI/deck), first-time-onboarding (9), publication-attachment-defaults (10), publications (10).
