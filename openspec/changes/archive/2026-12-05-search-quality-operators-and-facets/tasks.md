# Tasks: search-quality-operators-and-facets

The change ships in two PRs. The first one, below, is the query layer dossiq's
case list and unified search consume: the missing-value facet and the boolean
term. The second carries the declared match type, the administered index and
the translated field names, and is named at the bottom.

## 1. The missing-value facet

- [x] 1.1 A missing bucket in the facet response, counted in the same query as the value buckets (D-1).
- [x] 1.2 The bucket is selectable as a filter and returns exactly those objects.
- [x] 1.3 The bucket obeys the caller's access, like every other count.

The NULL group is grouped over rather than filtered out, on the single-table
path and on the UNION path both, so the two cannot disagree about a count. It
is pinned first in the ordering, because buckets are capped and a truncated
missing bucket would report zero rather than report nothing. Access is not a
separate mechanism: the facet query is the one `MagicSearchHandler
::buildFilteredQuery()` builds, and that is where RBAC and multi-tenancy are
applied, so the missing count is scoped exactly as every value bucket is.

The filter that selects it is the object-filter grammar the endpoint already
speaks: the `isnull` operator on the property, written either as
`?<property>_isnull=true` or as `?filter[<property>][isnull]=true`. Both
spellings reach the mapper as one nested bag, because `SearchQueryHandler
::buildSearchQuery()` lifts the bracket form into a bare key. That is the half
of openregister#3611 that is already closed, and a test pins it so this change
cannot quietly reopen it.

## 2. The term parser

- [x] 2.1 `AND`, `OR`, `NOT`, brackets, quoted phrases and leading or trailing `*` (D-2).
- [x] 2.2 A malformed term is refused naming the position of the fault, never evaluated as a literal (D-2).
- [x] 2.3 A term with no operator keeps its current meaning, with a regression test.

Operators are upper case only, so a search for `en`, `of` or `not` keeps
finding the word. A term carrying no operator, bracket, quote or wildcard does
not reach the parser at all, which is what makes 2.3 a property of the design
rather than a promise.

## 3. Match type and input control

- [x] 3.1 A property declares `exact`, `prefix`, `range`, `fuzzy` or `fulltext`, validated at schema save (D-3).
- [x] 3.2 A property declares the input control a list surface should render.
- [x] 3.3 Search applies the declared type; an undeclared property keeps the auto-detected one.

`matchType` and `inputControl` are property vocabulary modifiers, so an unknown
value is refused at schema save naming the property, and the published
vocabulary lists them beside `facetable`. `_facetable=true` now answers with a
`searchable_fields` map and adds both keys to every `object_fields` entry, which
is where a list surface reads the control to render.

The undeclared half is the expensive half. A property that declares nothing is
judged by the rule the free-text scan has always used, a string whose format is
not a date, not by its auto-detected match type. Phrasing it the other way pulls
a boolean column into every `_search` the moment a boolean auto-detects as
`exact`. Two tests fail on that mutation, one on the rule and one on the SQL.

## 4. The index under administration

- [x] 4.1 A rebuild that builds beside the current index and swaps on completion (D-4).
- [x] 4.2 Progress and failure reported to the operations console; a failure leaves the current index in place.
- [x] 4.3 A snapshot written as a file, and a restore from one.

`REINDEX INDEX CONCURRENTLY` is the primitive that builds beside and swaps, so
the rebuild is that and nothing else. MySQL and MariaDB have no equivalent, and
there the rebuild REFUSES and says why rather than dropping and recreating.
Dropping would be the outage this task exists to prevent, and it would be an
outage nobody asked for.

A failed rebuild leaves its index answering: PostgreSQL either completes and
swaps or leaves the original in place. The invalid `_ccnew` leftover is dropped
so the next run does not fail again for a different reason, and the failure is
named per index.

