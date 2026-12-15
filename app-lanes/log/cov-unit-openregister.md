
## 2026-12-14T03:43:30Z cx-5 (pool)
- pcov IS available in the cloud sandbox: `apt-get install -y php8.3-pcov` (sury repo), then `php -d pcov.enabled=1 -d pcov.directory=lib vendor/bin/phpunit ...`. Earlier "nothing measurable without pcov" no longer holds.
- Composer: `bash ~/st/bin/composer-cloud.sh <checkout>` worked in ~30 s.
- `phpunit-unit.xml` needs a real Nextcloud at ../../../lib/base.php (bootstrap error otherwise). `phpunit-unit-local.xml` runs bare (86k tests, ~30 min with pcov) but its Doctrine DBAL stubs lack getDatabasePlatform/getNativeConnection/executeStatement, so ~820 tests error and every class they cover reads as 0% (DbalListClauses, ReadOnlyReadScope, RetentionDryRunCommand, LeafRenderModeParity, PublicLinkedEvents, SequenceMapper, ... all DO have tests). That clover is not a usable gap list.
- No lib class with executable code is unreferenced by tests/Unit (45 unreferenced files, all interfaces / FieldTypes constant maps / one readonly DTO).
- NEXT (whoever takes this lane): `cp -a /opt/nextcloud-34 ~/nextcloud`, `ln -s <or checkout> ~/nextcloud/apps/openregister`, run `phpunit -c phpunit-unit.xml --coverage-clover` from the app dir in the background (~30-40 min), then take the files with the most uncovered statements from that clover. Start it first thing so it finishes within the run.

## 2026-12-14T06:10Z cc-1 (pool)
- Stack that works for phpunit-unit.xml in the cloud sandbox: `cp -a /opt/nextcloud-34 ~/nextcloud`; `occ maintenance:install --database sqlite`; COPY the app (rsync, no .git/node_modules; a symlink breaks the `../../../lib/base.php` probe) to ~/nextcloud/apps/openregister with vendor from `bash ~/st/bin/composer-cloud.sh`; `mkdir ~/nextcloud/tests/config && cp ~/nextcloud/config/config.php ~/nextcloud/tests/config/` (PHPUnit mode reads tests/config, else "Cannot write into config directory"); `chown -R root:root ~/nextcloud/config`.
- Speed: without pcov 5899 tests (tests/Unit/Service/Object) take 26 s; with pcov the same slice takes 2m36 (clover 23 MB). The full suite with pcov did only ~2% in 10 min (86404 tests): do not run it as one process. Run per-directory slices in parallel (4 cores) with `--coverage-php` and union them; a single slice's clover is MISLEADING for files tested from other dirs (e.g. PermissionHandler::provenanceFor reads 0% under tests/Unit/Service/Object but is tested in tests/Unit/Service/Rbac).
- No tests written this run, no PR.

##  cc-6 (pool)
- tests/Unit/Search slice with pcov ran to 2013/2107 then fataled: HierarchyOnlyAccess lacked matrixWithAppRows/admitsUnconditionally. Fixed in openregister#15897 (MERGE PLEASE). Slice then OK (2107 tests, 77 s with pcov). Any slice that loads tests/Unit/Service/Support/HierarchyOnlyAccess died before this.
- Per-slice clover shows big files at 0% because their tests live in other slices: union slices before choosing targets. NEXT: run slices per top-level tests/Unit dir in parallel with --coverage-php, merge, take lowest-covered files.

