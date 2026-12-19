# app-opencatalogi state

- 19 Dec rc-3: main CI green on 101e1b2a (CI, Release, Container image success). Docs capture failed once on an older sha at "Install Nextcloud" (environment). Open red PRs not touched: #3791 (draft, 175 files, gates 122/123), #3166 (stale, base main, from fix/live-test-issues).
- Goal 2 (coverage): PR #3795 into feature/test-coverage, MERGED (merge commit) 19 Dec 13:08Z. e2e-coverage uncovered 280 -> 158 (122 scenarios) by linking existing PHPUnit tests and adding 11 new ones. Only specs and tests changed.
- Tool: python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py <repo> --mode report. Marker: `- @e2e exclude covered by <file>::<test> (phpunit)` as last bullet of the scenario. Mark only a test you ran green; mutate once per batch.
- Env: composer install works with COMPOSER_ALLOW_SUPERUSER=1 and composer-local.json (phpstan removed), --prefer-dist. Tests needing OpenRegister classes (SlaAddition, ObjectDeletion, PropertyRbacHandler) error or skip locally (InspectionControllerTest, CouncilHarvestServiceTest, PublishRightsSchemaTest); CI has them. Do not claim those scenarios without a green run.
- What is left (158): the PHPUnit-linkable scenarios are used up. Remaining are UI scenarios: woo-transparency (22, deck/reading-room design the code no longer follows), retrofit-2026-05-26-* (about 30, Playwright), publication-attachment-defaults (10, nextcloud-vue CnFilesTab), publications (9), opencatalogi-adopt-or-abstractions (7), first-time-onboarding (spec says a config-check step, the code removed it: spec drift, fix the spec first). The next owner needs the Playwright stack (cov-lane.md "Your Nextcloud stack") for the rest.
- Gate 102 manifest-l10n-coverage fails on 204 manifest strings without nl.json keys (inherited, not from this work): a l10n lane could close it.
- Goals 3 (performance) and 4 (SIG) not started for this app.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- main package-lock.json out of sync (npm ci: Missing pinia@4.1.1): regenerate with plain npm install on the main-green branch. See queue 2026-12-19T13:16:22Z.