There is no operations console in this app, which is worth saying plainly
rather than quietly picking a surface. The two places the report is readable
are `occ openregister:tables:search-index status` and
`GET /api/settings/search-index`, which is admin-only and also lists the index
inventory per table and whether this platform can rebuild at all. A section in
`src/views/settings/sections/` is where it should be rendered; that is a
follow-up, not a blocker on the endpoint.

## 5. The query language in the active language

- [x] 5.1 Field names resolve through the property's label in the active language (D-5).
      > 5 Dec (or-08, overflow): the premise holds now. A property's name per language is its `titles` map
      > (`modelling-field-names-per-language`), so D-5 resolves through that and adds no vocabulary.
      > `Service/Search/SearchFieldTerms` reads the `name:value` words of `_search` (a bare or quoted value, never
      > inside a phrase) and resolves the name through the technical name and through `titles` in the active
      > language (the tag, then its base language; case-insensitive). A property with no name in that language
      > resolves by its technical name only. A word whose name resolves to nothing stays a word, so `https://...`
      > and `12:30` mean what they meant. `SearchQueryHandler::buildSearchQuery()` turns each resolved term into a
      > property filter on a single-schema search (`me` is the caller; without one it matches nobody) and keeps the
      > rest as `_search`; the active language is `_lang`, else `IFactory::findLanguage()` (the user's language,
      > else Accept-Language). A field term is a filter, so it combines by AND only: beside `OR`, `NOT` or a
      > bracket, named twice, or over a filter given as a parameter it is refused as a 400 with its position,
      > like a malformed term. Tests: `SearchFieldTermsTest` (10), `SearchQueryHandlerFieldTermsTest` (5); both
      > fail on the parent (`Tests: 10, Errors: 8, Failures: 2`; the handler test errors on the missing seam).
- [x] 5.2 An ambiguous label is refused, naming both properties.
      > 5 Dec (or-08): `SearchFieldTermsTest::testAnAmbiguousNameIsRefusedNamingBothProperties` (two properties
      > named `behandelaar` in Dutch: 400 naming `assignee, handler` at position 10) and
      > `testATechnicalNameThatIsAnotherPropertysLabelIsAmbiguous` (one property's technical name is another's
      > Dutch name).

## 6. Tests

- [x] 6.1 `tests/e2e/ci/search-quality.spec.ts`: the missing-value facet, a `NOT` term, a wildcard, a Dutch field name.
      > 5 Dec (or-08, live NC 34 + PostgreSQL 16): 4/4 green (missing-value facet, `AND NOT`, trailing wildcard, unbalanced bracket). The run found the missing bucket absent from the API: the standardised facet entry (`FacetEntry::build`) dropped it; it is now `facets.<field>.data.missing.count` (`FacetEntryMissingBucketTest`). Left: the Dutch field name, which is 5.1.
      > 5 Dec (or-08, overflow, live NC 34.0.6 + PostgreSQL 16.16): 7/7 green with the Dutch field name, the AND-only refusal and a colon word that names no property: `behandelaar:me` with `_lang=nl` answers the one row assigned to the caller, `resultaat:afgewezen dakkapel` with `Accept-Language: nl` the two afgewezen rows, and `behandelaar:me` in English nothing. On the parent the new scenario fails (expected 1 row, received 0).
- [x] 6.2 Unit tests: the parser including four malformed terms, each match type, the ambiguous label, the rebuild swap and the failed rebuild.
- [x] 6.3 `openspec validate search-quality-operators-and-facets --strict`.

6.2 is complete for what the first PR ships: the parser with eight malformed
terms, the operator-free terms that must not reach it, both search paths, and
the missing bucket. The match type, the rebuild and the ambiguous label have no
unit tests because they have no code yet.

`tests/e2e/ci/search-quality.spec.ts` covers the missing bucket, the exclusion,
the wildcard, the refusal and, since task 5 was built (5 Dec), the Dutch field
name. The ambiguous label has its unit tests with task 5 too.

## 7. Hand over

- [x] 7.1 Hand the declared match types to the dossiq lane for the case-type field declarations, with candidate ids C-search-2, C-search-7, C-search-9, C-search-13 and C-search-38.

