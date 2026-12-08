# F5-nov-hotfixes-release

The 26 stable2.1 commits of this family, checked against `origin/main` at `8cf75fd98` (2026-12-07).

**Counts:** 14 present · 5 ported (in 3 PRs) · 7 obsolete · 0 undecided.
**Beta PRs:** 2 present · 1 obsolete (superseded) · 1 undecided.

Forward-port PRs:

- #13977 Seed flow-run trigger subjects one page at a time (no OOM on large flow_runs)
- #13979 Check the strict base64 decode before re-encoding it in FilePropertyHandler
- #13981 Keep psalm green on Twig 3.31, which marks SandboxExtension internal

Common verification note: `python3 tools/sig/modularity_check.py --check` is **red on main itself** (`lib/Db/Register/RegisterSchemaIds.php` newly exposed to another area, `lib/Db/Schema/PropertySourceConfigShape.php` new in Kernel), with or without these PRs. It is reported here, not fixed. CI on main also cannot run its PHP quality jobs at the moment: `composer install` fails because the locked vimeo/psalm 7.16.0 requires `php-64bit ~8.3.16`, while `config.platform` says 8.3.

## Commits

| commit | decision | proof or PR |
| --- | --- | --- |
| 2f58ab2404 | present | Backfill pages on what the query returned. `lib/Db/MagicMapper/MagicSlugBackfill.php:117` logs the skipped row; `lib/Service/Object/ObjectSlugBackfillService.php:185-189` pages on `fetched`/`lastId`. Test: `tests/Unit/Service/Object/ObjectSlugBackfillServiceTest.php:472` (a full page with one unconvertible row still reads page two). |
| 0efcea5f40 | present | phpmd-only. The `ExcessivePublicCount` suppression is at `lib/Db/AuditTrailMapper.php:105`. The closures moved into `lib/Db/MagicMapper/MagicSlugTable.php`. The 50-row lookup loop was rewritten as `MagicMapper::fetchRows()` (`lib/Db/MagicMapper.php:4973`). |
| 0e14f04b3d | present | id/uuid-over-slug precedence and the 409 routes are in `openspec/specs/object-lifecycle/spec.md` (scenario "A numeric slug does not mask the object with that id"), `docs/technical/schemas.md:72` and `CHANGELOG.md:42`. |
| 508c1a9578 | obsolete | phpmd/phpcs refactor of the stable layout. `ImportHandler`'s `$managed` split is already at `lib/Service/Configuration/ImportHandler.php:5609`, and `encodeChanges()` is at `lib/Service/Object/ObjectSlugBackfillLedger.php:188`. `ObjectSlugPlanOrder` and `ObjectSlugReslugWalk` do not exist on main (superseded by main's backfill design), so the rest has no target. |
| b75d0ea231 | present | The docblock sits above `testAnAdministratorKeepsTheStoredHistory` in `tests/Unit/Controller/AuditTrailObjectApiLogsTest.php:190-195` (the test moved there on main). |
| d4e7df2d61 | obsolete | Release chore: a stable2.1 `info.xml` version bump. main versions on its own line (`2.2.0-dev.72`). |
| 93ec6119e8 | obsolete | Release chore: `2.1.42-beta` version commit. |
| 9db5d003de | obsolete | Release chore: `2.1.46-beta` version commit. |
| 1c601d1a64 | present | Security: a streaming bulk save is refused for non-admins at `lib/Controller/BulkController.php:604-611` (`manageGate()->callerIsAdministrator()`), the only controller path into `saveObjectsStreaming()`. That is main's original cc71a93fec, of which this commit was the backport. Test: `tests/Unit/Controller/BulkControllerStreamTest.php`. |
| 0509f8d13c | obsolete | phpstan/psalm baseline entries for phpseclib, written while phpseclib was optional and not installed in CI. On main `phpseclib/phpseclib ^4.0.3` is in `require` (`composer.json:126`), so `SftpTransport::assertHostKey()` (`lib/Service/Edepot/Transport/SftpTransport.php:218`) analyses without a baseline. |
| 85f58313f4 | present | main already runs the main branch model on `stable*`: `release.yml` (beta/rc/stable dispatch, "stable from stableX.Y only"), and `stable*` triggers in `branch-protection.yml:5`, `code-quality.yml:44,66`, `richdocuments-contract.yml:34,36` and `spec-validation.yml:18,20`. `merge-hygiene.yml:98` falls back to `main`, and `sync-to-beta.yml` is gone. |
| 4ecb2ae71b | obsolete | Release chore: version 2.1.47. |
| d6b61426cd | obsolete | Release chore: version `2.1.47-beta.0`, plus a correction to a `code-quality.yml` comment ("a push to one carries the same default-branch jobs") that main does not have; main's comment there is different. |
| bb19b4597b | ported | #13977. `SeedFlowRunTriggerSubject::everyRun()` on main still `array_merge()`d every page. It is now a generator; the new test `testAPageIsSeededBeforeTheNextIsRead` fails on main. |
| 97005ce18f | ported | UpdateFileHandler half present: `lib/Service/File/UpdateFileHandler.php:687-688`, test `UpdateFileHandlerTest::testUpdateWritesRawContentAsGiven`. FilePropertyHandler half ported in #13979 (`looksLikeFile()` still round-tripped `base64_encode(base64_decode(.., true))`). |
| 3b97a5f286 | present | Backport of main's #10864. `lib/Db/CatalogueScope.php`, `lib/Db/MagicMapper/MagicJsonColumnNarrower.php`, `lib/Repair/NarrowMagicJsonColumns.php` and `lib/Command/NarrowMagicJsonColumnsCommand.php` are present, plus the MariaDB JSON storage in `lib/Db/MagicMapper/MagicColumnSql.php:56`. Tests: `tests/Unit/Db/CatalogueScopeTest.php`, `CatalogueQueryScopeTest.php`, `MagicMapper/MagicColumnSqlTypesTest.php`. |
| 835387bd60 | present | Backport of #10864: `lib/Migration/TargetedMigrationStep.php`, `TargetedSchema.php`, `TargetedSchemaChange.php`. |
| b77b60a916 | present | Backport of #10864: `lib/Service/Configuration/FirstPassWrites.php` and `TraceArguments.php`. Tests: `FirstPassWritesTest`, `TraceArgumentsTest`, `ImportHandlerSecondPassTest`. |
| 3cc475116e | present | `docs/technical/upgrade-performance.md` is on main with the same sections (71 vs 73 lines, wording updated on main). |
| 6136774c87 | present | Comment wording on the UpdateFileHandler guard. main's `decodedBase64()` docblock (`lib/Service/File/UpdateFileHandler.php:671-676`) says the same, and the line passes phpcs. |
| eafa4daad7 | ported | #13979 carries the corrected comment on `FilePropertyHandler::looksLikeFile()`. |
| a257dd3655 | ported | #13979 carries the two FilePropertyHandler tests. Both UpdateFileHandler tests are present on main (`testUpdateWritesRawContentAsGiven`, `testUpdateWritesWhenUpdateable` with base64 content). |
| cc84ba27ef | present | `#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]` on `create`, `save` and `createMultipart` at `lib/Files/Controller/FilesController.php:1277,1500,1606`. Test: `tests/Unit/Files/Controller/FileAddingPostureTest.php`. |
| beb1ef8b7e | present | `composer.lock` on main: web-token/jwt-library 4.3.0, spomky-labs/pki-framework 1.6.3, twig/twig v3.31.1 (all at or past the stable fix). |
| 57a4eda474 | present | REQ-FARL-001 is at `openspec/specs/file-actions/spec.md:1089`, and `FileAddingPostureTest` pins it. |
| 9d071923d1 | ported | #13981. Psalm on main reports InternalClass and InternalMethod at all three `new SandboxExtension` sites (twig 3.31.1 locked); none after the PR. |

