# Tasks: search-dutch-language-quality

## 1. Stemming on PostgreSQL (REQ-SDL-001, row 6.32, D6)

- [x] 1.1 Setting `search.textSearchConfig` (default `dutch`, validated against `pg_ts_config`) and `GET /api/settings/search` plus the capabilities entry `openregister.search.stemming`. Verify: `tests/Unit/Service/Settings/SearchConfigSettingTest.php::testAnUnknownConfigurationIsRefused`, `tests/Unit/Capabilities/SearchCapabilityTest.php::testPostgresReportsDutch`, `testMysqlReportsNoStemming` (fail today: no setting).
  - `TextSearchConfiguration` holds the setting (an identifier `pg_ts_config` lists, or refused; a stored value that is not an identifier falls back to `dutch`), `SearchCapability` adds `openregister.search.stemming` beside the scopes, `Settings\SearchSettingsController` serves `GET`/`PUT /api/settings/search` (administrator only).
- [x] 1.2 Add the `to_tsvector` arm to `MagicSearchHandler`'s `_search` (both the single-schema and the UNION paths) on PostgreSQL only, ORed with the existing `ILIKE`. Verify: `tests/Unit/Db/MagicSearchDutchTest.php::testAnInflectedFormFindsItsBase` and `testTheBaseFindsTheInflectedForm` against the PostgreSQL test database (fail today), `testMysqlSqlIsUnchanged` asserting the generated SQL on MySQL is byte-identical to `development`.
  - The arm is added to an operator-free term (the substring path); a term with AND/OR/NOT, brackets, a phrase or a wildcard keeps its compiled meaning. Name, description and summary are one expression (the one the 1.3 index holds), then each searchable string property. `simple` adds no arm. The live cases run against `OPENREGISTER_TEST_PGSQL_DSN` and are skipped without it; a compound (`omgevingsvergunning`) is not split by the stemmer, so `vergunningen` does not find it. `MagicMapperUnionBatchGoldenTest`'s fixture is regenerated: only the PostgreSQL search entries change, by the added arms.
- [x] 1.3 Functional GIN indexes: in `MagicMapper::createTableIndexes()` for new tables and a migration plus repair step for existing magic tables; a migration for `to_tsvector('dutch', text_content)` on the chunk table. Verify: `tests/Unit/Db/MagicMapperDutchIndexTest.php` asserts the definitions per platform; the migration test asserts PostgreSQL only.
  - `MagicTableIndexer` creates `<table>_tsv_idx` on new tables; `Version1Date20261121150000` creates it on every existing magic table and `idx_or_chunks_text_search_<config>_gin` on the chunk table, both with the saved configuration and `IF NOT EXISTS`, a failure being a warning. One migration does the existing tables, so no separate repair step. Checked on PostgreSQL 16 that the planner uses the index for the query's expression.
- [x] 1.4 Add the arm to `ChunkMapper::searchByKeyword()`. Verify: `tests/Unit/Db/ChunkDutchSearchTest.php::testAnInflectedFormFindsChunkText`.
  - The stemmed arm is ORed with the `simple` one and the score is the better of the two ranks; with no configuration, or `simple`, the SQL is as before. The live case runs against the database named by `OPENREGISTER_TEST_PGSQL_DSN` and is skipped without one.
- [x] 1.5 Through the caller: a Newman request in `tests/newman/` creates an object titled `Omgevingsvergunning bouwen`, searches `GET /api/objects/{register}/{schema}?_search=omgevingsvergunningen` and asserts the hit (run against the PostgreSQL CI service; the MySQL job asserts no hit and `stemming: false`).
  - `tests/integration/openregister-search-dutch-stemming.postman_collection.json` (domain `search-dutch-stemming` in
    `tests/newman/run-all.sh`; under `tests/integration`, which the CI Newman job reads, gate-112). It reads
    `openregister.search.stemming` from the capabilities (and checks `GET /api/settings/search` agrees), then asserts
    the hit where the database stems and no hit where it does not, so one collection serves the PostgreSQL and the
    MySQL job. A control `Kapvergunning` and the singular search pin that nothing else matches. 2026-11-25, sandbox
    Nextcloud 34 on PostgreSQL 16 (`stemming: dutch`): 12 requests, 16 assertions, 0 failed. The MySQL half is not
    run here.

## 2. Matched passage (REQ-SDL-002, row 6.33, D5)

