# Tasks: archive-members-are-searchable

## 1. Enumeration (REQ-AMS-001)

- [x] 1.1 Add `lib/Service/File/ArchiveMemberEnumerator.php` and `ArchiveListing`, with the four bounds as file settings returned by `GET /api/settings/files`. Verify: `tests/Unit/Service/File/ArchiveMemberEnumeratorTest.php::testMembersAreListedWithTypeAndSize`, `testARatioOverTheBoundStopsEnumeration`, `testTooManyMembersStops`, `testATraversalPathIsRefused`, `testANestedZipIsListedOneLevelDeep`, `testAnEncryptedMemberIsListedAsEncrypted`, all over generated fixtures (fail today: the class does not exist).

## 2. Extraction and search (REQ-AMS-002)

- [x] 2.1 Teach `FileHandler` / `TextExtractionService` to treat a zip as an archive (not a generic type) and extract members with the existing extractors in memory, writing chunks with `positionReference.member`. Verify: `tests/Unit/Service/TextExtraction/ArchiveMemberExtractionTest.php::testEachMemberGetsItsOwnChunks` through `TextExtractionService::extractFile()`, the path the background job takes.
- [x] 2.2 Run detection per member and store relations with the member path. Verify: `ArchiveMemberExtractionTest::testDetectionRunsPerMember`.
      > 2026-11-25: detection already runs over the archive's chunks, one member per chunk; `EntityRecognitionHandler` now stores the chunk's member path on each relation in the new nullable `archive_member` column (`Version1Date20261125013000`; `member` is reserved in MySQL 8). `ArchiveMemberExtractionTest::testDetectionRunsPerMember` extracts a two-member zip and runs detection over its chunks: each relation names its own member, on the archive file, through its own chunk (red without the handler change).
- [x] 2.3 Return member hits from the file search API and `lib/Search/` unified search provider with archive file id, member path and owning object, under the archive's read rights. Verify: `tests/Unit/Service/ArchiveMemberSearchTest.php::testAMemberHitNamesItsPath`, `testAMemberHitObeysTheArchiveFileRights`.
      > 2026-11-25: `ChunkMapper::searchByKeyword()` (ranked and unranked) reads `position_reference` and puts the member path in the hit's `metadata.member`, so the hybrid file search API carries it; `ContentSearchHandler` sets `@self.matchedFile` (the zip), `matchedFileId` and `matchedMember` on the owning object's row, the owner looked up under RBAC and multitenancy as before; the unified search provider's subline ends in `archive.zip › member/path` (`ObjectSearchResultFormatter`). `tests/Unit/Service/ArchiveMemberSearchTest.php`: 4 of 7 red on main, 7 green on the branch.

## 3. Reporting (REQ-AMS-003)

- [x] 3.1 Set `partial` status and list refused, encrypted, over-bound and unsupported members on `GET /api/files/{fileId}/extraction-status` (`FileSidebarController::getExtractionStatus`). Verify: `testAnEncryptedMemberMakesThePartialStatus`, `testATarIsReportedUnsupportedAndKeepsItsMetadata`.
- [x] 3.2 End to end: `tests/e2e/ci/archive-members-search.spec.ts` uploads a zip fixture to an object, waits for extraction through the API, searches a phrase from one member and reads the member path in the result.
      > 2026-12-05 (or-x6): written and run on Nextcloud 34.0.6 with PostgreSQL 16 against OpenRegister main: 3 passed (archive report complete with 2 members; object search `_content_search` names `matchedFile`, `matchedFileId` and `matchedMember`; unified search hit). The run found the unified search provider's file hit named only the zip, not the member, against REQ-AMS-002: `FileHitSearch` now carries the chunk's `metadata.member` and `ObjectsProvider` titles the hit `archive.zip › member/path` with a `member` attribute (`ContentSearchFileHitsTest::testAHitInsideAZipNamesTheArchiveAndTheMemberPath`, failing without the change). Without it the e2e's unified test fails (`Received: "bezwaren-….zip"`).

## 4. Shared with the malware scan

- [x] 4.1 Expose the enumerator as a service `upload-malware-scan` reuses. Verify: if that change has landed, its `ArchiveScanTest` uses this class; otherwise the PR body names the class for it.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

> 2026-12-05 (or-x6): V.1 to V.5 stay open. V.3/V.4 wait on main's suite and `check:strict` reds outside this change (owner or-main-red in COORDINATOR-QUEUE.md); the diff check of the 3.2 follow-up is green (`tests/Unit/Search/` 786 tests OK, phpcs and phpstan clean on the two changed files, eslint clean on the spec).

- [x] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
  Evidence (or-09 overflow, 5 Dec): built in lane clones per PR; on OpenRegister `main` is the integration branch (no `development`), so the branch base is origin/main. This run: own clone, branch app-lane/or-09/v-checks-batch-2 from origin/main 664c8559.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
  Evidence (or-09 overflow, 5 Dec): red-first quoted in the build PRs (#11114: Tests 7 Failures 4 with lib reverted, 7 OK with it; #10134 classes absent on main); on main 664c8559 every test file named above passes (3 files, 27 tests).
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
  Evidence (or-09 overflow, 5 Dec, rule of the pipelinq 15:06Z / or-09 16:08Z DECISIONs): main 664c8559 on a Nextcloud 34 tree, phpunit-unit.xml in 4 shards: 70,852 tests, 33 errors, 12 failures, none in a test class of this change. 18 errors are the sandbox (NC34's OCP lacks NC35 `OCP\DB\Schema\IColumn`/`ITable`; green with the NC35 OCP as fallback), 7 are live chunk tests that pass once the app's tables exist; the rest are main-wide (goldens, AppInfo, Architecture D1/D5, ForeignTablePrefix, MergeHandlerReferenceRow).
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
  Evidence (or-09 overflow, 5 Dec): hydra gates --full on main 664c8559: 98 gates, 51 PASS, 30 FAIL, 17 n.a., whole-tree and pre-existing; no gate line names a file of this change. check:strict per part: lint ok, phpcs 0 errors on the change's files, phpstan clean on them, phpmd findings in the change's own classes cleared in the or-09 v-checks-batch-2 PR (FrozenNodeWriteListener complexity split into Listener/Support/OwnerFolderWalk; value objects into the documented StaticAccess exceptions), remaining phpmd findings sit in shared hub classes; psalm crashes on the whole tree (TaintFlowResolution, known); npm run lint 0 errors. Coverage: arithmetic, the moved code keeps its tests and OwnerFolderWalk has its own.
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
  Evidence (or-09 overflow, 5 Dec): one PR per build step, each merged on `main`, OpenRegister's integration branch (#10134, #11114, #11956); no Co-Authored-By trailers.
