# Tasks: import-preview-and-conflict-policy

## 1. The mapping

- [x] 1.1 A column mapping authored against a schema, with the first rows shown as mapped. The saved mapping is `migration-mapping-packs`' own; the preview shows every row as mapped, which is the first rows and then some.
- [x] 1.2 A mapping saved under a name and reusable; an unknown property refuses it (`SchemaMappingCheck`, applied when the mapping is bound to a schema).

## 2. The preview

- [x] 2.1 A preview reporting created, updated, skipped and refused with reasons, writing nothing (D-1).
- [x] 2.2 The write applies the preview's decisions; a changed file is refused (D-1).
- [x] 2.3 Both run through `bulk-action-jobs` with progress (D-6). (Done 5 Dec: each queued phase opens a running `bulk-action-jobs` record through the Kernel contract `RunRecordsInterface` (`BulkJobRunRecords`), action `import.preview` or `import.commit`, selection type `file-rows` naming the preview and file; `ImportJobTracker` copies the preview's counters onto it at every progress flush, closes it completed, failed or cancelled with the preview's report, and a cancel asked in the operations console stops the import at its next flush (`ImportCancelledException`). The bulk executor never walks a file-rows job and pause refuses it. Tests: `ImportJobTrackerTest` (7), `BulkJobRunRecordsTest` (2).)

## 3. The conflict policy

- [x] 3.1 `create-only`, `update-only`, `upsert` and `refuse-on-conflict`, with a declared match key (D-2).
- [x] 3.2 A row matching more than one object is refused, naming the candidates, under every policy (D-3).
- [x] 3.3 An import declaring no policy keeps the current upsert behaviour, with a regression test.

## 4. The copy before destruction

- [x] 4.1 A configured location outside the application, written before any destruction (D-4).
  - The archival setting `destructionCopyLocation` (an absolute directory; null writes no copy, as before). `DestructionListRun::destroyObject()` has `DestructionCopyWriter` write `<location>/<list uuid>/<object uuid>.json` (the object, its register and schema) before the object is marked, audited or deleted. This is the archival destruction-list path; a GDPR erasure is not copied, since keeping a copy would undo the erasure.
- [x] 4.2 The recorded destruction names the copy.
  - The `archival.destroyed` audit entry's context carries `copy`, the path written.
- [x] 4.3 A destruction whose copy fails does not run, and the failure names the location.
  - The writer throws naming the location; the entry counts under `skippedErrors` and the object stays as it was (`DestructionListRunBehaviourTest::testNoCopyNoDestruction`, `DestructionCopyWriterTest`).

## 5. Instance serialisation