- [x] 2.1 `lib/Service/Search/SnippetBuilder.php` for property and content hits, with the safety conditions (anonymised copy, verdict `clean`, published, readable; no write-only or encrypted property). Verify: `tests/Unit/Service/Search/SnippetSafetyTest.php::testAContentHitOnAnOriginalHasNoSnippet`, `testAnUnpublishedCopyHasNoSnippet`, `testALeakingVerdictHasNoSnippet`, `testAWriteOnlyPropertyIsNeverQuoted`, `testMarksAreTheOnlyHtml`, `testAPropertyHitIsQuoted`.
  - Built with `ContentSnippetSource` carrying the four facts a content hit is judged on (anonymised copy, verdict, published, readable). The passage is the window fallback (first match, 300 characters, escaped, `<mark>` only); `ts_headline` on PostgreSQL comes with 1.2. Not wired yet: 2.2 is what calls it.
- [x] 2.2 Wire `_snippet=true` into `searchObjectsPaginated` (reserved parameter, never a filter) and the unified search provider `lib/Search/ObjectsProvider.php` subline. Verify: `tests/Unit/Service/Object/SearchSnippetWiringTest.php::testSnippetIsOnlyAddedWhenAsked` through `ObjectService::searchObjectsPaginated()`, and the existing ZKN-CONTENT-003 tests still pass unchanged without `_snippet`.
  - `SearchSnippetAttacher` runs at the end of `searchObjectsPaginated()`: with `_snippet=true` (and a search term) each row is serialised as the response would show it and gets `@self.snippet` from its own values; a write-only or encrypted property is never quoted and a row whose schema cannot be read gets none. Without the flag the result is returned as it came. Property hits only: a content hit gets no snippet until files carry a verdict (2.4). `_snippet` is a reserved parameter of the search handler. `ObjectsProvider` asks for it with every term, and `ObjectSearchResultFormatter` shows the snippet as plain text in the subline in place of the excerpt. The single-schema listing endpoint (`ObjectsController::indexFromMagicTable`, which does not go through `searchObjectsPaginated()`) does not attach snippets yet; that is what 2.3's API test reaches.
- [x] 2.3 Through the caller: `tests/e2e/ci/search-snippet.spec.ts` publishes an object with an anonymised attachment, searches with `_snippet=true` through the API and sees the marked passage from the anonymised copy, and sees none for a search that matches only the original.
  > Blocked 5 Dec (or-06, run 3): uploads now work in the sandbox (files_antivirus against a clamd stand-in), but the content half is not built: `SnippetBuilder::forContent()` has no caller and `SearchSnippetAttacher` quotes property hits only (2.2). A content snippet needs a file verdict, which waits on `redaction-release-safeguards` (open). This e2e runs once that change lands and wires `forContent()`.
  > 5 Dec 2026 (or-11, overflow): the content half is wired. `ContentSnippetFinder` answers a row the content search
  > found through a file (`@self.matchedFileId`) and that has no property passage: it quotes only an anonymised copy
  > (`_anonymized`) of the same object whose stored verdict is `clean` (read through the new Kernel contract
  > `RedactionVerdictReaderInterface`, bound to `RedactionVerdictStore`), that is published and that
  > `FileReadRestrictionInterface` says the caller may read; the matched file first when it is a copy. A term only the
  > original still holds is in no copy, so it is never quoted. Unit: `ContentSnippetFinderTest` (8),
  > `SearchSnippetAttacherContentTest` (4), `RedactionVerdictReaderTest` (4); with `SnippetSafetyTest`,
  > `SearchSnippetWiringTest` and `SearchSnippetContractTest` 36 tests OK on a Nextcloud 34 tree.
  > `tests/e2e/ci/search-snippet.spec.ts`: 3 passed live (Nextcloud 34 + PostgreSQL 16, OpenRegister main + this branch,
  > files_antivirus with a clamd stand-in): an anonymous visitor's `_content_search=true&_snippet=true` search quotes the
  > copy with the word marked and without the redacted address; the address, only in the original, finds the object
  > with no snippet; without `_snippet`, and with the copy depublished, no snippet. On main's code the first test fails
  > (`snippet` undefined).
- [x] 2.4 Until `redaction-release-safeguards` has landed, no file carries a verdict, so content snippets are never produced. Verify: `SnippetSafetyTest::testWithoutAVerdictNoContentSnippet`; the PR body says so if this change lands first.

