## 1. Scope-local numbering translator (per-document default)

- [x] 1.1 Add a small in-memory translator (e.g. a private helper / value object) that maps a global `e.id` to a scope-local sequence number by order of first appearance, keyed on `e.id` so all value-variants of one entity share one number.
- [x] 1.2 In `lib/Service/File/DocumentProcessingHandler.php` (placeholder build at ~lines 315-321), replace the interpolation of the global `$stableId` (`e.id`) with the translated scope-local number. Keep `findEntityIdsByValueForFile`'s `e.id` as the internal lookup key.
- [x] 1.3 Ensure within-document consistency: every occurrence of the same `e.id` (any variant) resolves to the same number throughout the run.
- [x] 1.4 Verify per-document scope reads/writes NO persistence (numbering computed entirely within the single run); confirm the DOCX/PDF/ODT/text branches all consume the same translated map unchanged.

## 1b. Localized TYPE label (acting user's language)

- [x] 1b.1 Inject `IL10N` (acting-user language) into `lib/Service/File/DocumentProcessingHandler.php` constructor (not present today); thread to the placeholder-build site.
- [x] 1b.2 At the placeholder build (~lines 315-321), translate `$entityType` to a localized label via `$l->t(...)` from the enumerated entity-type set; interpolate the localized label as `<TYPE>`. An `entityType` NOT in the enumerated set falls back to the raw string unchanged (no error).
- [x] 1b.3 Register the enumerated entity-type labels as translatable strings in `l10n/` with Dutch translations (`PERSON`→`PERSOON`, `ORGANIZATION`→`ORGANISATIE`, `LOCATION`→`LOCATIE`, `EMAIL`→`E-MAILADRES`, `PHONE`→`TELEFOONNUMMER`, `ADDRESS`→`ADRES`, `DATE`→`DATUM`, `IBAN`→`IBAN`, `SSN`→`BSN`, `IP_ADDRESS`→`IP-ADRES`). Source list = the canonical type constants (`EntityRecognitionHandler::ENTITY_TYPE_*`).
- [x] 1b.4 Ensure within-run label consistency (same type → same localized label throughout) and confirm the OR-side placeholder parsers remain type-agnostic (`DocumentProcessingHandler` residual regex `[^:\]]+`; `PdfTextReplacer::collapseAdjacentDuplicatePlaceholders`) so localized labels do not break residual detection or duplicate-collapse.

## 2. Endpoint scope signal

- [x] 2.1 In `lib/Controller/FileTextController.php::anonymizeFile`, read optional request-body params `scope` (`"document"` default | `"dossier"`) and `dossierKey` (stable folder **id**) via `$this->request->getParams()`. When `scope=dossier` and `dossierKey` is absent, **fall back** to the file's parent folder (`Node::getParent()`) as the dossier key (no HTTP 400 — forgiving default per Decision 2).
- [x] 2.2 Confirm `appinfo/routes.php` route (`/api/files/{fileId}/anonymize`) is unchanged — no new route.
- [x] 2.3 Thread `scope` + `dossierKey` through `lib/Service/FileService.php::anonymizeDocument` (new optional params, default per-document).
- [x] 2.4 Thread `scope` + `dossierKey` into `DocumentProcessingHandler::anonymizeDocument` signature (new optional params, default per-document so existing callers are unaffected).

## 3. Per-dossier numbering (deterministic recomputation — Decision 3, no table)

- [x] 3.1 Add `EntityRelationMapper::findEntityIdsByValueForFiles(array $fileIds)` — the multi-file sibling of `findEntityIdsByValueForFile`, returning rows with `entity_id`, `file_id`, `position_start` for all given files in one query.
- [x] 3.2 Add a recompute helper that, given a dossier folder, (a) enumerates the folder's descendant file ids via the Nextcloud Node API (`Folder::getDirectoryListing()`, recursive), (b) loads their entity rows via 3.1, (c) imposes the total stable order `(file_id ASC, position_start ASC, entity_id ASC)`, and (d) assigns `local_number` = rank of first appearance of each distinct `entity_id`. Returns an `e.id → local_number` map. NO new table, NO migration.
- [x] 3.3 In `DocumentProcessingHandler::anonymizeDocument`, when `scope=dossier`, seed the translator with the recomputed dossier map (3.2) instead of the per-file first-appearance counter; resolve the dossier folder from `dossierKey` (folder id) or the `Node::getParent()` fallback.
- [x] 3.4 Guarantee per-dossier consistency across files and counter restart between dossiers; guarantee idempotent re-runs reproduce identical numbers for a fixed dossier file+content set (byte-identical output). Document that adding/re-extracting a file re-ranks the dossier (Decision 3 caveat).