- [x] 5.1 Serialise registers, schemas, objects, files and configuration as a portable set (D-5). PARTIAL: `InstanceSetSerialiser::serialise()` writes registers with their schemas and objects (each through the existing configuration export, `ExportHandler::exportConfig(includeObjects: true)`, so only what the caller may read) and the app configuration (`InstanceAppConfigReader`) as one set, `format: openregister-instance-set`, `version: 1`, with a per-register outcome (`exported` with its object count, or `failed` with the error while the rest still serialise). Files are not in the set yet, and the set is not yet produced as a background job or reachable from an endpoint; both come with 5.2. (Done 5 Dec: files now travel in the set: `InstanceFileCollector` reads each exported object's files, base64, under `files.<register>.<object uuid>`, with a per-file outcome in `fileOutcome` (a file over 25 MB is skipped and named, an unreadable folder is failed and named). The set is produced as a bulk job, `POST /api/instance-sets` (`instanceSet#serialise`, admin only) queues `InstanceSetRunner`, which runs as the starting administrator and writes the set to a file named in the job's report; `GET /api/instance-sets/{id}` downloads it. Tests: `InstanceFileCollectorTest` (2), `InstanceSetJobsTest`, `InstanceSetControllerTest`.)
- [x] 5.2 Load a set into another instance, as a bulk job with a per-row outcome. (Done 5 Dec: `POST /api/instance-sets/load` (`instanceSet#load`, admin only) stages the upload and queues an `instance.load` bulk job; `InstanceSetLoader` refuses anything that is not format `openregister-instance-set` version 1, loads every register through the configuration import on a configuration of its own, writes the files back to their objects, sets only configuration keys this instance does not set yet, and reports one row per register, schema, object, file and key (`loaded`, `skipped`, `failed` with the error) plus a `needs-secret` row per excluded secret. Progress is flushed after each register; the job's counters and report carry the rows. Tests: `InstanceSetLoaderTest` (8), `InstanceSetJobsTest` (6), `InstanceSetControllerTest` (7).)
- [x] 5.3 Exclude secrets and record the exclusion in the set.
  - `InstanceSecretFilter` leaves out every entry whose key names a secret (password, token, API key, client secret, private key, credential, authorization) from the register, every export section and the objects; schema definitions are kept whole, since a property named `password` is a field and not a credential. `InstanceAppConfigReader` leaves out every key Nextcloud keeps as sensitive (unreadable counts as sensitive), every secret-named key, and secret entries inside a JSON object value. The set always carries `secrets: {excluded: true, paths: [...], note}`, the paths naming each left-out entry and never its value, so an absent credential is not read as there having been none.

## 6. Tests

- [x] 6.1 `tests/e2e/ci/import-preview.spec.ts`: map a file, preview it, see the counts, run it, see the rows.
- [x] 6.2 Unit tests: the four policies, the double match refusal, the changed-file refusal, the failed copy, the secret exclusion. PARTIAL: the policies, the double match and the changed file are covered; the failed copy is now covered (`DestructionCopyWriterTest`, `DestructionListRunBehaviourTest::testNoCopyNoDestruction`); the secret exclusion is covered by `InstanceSetSerialiserTest::testAnInstanceWithCredentialsIsSerialisedWithoutThemAndSaysSo`, `InstanceSecretFilterTest` and `InstanceAppConfigReaderTest`. The load (5.2) is covered by `InstanceSetLoaderTest` and `InstanceSetJobsTest`. (Done 5 Dec.)
- [x] 6.3 `openspec validate import-preview-and-conflict-policy --strict`.

## 7. Hand over

- [ ] 7.1 Hand the preview and the policy to integriq's `migration-source-adapters` (integriq#2001) as the target its source adapters write into, with candidate ids C-configuration-16, C-configuration-88, C-configuration-95, C-integrations-22 and C-integrations-50.
- [ ] 7.2 Tell the filinq lane that the copy before destruction is what a vernietiging record points at.

## 8. A whole base in one step (REQ-IPC-006, row x-import-product)

- [x] 8.1 `lib/Service/Import/BaseSetReader.php`: read a base export archive into a neutral set of tables, columns, column types and link columns, with one reader per format (`AirtableBaseReader`, `BaserowBaseReader`, `NocoDbBaseReader`) behind a `BaseSetReaderInterface` that integriq's source adapters can also produce. Unit test each reader with a small fixture archive under `tests/Fixtures/import/`. PARTIAL: `BaseSet` (with `BaseTable`, `BaseColumn`), `BaseSetReaderInterface`, the `BaseSetReader` that picks a reader by format, and `BaserowBaseReader` (zip or JSON of Baserow's serialised database export, cells converted by `BaserowCells`) are in, tested against `tests/Fixtures/import/baserow-projecten-taken.json`. (Done 5 Dec: `AirtableBaseReader` and `NocoDbBaseReader`, sharing `BaseExportDocuments` for zip or JSON. Neither product has a one-file base download, so each reads the documented API shape a script or source adapter writes: Airtable's meta API tables with `fields` and `options.linkedTableId`, each with its records keyed by field name; NocoDB's v2 meta tables with `columns` (`uidt`, `pk`, `pv`, `colOptions`), each with its records keyed by column title. Computed and system columns and NocoDB's inverse has-many side are left out. `BaseSetReader` offers baserow, airtable and nocodb. Fixtures `tests/Fixtures/import/airtable-projecten-taken.json` and `nocodb-projecten-taken.json`; tests `OtherProductBaseReadersTest` (12: two tables with typed columns and one link, two schemas and one relation with the dangling link named, zip equals JSON, a foreign export refused).)
- [x] 8.2 `lib/Service/Import/BaseSchemaProposer.php`: turn a set into a proposed register, one schema per table and a relation per link column, reusing the column type detection of the existing import; a link to a row outside the set becomes a per-row outcome, never a failure. Unit test: the two-table fixture gives two schemas and one relation; a dangling link is reported.
- [x] 8.3 Extend `lib/Controller/ImportPreviewController.php` and `lib/BackgroundJob/ImportPreviewRunner.php`: a base upload creates the proposal, the confirmed proposal saves the register and schemas, then runs one preview per table in dependency order and resolves links after all tables are written; routes `importPreview#proposeBase` and `importPreview#confirmBase` in `appinfo/routes.php` with `#[NoAdminRequired]` plus a register create check.
  - partial (24 Nov): the proposal half. `POST /api/import-previews/base` (`importPreview#proposeBase`, `#[NoAdminRequired]`, administrators only because confirming creates a register, the same check as `RegistersController::create()`) reads the uploaded export through `BaseImportPlanner` and answers the plan without writing anything: the proposal of 8.2, each table's row count, and the load order (a table after the tables it links to; tables whose links form a cycle keep export order and are listed in `deferredLinks`, a self link is no cycle). Unknown format or unreadable file is 400 naming the readable formats. Tests: `BaseImportPlannerTest` (4, over the two-table fixture), `ImportPreviewProposeBaseTest` (3, the admin gate mutation-checked). Done 5 Dec, the confirmation half: `POST /api/import-previews/base/confirm` (`importPreview#confirmBase`, `#[NoAdminRequired]`, administrators only like `proposeBase`) takes the export again, the policy and the administrator's changes to the proposal (`register` and per-table `schemas` title and slug), checks it reads, stages it and queues one `import.base` bulk job on `ImportPreviewRunner` (new phase `base`, run as the confirming administrator). `BaseImportRun` writes the register and schemas through the configuration import, each schema with a `sourceRowId` property, then previews and commits each table in dependency order under the chosen policy matched on `sourceRowId`; a link is written as the uuid its target row became, and a link into a later table (a cycle) or into its own table is written by a second upserting pass after every table is in. The job's report carries the register, the schema ids, the per-table outcome and the dangling links. Tests: `BaseImportRunTest` (8), `ImportPreviewConfirmBaseTest` (4).
- [ ] 8.4 Import screen: add a "Whole base" option to `src/modals/register/ImportRegister.vue` that uploads the archive, shows the proposed schemas and relations for confirmation and then the per-table outcome; `tests/e2e/ci/import-base.spec.ts` imports the two-table fixture.
- [ ] 8.5 Hand the `BaseSetReaderInterface` set shape to integriq's `migration-source-adapters` (integriq#2001) so a running installation read by an adapter lands on the same path.

## Where this stopped

Size L, so the first PR ships a capability that stands on its own: the
mapping bound to a schema, the preview, the four policies, the refusal record
and their tests. Sections 4 (the copy before destruction) and 5 (the instance
serialisation) are untouched and keep their own requirements in the delta;
they continue on a second branch, as does task 2.3.
