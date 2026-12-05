# Tasks: anonymisation-discloses-itself-pipeline

## 1. Disclosure per document (REQ-ADI-005)

- [x] 1.1 Add `TextDisclosure` entity, mapper and migration (`file_id`, `service`, `host`, `at`, `bytes`) and `TextDisclosureRecorder`, called from every outbound site in `EntityRecognitionHandler` (Presidio, OpenAnonymiser external, LLM) and the Dolphin extraction client before the request is sent. Verify: `tests/Unit/Service/Anonymisation/TextDisclosureRecorderTest.php::testEveryOutboundSiteRecords` enumerates the outbound clients by reflection so a new client without a record fails; `testAFailingRecordStopsTheExternalCall`.
- [x] 1.2 Route `GET /api/files/{fileId}/anonymisation/disclosures` (`#[NoAdminRequired]`, file read access checked in the method). Verify: `tests/Unit/Controller/FileDisclosuresControllerTest.php` with 200 for a reader and 403 for a non-reader; Newman request in `tests/newman/`; hydra gates route-auth and no-admin-idor pass.

Build note (1.1): the only outbound call that carries text today is `EntityRecognitionHandler::postAnalyzeRequest` (Presidio, external OpenAnonymiser). LLM detection falls back to regex and no Dolphin client exists in `lib/`, so neither sends text yet; the reflection test fails the moment either opens an HTTP client without recording.

Build note (1.2): route, controller and `FileDisclosuresControllerTest` are done. The Newman requests are in `tests/newman/openregister-anonymisation-disclosures.postman_collection.json` (reader 200, non-reader 403, anonymous 401, and the admin pipeline report with a non-admin 403), registered in `tests/newman/run-all.sh`; they have not been run against a live instance yet.

## 2. Pipeline report (REQ-ADI-006)

- [x] 2.1 Add `ContentPipelineReport` listing every step with its state and the setting that controls it; route `GET /api/admin/anonymisation/pipeline` (admin only). Verify: `tests/Unit/Service/Anonymisation/PipelineStepReportTest.php::testEveryRegisteredStepHasAReportEntry` and `testAnOffStepNamesItsSetting`.
- [x] 2.2 Record each step's outcome on the `AnonymisationLog` run from the real anonymise path. Verify: `testARunRecordsEveryStepOutcome` through `DocumentProcessingHandler::anonymizeDocument()` with a DOCX fixture.
- [x] 2.3 Show the list on the file configuration page. Verify: `tests/e2e/ci/anonymisation-disclosure.spec.ts` opens the page, switches the anonymiser (Entity Recognition) off and sees it reported off naming its setting, and on again and sees it on. 2 passed on Nextcloud 34 + PostgreSQL 16. The spec's scenario named the PDF metadata sanitiser, which has no switch (it reports `always-on`, build note 2.1); the scenario is amended to the step that does switch, and the test also asserts the sanitiser reads `Always on`.
- [ ] 2.4 The file's anonymisation details view listing its disclosures (REQ-ADI-005, "an officer sees where the text went"), with its e2e in the same spec file. Split from 2.3: there is no details view in `src/` yet (the route `GET /api/files/{fileId}/anonymisation/disclosures` exists, 1.2), and a live disclosure needs an external Presidio endpoint the sandbox does not run.
  - 2026-12-05 (or-09): the view is built. `src/components/files-sidebar/TextDisclosureList.vue` sits in the Files sidebar extraction tab and lists, per disclosure, the service, its host, the moment and the size sent, from `GET /api/files/{fileId}/anonymisation/disclosures`; with none it says the text was not sent outside this server, and a failed read says so instead of claiming nothing was sent. `TextDisclosureList.spec.js` (4 tests) and `ExtractionTab.spec.js` (the tab passes its file id) pass; strings in all 37 locales. Still open: the e2e, which needs a detection through a live external Presidio endpoint to produce a disclosure.

Build note (2.1): the PDF text replacer, the PDF metadata sanitiser and the DOCX and ODT sanitisers have no setting that turns them off, so they report `always-on`; the anonymiser reports `on`/`off` by `entityRecognitionEnabled`.

Build note (2.3): the list is on the file configuration page (`AnonymisationPipelineList.vue`, an "Anonymisation pipeline" card read again after every settings save), with its strings in all 37 locales and `AnonymisationPipelineList.spec.js`. The e2e spec is a browser check and is not written yet, so the task stays open.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

- [ ] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
- [ ] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
- [ ] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
- [ ] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
- [ ] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