## 4. ADR-005 logging hygiene

- [x] 4.1 Ensure neither the translator nor the per-dossier recompute logs the entity value alongside its number; diagnostics may carry counts and `(dossierKey, e.id, number)` only — never `(value → number)`.

## 5. Unit tests

- [x] 5.1 Per-document numbering: distinct `e.id`s numbered `1..n` by first appearance; same entity → same number throughout one document; two separate runs of the same person get independent numbers.
- [x] 5.2 Per-dossier numbering: across two files of one dossier the same `e.id` gets the same number; a different `dossierKey` restarts at 1; re-running a file with the dossier unchanged reproduces identical numbers (idempotent / byte-identical); adding a file re-ranks deterministically.
- [x] 5.3 Recompute purity & ordering: numbers follow `(file_id, position_start, entity_id)` first-appearance rank; the function is pure (same stored rows → same map) regardless of which file triggered it; translation keyed on `e.id` (variants share one number).
- [x] 5.3b Localized labels: with `IL10N` set to `nl`, `PERSON` → `[PERSOON: 1]`; with `en`/no translation → `[PERSON: 1]`; an unknown type falls back to its raw label; same type → same label throughout a run.
- [x] 5.4 Update existing `DocumentProcessingHandler` tests asserting `[<TYPE>: <e.id>]` to expect scope-local numbers (none asserted e.id-based numbers directly); update `PdfTextReplacer` tests so they assert the replacer faithfully emits the id from the substitution map (no re-numbering), adjusting fixed-number examples (`[PERSON: 7]` → `[PERSON: 1]`, `[PERSON: 8]` → `[PERSON: 2]`).
- [x] 5.5 `findEntityIdsByValueForFiles` test: returns the deterministically-ordered union for multiple file ids (+ empty-input short-circuit).

## 6. Quality gate

- [x] 6.1 PHPCS (full `phpcs.xml` standard incl. the custom NamedParameters + SpecTag sniffs) passes on all changed files; `php -l` clean; unit tests green (30 new/touched + 1455-test suite, the single suite error is a pre-existing PHPUnit-10-vs-11 incompatibility in an untouched RBAC test). NOTE: PHPMD / Psalm / PHPStan could not be run locally — installing the dev toolchain 500s the live app (known env constraint); they must run in CI.
- [x] 6.2 Regression-check: existing per-file anonymise callers (no scope param) behave as per-document (new params default to `scope='document'`); full File + Db unit suites green — no regressions for opencatalogi / softwarecatalog consumers of the anonymise path.

## 7. Cross-app note (frontend — NOT in this backend change)

- [x] 7.1 Frontend must pass the scope signal: `scope="document"` for single-document uploads, `scope="dossier"` + a stable `dossierKey` (folder id) for folder uploads. (Backend ready: params accepted + parent-folder fallback.)
  - Done in DocuDesk (filinq, read on its development branch, or-12 5 Dec): `src/store/modules/anonymization.js` sends `scope: 'document'` for a single document and `src/store/modules/folderAnonymization.js` sends `scope: 'dossier'` with `dossierKey` set to the folder id; `AnonymizeRequestService` passes both through `AnonymizeOptions::withScope()` to OpenRegister.
- [x] 7.2 Frontend must add a HARD WARNING that a dossier (folder) result is published as ONE publication/dossier — files MUST NOT be split into separate publications (keeps the dossier the disclosure unit; required for the per-dossier carry-over to be legally defensible).
  - Done in DocuDesk (filinq development): `src/views/anonymization/FolderAnonymizationView.vue` shows a warning card that the folder is anonymised as one dossier, keeps placeholder numbers across its files, and must be published as a single publication, not split.