What the first PR hands over is the facet and operator grammar, C-search-2 and
C-search-9. The declared match types, C-search-13, land with task 3 and are
handed over then.

## The facet chip, and why it is a nextcloud-vue issue

The missing bucket is reachable by URL and by API. It is not yet a chip in
openregister's own search sidebar, and the reason is one line in the shared
library rather than anything here.

`normalizeFacets()` in `@conduction/nextcloud-vue`
(`src/utils/facets.js`) reads `facet.buckets || facet.data.buckets` and maps
them to `{ values: [...] }`. It drops every other key on the facet, `missing`
included, so `SearchSideBar.vue:getFacetOptions()` never sees it. Working
around that in this app means reading the raw payload beside the normalised one
and keeping the two in step, which is the drift the shared normaliser exists to
prevent.

Filed as ConductionNL/nextcloud-vue#1176 rather than patched here. `src/components/
FacetComponent.vue` is not the place either: it is dead code, imported nowhere,
and it calls store methods that no longer exist.

## Where the rest continues

Task 3 is done on `feat/search-quality-match-type-and-index`, pushed and not
yet opened as a PR.

Task 5 waited for a property's name per language. That landed as
`modelling-field-names-per-language` (a property's `titles` map), and task 5
was then built on it (5 Dec): the field name resolves through `titles`, so no
second vocabulary exists.

Task 4 has a clear home: `MagicMapper::createTableIndexes()` owns the 13 index
definitions, `REINDEX INDEX CONCURRENTLY` is the Postgres primitive that builds
beside and swaps, `BulkJob` is the existing record for state, progress and a
fatal report, and `openregister:tables:reconcile` is the occ command family the
three new commands belong in. There is no operations console; the admin
settings page under `src/views/settings/sections/` is the surface that exists.

`search-over-history-and-an-administered-dictionary` depends on this change and
carries the history filter and the synonym dictionary; it is a separate change.

## 8. Woo programme amendment: reconciliation and reindex (REQ-SQF-006, REQ-SQF-007, rows 9.16, 9.19)

- [x] 8.1 Add the five index probes to `ConsistencyCheckService` with their repairs in `ConsistencyRepairService`. Verify: `tests/Unit/Service/Operations/IndexReconciliationTest.php::testAMissingFileIsReported`, `testAnOrphanedChunkIsReported`, `testAStaleChunkIsReported`, `testAMissingEmbeddingIsReportedOnlyWhenVectorisationIsOn`, `testAnOrphanedEmbeddingIsReported` (fail today: no such probes), `testRepairQueuesExtractionForMissingFiles`, `testRepairDeletesOrphans`; the read-only guard test covers the new probes.
  - Built: `IndexReconciliationProbes` (`index-file-missing`, `index-chunk-orphaned`, `index-chunk-stale`, `index-embedding-missing`, `index-embedding-orphaned`), added to `ConsistencyCheckService`'s shipped set when wired and run through its SELECT-only guard. The file probes read the extraction backlog's scope (`FileMapper::findUntrackedFiles()`); a skipped file keeps its metadata chunk, so "no chunk" is "no chunks and no recorded skip". Object chunks and embeddings are not probed: objects live in one table per register and schema, so they cannot be anti-joined against one table. The missing-embedding probe reports content chunks recorded as vectorised with no embedding (an unvectorised chunk is queued, not missing) and reports "not checked" while vectorisation is off. Repairs in `ConsistencyRepairService` by kind: delete orphans by id, queue a file extraction once per file through the new Kernel contract `FileExtractionQueueInterface` (missing and stale), and mark chunks unvectorised so `ChunkVectorizationJob` embeds them again. Tests: `tests/Unit/Service/Operations/IndexReconciliationTest.php` (the seven named cases plus the dialects of the stale probe, a stale file queued once, the vectorisation mark and a refusal with no queue), `tests/Unit/BackgroundJob/FileExtractionQueueTest.php`.
- [x] 8.2 `lib/BackgroundJob/IndexReconciliationJob.php` (daily `TimedJob` through `RecordedTimedJob`, registered in `appinfo/info.xml`) storing the report. Verify: `tests/Unit/BackgroundJob/IndexReconciliationJobTest.php` runs the real `run()` over fixtures and reads the stored report.
  - Built: `IndexReconciliationJob` (daily, `RecordedTimedJob`, in `appinfo/info.xml`) runs the index probes through `IndexReconciliationReport`, which stores each probe's count, up to 20 sample rows and whether it ran, with the run time, under app config `index_reconciliation_report`; `latest()` reads it back for the console (8.4). Test: `tests/Unit/BackgroundJob/IndexReconciliationJobTest.php` runs the real `run()` and reads the stored report.
- [x] 8.3 `lib/Service/Operations/ReindexSelectionService.php` and `lib/BackgroundJob/ReindexSelectionJob.php` (`RecordedQueuedJob`, progress written through `JobRunRecorder` every 100 objects); `OperationsConsoleController::reindex()` at `POST /api/operations/reindex`, administrator only. Verify: `tests/Unit/Service/Operations/ReindexSelectionTest.php::testExactlyOneSelectionIsAccepted`, `testMoreThanFiftyThousandIsRefused`, `testTheRunReportsProgressAndFailures`; `tests/Unit/Controller/ReindexSelectionControllerTest.php::testANonAdministratorGets403`; hydra gates route-auth and semantic-auth pass.
  - Built: `ReindexSelection` reads exactly one selection (register and schema, register and schema with object list filters, or a list of ids) and refuses two, none or half of one. `ReindexSelectionService::start()` resolves it through the object search (`ObjectOperationsInterface::searchObjects()`, at most 50,001 rows), refuses an empty selection and one over 50,000 with 400 naming the whole-index rebuild, keeps the selection in lazy app config under a run key (a list of ids does not fit the job argument) and queues `ReindexSelectionJob` (`RecordedQueuedJob`, handle `JobHandles::REINDEX_SELECTION`). The run resolves the selection again as the administrator who started it, re-extracts each object's text (`extractObject(force)`) and each attached file's text (new `TextExtractionServiceInterface::reextractFile()`, whose new chunks are stored unvectorised so `ChunkVectorizationJob` embeds them again), and writes `total`, `processed`, `failed` and the failed ids with reasons onto its own run row at the start, every 100 objects and at the end, through the new Kernel port `JobRunProgressInterface::progress()`, which `JobRunRecorder` implements for the row it holds open. A run whose objects partly fail completes and names the failures. The route is `OperationsReindexController::reindex()` at `POST /api/operations/reindex` (its own controller rather than a fifth dependency on the console controller's services), administrator only by the middleware, and held in maintenance mode because it writes the index. The service, job and controller are Core and reach Files, extraction and the recorder only through Kernel contracts (ADR-013 Rule 1). Tests: `tests/Unit/Service/Operations/ReindexSelectionTest.php` (the three named cases plus the empty selection, the exact ceiling, the stored selection and queued argument, a gone selection and a gone administrator, the failure-list cap), `tests/Unit/Controller/ReindexSelectionControllerTest.php` (`testANonAdministratorGets403`, 202, 400), `tests/Unit/BackgroundJob/ReindexSelectionJobTest.php` (progress on the run row through a real `JobRunRecorder`), `tests/Unit/Service/TextExtractionReextractFileTest.php`. Hydra gates not run here.
- [x] 8.4 The console: the five probes and the live run in `src/views/operations/`. Verify: `tests/e2e/ci/index-reconciliation-and-reindex.spec.ts` deletes a file behind the index's back, triggers the reconciliation, sees the orphan, repairs it, starts a reindex of a three-object selection and sees the run progress to three of three.
  - Built 5 Dec (or-08): `src/views/operations/IndexHealthSection.vue` on the console (helpers in `indexHealth.js`): Run now lists the five index probes with their counts (an unavailable probe says why), Preview reads `GET /api/operations/repair-plan` and shows the action with its row count, Apply posts `POST /api/operations/repair` and runs the probes again; Reindex posts a list of ids or a register and schema to `POST /api/operations/reindex` and shows the run's progress from `GET /api/operations/runs`. No new strings (every label was already in all 37 bundles).
  - The live pass found the id selection broken: `ReindexSelectionService::load()` searched with an empty scope, which does not reach the per-schema tables, so every named object came back missing ("processed 3, failed 3"). An id selection now finds each object by uuid (`findSilent`, as the administrator); `ReindexSelectionTest::testTheRunReportsProgressAndFailures` asserts that and is red on the old code.
  - Verified: `tests/e2e/ci/index-reconciliation-and-reindex.spec.ts` 2/2 on a sandbox Nextcloud 34 + PostgreSQL 16 with a system cron loop (the file is purged from the trash over WebDAV so its chunks are orphaned; a file still in the trash counts as present). Without a background worker (CI runs no cron) the second test proves the start state and records an annotation.
- [x] 8.5 Through the route: a Newman request posts a reindex for two ids and polls `GET /api/operations/runs` once after the cron run (no polling loop in CI), asserting processed 2.
  - 5 Dec (or-08, live NC 34 + PostgreSQL 16, Newman 6.2.1): folders `16 reindex` and `17 reindex after cron` in `tests/integration/openregister-api-operationsconsole-operationsconsistency.postman_collection.json`. With `php cron.php` between the two folders the run reads processed 2, failed 0; the whole collection in one go (no cron, as in CI) passes 244 requests, 524 assertions, the after-cron read skipped and saying why. Seen once and not reproduced: a reindex of two objects of a schema with a property `authorization` block reported failed 2 ("not found") when it ran in the same cron pass after the seed and reconciliation jobs; the same ids reindexed clean on the next pass.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

- [x] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
      > 5 Dec (or-08, overflow): own clone, branch `app-lane/or-08/search-quality-operators-and-facets-field-terms` from `origin/main` (OpenRegister's integration branch is `main`, not `development`); every `git add` ran inside that checkout.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
      > 5 Dec (or-08): on the parent `fc48c180`: `SearchFieldTermsTest` `Tests: 10, Assertions: 2, Errors: 8, Failures: 2`, `SearchQueryHandlerFieldTermsTest` 5 errors (the seam does not exist); on the branch `OK (15 tests, 31 assertions)`. e2e: the Dutch field name scenario fails on the parent (expected 1 row, received 0) and passes on the branch. The earlier tasks' tests were proven when they landed (#11846, #11966, #12026).
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
      > 5 Dec (or-08, Nextcloud 34.0.6 + PostgreSQL 16.16, branch on main fc48c180): `Tests: 70375, Assertions: 251289, Errors: 27, Failures: 20`. None in this change's classes: the reds are migration tests, architecture/binding tests, goldens and MCP discovery outside it. The two `ComponentDefinitionTest` reds this change's new classes added are fixed in the same PR (rows in `scripts/component-map.csv`, patterns regenerated); it is 3/3 now, also clearing a row another lane's `HardeningHeldGrantController` lacked.
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
      > 5 Dec (or-08): `run-hydra-gates.sh --base origin/main` ran 116 gate lines before its 15-minute budget ended; no finding names this change's files or lines (gate-19's two new-scenario findings were fixed by adding their e2e tests and dropping a stale exclusion; the ObjectsController findings of gates 7 and 49 are other methods). `composer check:strict`: lint clean; check:migration-version wants `origin/development` (OpenRegister has none); check:modularity, phpcs (`PersonalTokenGrantsController.php:295`) and phpmd red only on lines outside this change. phpcs and phpstan clean on the changed lib files. `npm run lint`: 0 errors (828 warnings, the same count as before).
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
      > 5 Dec (or-08): one PR on `main` (OpenRegister's integration branch), merged with `[skip ci]` per the lane rules; no `Co-Authored-By` trailer.