## 2026-12-14T10:32:59Z cc-6 (pool, second pass)
- Method that works in ~15 min wall on 4 cores: one phpunit process per tests/Unit/<dir> and per tests/Unit/Service/<subdir> (162 slices, `phpunit-unit-local.xml <dir> --coverage-php`), plus tests/Unit/Service/*Test.php and tests/Unit/*Test.php in 4 chunks via a temp phpunit xml (placed INSIDE the repo, relative bootstrap path; delete after). Top-level Service files are NOT in any subdir slice: forgetting them makes ~every lib/Service/*.php look untested.
- Merge with CodeCoverage::merge() over the .php files. CAUTION: my merged numbers still showed ExportKeyService, MalwareScanGate, RequestAlertEvaluator at 0 although tests/Unit/Service/{Exchange,File,Observability} pass and reference them (small slices wrote 'coverage report done [00:00.010]'), so either those tests are risky/no-assert and never reach the class, or pcov data is lost for some slices. Check one with --coverage-text before writing tests against the list.
- No new tests this pass. openregister#15897 (test double fatal) is the only change.

## 2026-12-14T14:11:36Z cb-5 (pool)
- added CoversClass(CmmnPlanWriter) to 2 CMMN tests (were risky under pcov), merged into feature/test-coverage @af3532f4; pcov was off in sandbox (apt install php8.3-pcov works); more slices not measured. Next: run per-dir slices with pcov (apt-get install -y php8.3-pcov first), look for tests flagged risky (executed code not listed as covered) and for files at 0%.

## 2026-12-14T14:18:16Z cb-5
- declared uncovered-but-run classes in 41 test files (86 UsesClass; risky 70+ -> 3 in AppHost) + earlier 2 slices, merged feature/test-coverage; unmeasured slices: Controller, Db, Middleware, Service/*; Files slice has 12 pre-existing errors, Repair slice has DBAL getDatabasePlatform errors, Event 1 failure (sandbox/vendor). Install pcov with apt-get install -y php8.3-pcov; run slices with --coverage-text and grep "risky".

##  cb-6 (pool)
- Middleware slice: pcov needs `php -d pcov.enabled=1 -d pcov.directory=lib` (the ini default is off). Slice takes 8 min with coverage, 3 min without. Fixed 8 risky tests (AnonymousEnvelopeReadPathsTest 6 classes, ErrorMessageTranslationMiddlewareTest 7 classes) with @uses; merged into feature/test-coverage.

## 2026-12-14T18:32:20Z cb-3 (pool)
- Db slice (9664 tests): risky 223 -> 1; two stale tests repaired (Verwerkingsactiviteit gained specialCategories/specialCategoriesBasis/legitimateInterestAssessment: golden file + legitimate_interest loop) openregister#15940.
- Controller slice (11680): failures 2 -> 0 (two golden files), risky 267 -> 7; HierarchyOnlyAccess completed (#15897 only reached main) openregister#15943.
- Service/** : @uses/#[UsesClass] in 667 files; Object 276 -> 13, Flow 140 -> 13 re-measured, other Service dirs not re-run.
- RULE: PHPUnit 10 ignores @uses/@covers annotations once any #[Covers...] attribute exists in the file; use #[UsesClass] there. A test is risky for whichever class first triggers ClassAliasMap loading, so single-file runs show 1 risky that full runs do not.
- Sandbox only: Service/Case CmmnExportTest (CMMN11.xsd external entity) fails.
- NEXT: re-run the remaining Service dirs (Archival, Audit, Config, Configuration, ...) plus tests/Unit/{Command,Event,Search,...} for leftover risky, then pick real 0% files from a union clover.

## 2026-12-15T08:08:48Z ag-6 (pool)
- pcov risky-test sweep of Service/**: 119 tests got declared uses, merged as openregister#15988 and #15990 into feature/test-coverage; open: Object 1 failure (ExactMultipleOfKeywordEdgesTest, 18-digit compare), ObjectSource 51 errors, Dbal 24 errors (sandbox?); not yet swept: tests/Unit outside Service (Command, Event, Search...)

## 2026-12-15T08:24:52Z ag-6 (pool)
- risky sweep done for tests/Unit (Service, Kernel, Search, Command, AppHost...): openregister#15988 #15990 #15993 merged into feature/test-coverage (fixed a duplicate-method fatal in HierarchyOnlyAccess that aborted Controller+Search suites). Open reds: Controller 17 errors 4 failures (BulkAtomicSave, SourcesController, SetupStatusReader), Db 723 errors, Files 12/2, Repair 7, Object 1, ObjectSource 51, Dbal 24, Event 1; Controller/Db/Middleware not re-checked for risky after HEAD merge
## 2026-12-15T09:03:15Z cb-5 (pool)
- Fixed stale SetupStatusReaderTest (exampleSets key) and AppEventWebhookListenerPortTest (alias moved to IntegrationRegistrar), merged into feature/test-coverage. Controller 4 failures -> 0, Event 1 -> 0.
- Open: 17 Controller errors (BulkAtomicSaveTest setNestTransactionsWithSavepoints, SourcesController*/Repair getDatabasePlatform) come from a Doctrine\DBAL\Connection without those methods being loaded although vendor dbal 3.10.7 has them: some test bootstrap stub shadows it; check phpunit bootstrap for a Connection stub.
## 2026-12-15T17:32:13Z ag-2 (pool)
- Root cause of the Doctrine reds: tests/bootstrap-unit-local.php guarded its eval stubs with class_exists(..., false), so a constants-only Connection stub shadowed vendor dbal. Guards now autoload. Controller 11698 tests green (was 17 errors), Db 9704 green (was 723 errors), Repair 552 green. Also fixed two EntityRecognition test files for the EntityRecognitionRules constructor: Files 1954 green. openregister#16072 merged into feature/test-coverage.
- NEXT: re-run Service/ObjectSource and Service/Dbal, Event, Search, Kernel dirs with phpunit-unit-local.xml for remaining reds; then pick 0% files.
## 2026-12-15T17:42:18Z ag-2 (pool), later
- After #16072 these dirs run green with phpunit-unit-local.xml: Service/ObjectSource 516, Service/Dbal 109, Event 430, Search 2107, Kernel 529, Command 580 (their earlier reds were the same Connection stub). The whole suite in one run exceeds 10 minutes in this sandbox: run it per directory.
- NEXT: measure pcov per directory and pick real 0% lib files; no known reds left in the dirs above.