## Open beta PRs

| PR | decision | proof or reason |
| --- | --- | --- |
| #9988 docs/sig pages on beta | present | `docs/sig/_category_.json`, `maintainability.md` and `security.md` on main are byte-identical to the PR head. `index.md` on main has one added line. The PR only copied main's pages onto beta. |
| #11109 fail closed on an authorization match naming no real column | present (different design) | main never builds SQL for a `match` key the schema does not declare. `RuleColumns::admits()` (`lib/Service/Rbac/RuleColumns.php`) gates every list path, compiling to the fail-closed `1 = 0` for an allow and an empty list for a deny: `MagicRbacHandler.php:808,1463,1659,2785`, `RbacQueryMatch.php:94`, `TokenCeiling.php:91`. Spec: `openspec/specs/row-field-level-security/spec.md` "A rule's `match` key reaches SQL only as a known column of the table". Tests: `tests/Unit/Db/MagicMapper/RuleKeysFailClosedTest.php`. The live 500 (English rule key on a Dutch-declared table) cannot occur. A declared property missing from one register's table is main's column-drift handling (`MagicColumnDriftInterface`, `MagicColumnAdder`), not this PR's per-request schema introspection. |
| #10600 RBAC rules resolve Dutch/English property synonyms | obsolete (superseded) | The same main requirement says a `match` key MUST reach SQL only as a column resolved from the schema's declared properties, and any other key MUST compile to `1 = 0`. A hard-coded synonym table (`publicationDate` → `publicatiedatum`, …) contradicts it. On main, such a rule is refused at save (`RuleColumns::refusesAtSave()`), and stored ones are listed by `UnknownRuleKeyFindings` / `occ openregister:rbac:unknown-metadata-conditions`. The fix for the affected Woo schemas is to correct the rule key, not to port this. |
| #11362 Flow export/import in the JSON config bundle | **undecided** | Not on main: `ExportHandler`/`ImportHandler` carry no `components.flows`, and `Configuration` has no flows field. main moves flows through a different route, `FlowShareableConfigType` (`lib/Service/Config/Types/FlowShareableConfigType.php`, federated-config seam: org-scoped `serialise()`, `deserialise()` installs disabled and owned by the installer). `ConfigSetShareableConfigType`'s docblock claims a config set includes flows, but the export it wraps does not. Porting #11362 means 2,210 lines (a 724-line `ImportHandler` change against main's restructured importer, a migration and 1,036 lines of tests) plus the 17-finding review history of #7749. That is a feature decision for main (the bundle route, or the federated route only), above this lane's PR size. Left for a person to decide. |