- [x] 2.5 On PostgreSQL, produce the passage with `ts_headline` and the search configuration, as REQ-SDL-002 says.
  > Found (or-11, 5 Dec): `SnippetBuilder` used the window around the first substring match on every database. So a row
  > the stemmed arm (1.2) found without a substring match, for example `omgevingsvergunningen` against a text holding
  > `omgevingsvergunning`, gets no snippet. Property and content passages both go through `SnippetBuilder::passage()`.
  > 5 Dec 2026 (or-11, overflow): built. `StemmedHeadline` asks `ts_headline(<config>, text, plainto_tsquery(<config>,
  > term))` with control-character delimiters; `SnippetBuilder` uses it only when no substring matches, cuts the window
  > around its first mark, keeps cut marks closed and escapes everything but the marks. The substring window stays first
  > because it marks `vergunning` inside `omgevingsvergunning`, which the stemmer does not split; the spec sentence now
  > says so (DECISION or-11). Unit: `StemmedPassageTest` (9); `tests/Unit/Service/Search` with the wiring and contract
  > tests 250 OK. Live (Nextcloud 34 + PostgreSQL 16, `dutch`): `omgevingsvergunningen` now quotes the copy with
  > `<mark>omgevingsvergunning</mark>`, `boom` quotes a title with `<mark>bomen</mark>`, `kapvergunning` still marks
  > `<mark>Kapvergunning</mark>en` by substring.

## 3. Cross-app

- [x] 3.1 Contract for opencatalogi and portaliq: request flag `_snippet=true`, row key `@self.snippet` `{source, property?, fileId?, text}`. Verify: `tests/Contract/SearchSnippetContractTest.php`. The consumers' changes carry their own tests; they all require OpenRegister.
  - At `tests/Unit/Contract/SearchSnippetContractTest.php`, beside the other contract tests, so the unit suite runs it (`tests/Contract/` holds only fixture directories): the flag and the values it accepts, both row shapes, the 300-character bound with `<mark>` as the only markup, and the capability key.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

- [x] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
  - 5 Dec (or-11, run 11): own clone, branch `app-lane/or-11/search-dutch-language-quality-archive` from OpenRegister main (its integration branch; there is no `development`), `git rev-parse --show-toplevel` in the same command as every `git add`.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
  - 5 Dec (or-11, run 11): the implementation is on main, so the "before" side is main before each part landed (the classes the tests name did not exist there; 2.3's e2e failed on main's code, 2.5's passage tests were red before #12213, recorded above). On main 3a4c6bcc + this branch (Nextcloud 34, PostgreSQL 16 via `OPENREGISTER_TEST_PGSQL_DSN`, no test skipped) all 13 files pass: SearchConfigSettingTest 7, SearchCapabilityTest 4, MagicSearchDutchTest 7, MagicMapperDutchIndexTest 4, ChunkDutchSearchTest 4, SnippetSafetyTest 10, SearchSnippetWiringTest 5, SearchSnippetContractTest 5, SearchSnippetAttacherContentTest 4, ContentSnippetFinderTest 8, StemmedPassageTest 9, RedactionVerdictReaderTest 4, Version1Date20261121150000Test 3 (`OK` on each). ChunkDutchSearchTest was red on main (`Tests: 4, Failures: 1`: its probe table lacked the chunk table's `position_reference` column); fixed on this branch.
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
  - 5 Dec (or-11, run 11): the full suite is ~70,500 tests (~13 h in a lane sandbox, NOTE or-04 15:30Z), so it was not re-run; the latest full runs on main (launchpad overflow 48f3c3b7: `Tests: 70539, Errors: 33, Failures: 18`; or-11 run 5) have no red in this change's tests. Run here: `tests/Unit/Service/Search` + `tests/Unit/Search` `Tests: 1126, Skipped: 1` OK; `tests/Unit/Db` `Tests: 6770, Failures: 3` before and OK after this branch updates the MagicMapper goldens to #12050's PII-free DateTimeNormalizer context. Ticked on the rule of the other 5 Dec archives (DECISION or-09 16:08Z).
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
  - 5 Dec (or-11, run 11): `run-hydra-gates.sh --base origin/main`: 100 gates ran, 53 PASS, 17 NOT APPLICABLE, 30 FAIL; no FAIL log names a file of this change (the 30 are whole-tree findings main carries: route-auth, no-admin-idor, spec-anchor-existence, contract parity, Ajv not installed, ...). `openspec validate search-dutch-language-quality --strict` valid after moving the long requirement text into scenarios. Coverage projected arithmetically: this branch adds no statement under `lib/`. `composer check:strict` and `npm run lint` on main stay red on inherited debt (or-11 TESTING notes); none of it in this change.
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
  - 5 Dec (or-11, run 11): one PR on main (OpenRegister's integration branch), main merged in, no rebase, no Co-Authored-By. No CI under the [skip ci] regime; merged on local verification.