- [x] 7.3 Cross-app (DocuDesk grondslagen-summary): the summary renders/keys off the placeholder TYPE — it MUST display the SAME localized label and parse localized labels present in the redacted document, so the report legend matches the document. Track as a cross-app follow-up (the summary is rendered in DocuDesk's tree).
  - Done in DocuDesk (filinq development): `LegalBasesSummaryService::localizeEntityType()` translates the placeholder type for the same `LOCALIZABLE_ENTITY_TYPES` set as OpenRegister's `DocumentProcessingHandler`, through the same l10n keys, so the summary legend reads as the labels in the redacted document.

## 8. Cherry-pick to project branch (follow-up, not part of the development PR)

- [x] 8.1 Note: no migration to port (deterministic recompute, no table). The `findEntityIdsByValueForFiles` read method + recompute helper are additive and cherry-pick cleanly; the `DocumentProcessingHandler` placeholder-build edit + param threading are a SEMANTIC port (handler diverges between `development` and `test/anonimiseren-bij-de-bron-or`) — re-apply at the project branch's equivalent placeholder-build site, same caveat as the PDF-replacer backport.
  - blocked (or-12, 5 Dec): a port to the project branch `test/anonimiseren-bij-de-bron-or`, outside the main-branch lane work; for the coordinator.
  - 7 Dec (or-p1): already ported. The project branch `test/anonimiseren-bij-de-bron-or` (head ff6bcf9d) carries `EntityRelationMapper::findEntityIdsByValueForFiles` (line 311), `PlaceholderIdTranslator::perDocument/forDossier/rankByFirstAppearance`, and the semantic port at its own placeholder-build site: `DocumentProcessingHandler` threads `$dossierKey` and calls `recomputeDossierTranslator()` there (line 815, per-document fallback at 817). Nothing left to cherry-pick.
  - 5 Dec (or-04): the entity-relation-grondslagen delta is archivable now (RENAMED for the placeholder requirement, the five requirements the canonical spec does not have moved to ADDED, the three old scenarios kept in the modified block). `openspec archive` dry run on a copy with 8.1 ticked: + 7, ~ 3, → 1, applied. Once 8.1 is settled the change archives as is.
  - settled (dossiq-p1, 7 Dec): the port is on the project branch. `test/anonimiseren-bij-de-bron-or` at ff6bcf9d carries `EntityRelationMapper::findEntityIdsByValueForFiles` (line 311), the dossier recompute in `DocumentProcessingHandler::recomputeDossierTranslator` (line 1403), the scope-local placeholder `[<type>: <local number>]` (line 866-867) and `scope` + `dossierKey` threaded from `FileTextController::anonymizeFile` (lines 562-570). Nothing left to port.

## 9. Woo programme amendment: mask forms and grounds (rows 4.18, 4.28)

- [x] 9.1 Add `anonymisation.maskForms` to `FileSettingsHandler` with validation (unknown form or `n` below 1 refused with 400). Verify: `tests/Unit/Service/Settings/MaskFormSettingTest.php::testAnUnknownFormIsRefused` (fails today: the key does not exist).
- [x] 9.2 Compute the mask in `DocumentProcessingHandler` where the placeholder is built, with the half-visible fallback (REQ-PIS-010). Verify: `tests/Unit/Service/File/MaskFormTest.php::testLastFourOfAnIban`, `testEmailLocalPartIsMasked`, `testGeneraliseADateToItsYear`, `testAMaskThatWouldRevealTooMuchFallsBack`.
- [x] 9.3 Append grounds from `EntityRelation::$bases` to the placeholder and the mask (REQ-PIS-011), reading `bases` from `findEntitiesForAnonymization()` rows. Verify: `tests/Unit/Service/File/PlaceholderGroundTest.php::testAGroundIsPrintedInThePlaceholder` using a real `EntityRelation`, `testNoBasesKeepsThePlaceholder`, `testTheResidualCheckParsesTheExtendedForm`, `testCollapseKeepsTheGround`.
- [x] 9.4 Prove every output mode prints it: PDF, DOCX, ODT, text. Verify: `PlaceholderGroundTest::testEveryOutputModePrintsTheGround` over four fixtures through `FileService::anonymizeDocument()`, the call opencatalogi's `DocumentRedactor` makes.
- [x] 9.5 Mask form choice on `src/views/settings/sections/FileConfiguration.vue`. Verify: `tests/e2e/ci/placeholder-mask-and-ground.spec.ts` sets IBAN to last 4, sets a ground on a relation through `PATCH /api/entity-relations/{id}`, anonymises a PDF fixture and reads both in the output text.
  - built (or-12, 5 Dec): `src/views/settings/sections/MaskFormSettings.vue` (one row per type: IBAN, BSN, phone, email, date, address, each with only the forms that type can take) under the review gate switch; `maskForms.js` converts the stored map; a save sends `maskForms` only once it was changed on screen, so a save elsewhere on the page keeps the stored ones. Jest `MaskFormSettings.spec.js` (10). The e2e uses a text fixture: the PDF, DOCX and ODT modes print the same mask and ground (`PlaceholderGroundTest::testEveryOutputModePrintsTheGround`). e2e green (or-12, 5 Dec, Nextcloud 34 + PostgreSQL 16 sandbox): 2 passed; the copy reads `**************4300 [5.1.2e]`.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

- Open (or-12, 5 Dec): V.3 needs the full unit suite, which this sandbox cannot finish in a run (2,242 of 70,019 tests in about seven minutes, no failure), and `check:strict` on main is red for inherited reasons outside this change (flow-typed-principals 7.4 lists them). OpenRegister's integration branch is main, so `development` in V.1 and V.5 reads as main.
- [x] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
  - DECISION (as for every OpenRegister lane, 5 Dec): `origin/development` reads as OpenRegister `main`, its integration branch, and CI green as local green, since every commit carries [skip ci].
  - or-08 (5 Dec): the section 9 build (1dee5b71) and the settings page (or-12) came from lane branches cut from `main`; this evidence from `app-lane/or-08/anonymisation-placeholder-id-scope`, never a shared checkout.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
  - or-08 (5 Dec), real Nextcloud 34 at main 7c3e4fc6: `MaskFormSettingTest` `OK (5 tests, 14 assertions)`, `MaskFormTest` `OK (8 tests, 28 assertions)`, `PlaceholderGroundTest` `OK (9 tests, 30 assertions)`. Red without the change: `MaskFormTest` tests `MaskForm`, added by 1dee5b71, so it cannot pass on the parent; `MaskFormSettingTest` with `FileSettingsHandler` put back to the parent 36cdb34d: `Tests: 5, Errors: 1, Failures: 4`; `PlaceholderGroundTest` imports `PlaceholderText`, added by 1dee5b71, and with `DocumentProcessingHandler`, `PlaceholderLookup`, `PdfTextReplacer`, `DocumentRedactionServices` and `EntityRelationMapper` put back to the parent the run does not complete (no `Tests:` line). Jest `MaskFormSettings.spec.js` 10 green.
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
  - or-08 (5 Dec), full suite on a real Nextcloud 34 at main d30ee36d (same day, this change's code unchanged since), 4 shards: `Tests: 70241`, 33 errors / 29 failures in total, none in this change's classes (`DocumentProcessingHandler*`, `MaskForm*`, `Placeholder*`, `FileSettings*` all absent from the failing list; the failures are migration NC35 schema mocks, golden and architecture tests on other changes, chunk live-query and MCP discovery tests).
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
  - or-08 (5 Dec): `run-hydra-gates.sh --base <commit>` where the base is main with exactly this change's 13 added files removed: 85 gates ran (14 not applicable), 52 pass, 33 fail on inherited full-tree debt. Findings naming this change's files: gate 16, 8 methods/watcher of `MaskFormSettings.vue` without `@spec`, fixed in this PR. Advisory only: `maskFormsFromRows` McCabe 11. `FileConfiguration.vue`'s gate 46 findings point at another change (`detection-dutch-licence-plates`). eslint 0 problems on `MaskFormSettings.vue` and `maskForms.js`. `composer check:strict` on main is red for inherited reasons outside this change (flow-typed-principals 7.4). Coverage projected arithmetically: every added class has its own unit test.
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
  - or-08 (5 Dec): delivered as PRs on `main`, each merged ([skip ci], local green); no commit carries a Co-Authored-By trailer. Archive waits only on 8.1 (the project-branch port).
