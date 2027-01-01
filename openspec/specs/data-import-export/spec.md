---
status: in-progress
---

# Data Import and Export

## Purpose

Document and extend OpenRegister's existing import/export infrastructure. The core pipeline is already implemented: ImportService with SaveObjects' internal chunked processing for bulk ingest, ExportService/ExportHandler for CSV/JSON/XML output, and Configuration/ImportHandler for register template loading. This spec validates the existing implementation and defines extensions for additional formats, progress tracking, and schema validation. The existing pipeline already handles CSV and Excel import via PhpSpreadsheet, CSV and Excel export with RBAC-aware header generation and relation name resolution, configuration import/export in OpenAPI 3.0.0 format, bulk operations via SaveObjects with BulkRelationHandler and BulkValidationHandler, deduplication efficiency reporting, multi-sheet Excel import, two-pass UUID-to-name resolution, and property-level RBAC enforcement on export columns. This spec extends that foundation with JSON/XML/ODS format support, interactive column mapping, progress tracking UI, downloadable error reports, import templates, streaming for large datasets, scheduled imports, and i18n for headers and templates.

**Source**: Gap identified in cross-platform analysis; Baserow implements CSV export (core) and JSON/Excel export (premium) with view-scoped filtering; NocoDB implements Airtable/CSV/Excel import with async job processing and bulk API operations. Both competitors gate advanced export formats behind paid tiers -- OpenRegister should offer all formats in the open-source core.

## Relationship to Existing Implementation
This spec primarily validates and extends an already-functional import/export system:

- **CSV/Excel import (fully implemented)**: `ImportService` with `importFromCsv()` and `importFromExcel()` using PhpSpreadsheet, with ReactPHP optimization and configurable chunk sizes.
- **CSV/Excel export (fully implemented)**: `ExportService` with `exportToCsv()` and `exportToExcel()`, RBAC-aware header generation via `PropertyRbacHandler`, relation name resolution via two-pass `resolveUuidNameMap()`, admin-only `@self.*` metadata columns, and multi-tenancy support.
- **Bulk operations (fully implemented)**: `SaveObjects` with internal chunked processing (`processObjectsChunk()`, 60-70% fewer DB calls, 2-3x faster), `BulkRelationHandler` for inverse relations, `BulkValidationHandler` for schema analysis caching.
- **Configuration portability (fully implemented)**: `Configuration/ImportHandler` and `Configuration/ExportHandler` for OpenAPI 3.0.0 format with slug-based references, workflow deployment, and idempotent re-import.
- **Deduplication (fully implemented)**: Import summaries include `created`, `updated`, `unchanged`, `errors` counts with deduplication efficiency reporting.
- **Multi-sheet Excel (fully implemented)**: `processMultiSchemaSpreadsheetAsync()` matches sheet titles to schema slugs.
- **RBAC on export (fully implemented)**: `PropertyRbacHandler::canReadProperty()` controls column visibility, admin check gates `@self.*` columns.
- **SOLR warmup (fully implemented)**: `ImportService::scheduleSmartSolrWarmup()` via `IJobList` after import.
- **What this spec adds**: JSON/XML/ODS/JSONL format support, interactive column mapping UI, progress tracking with polling endpoint, downloadable error report CSV, import template generation, column selection for exports, streaming for 10k+ rows, scheduled/recurring imports, i18n for headers, and import rollback on critical failure.

## Requirements

### Requirement: The system MUST support import from CSV, Excel, JSON, and XML formats

Users MUST be able to upload files in CSV, XLSX, JSON, or XML format. The `ImportService` SHALL detect the file type from the extension and delegate to the appropriate reader. CSV import SHALL use `PhpOffice\PhpSpreadsheet\Reader\Csv`, Excel import SHALL use `PhpOffice\PhpSpreadsheet\Reader\Xlsx`, JSON import SHALL parse the file as a JSON array of objects, and XML import SHALL parse each child element of the root as an object record.

#### Scenario: Import a CSV file with auto-detected schema
- **GIVEN** register `meldingen-register` has a single schema `meldingen`
- **AND** a CSV file `import.csv` with headers: titel, omschrijving, status, locatie
- **WHEN** the user uploads `import.csv` via `POST /api/objects/{register}/import` without specifying a schema
- **THEN** the `ExportHandler::import()` method SHALL auto-select the first schema from the register
- **AND** `ImportService::importFromCsv()` SHALL process the file using `PhpSpreadsheet\Reader\Csv`
- **AND** the response MUST include a summary with `found`, `created`, `updated`, `unchanged`, and `errors` counts

#### Scenario: Import a multi-sheet Excel file with per-sheet schema mapping
- **GIVEN** register `gemeente-register` has schemas `personen` and `adressen`
- **AND** an Excel file `data.xlsx` has two sheets named `personen` and `adressen`
- **WHEN** the user uploads `data.xlsx` without specifying a schema
- **THEN** `ImportService::importFromExcel()` SHALL call `processMultiSchemaSpreadsheetAsync()` to match each sheet title to its corresponding schema slug
- **AND** the response MUST include separate summaries keyed by sheet title

#### Scenario: Import a JSON array of objects
- **GIVEN** schema `producten` with properties: naam, prijs, categorie
- **AND** a file `producten.json` containing `[{"naam": "Widget A", "prijs": 12.50, "categorie": "onderdelen"}, ...]`
- **WHEN** the user uploads `producten.json` via the import endpoint
- **THEN** the system SHALL parse the JSON array and create one object per array element
- **AND** each object SHALL be validated against the `producten` schema properties

#### Scenario: Import an XML file
- **GIVEN** schema `besluiten` with properties: titel, datum, status
- **AND** a file `besluiten.xml` with root element `<besluiten>` containing `<besluit>` child elements
- **WHEN** the user uploads `besluiten.xml`
- **THEN** the system SHALL parse each `<besluit>` element as a record, mapping child element names to schema property names
- **AND** attributes on child elements MUST be ignored unless a mapping explicitly references them

#### Scenario: Reject unsupported file type
- **GIVEN** a user uploads a file `data.pdf` with extension `.pdf`
- **WHEN** the `ExportHandler::import()` method determines the extension
- **THEN** the system MUST return HTTP 400 with message "Unsupported file type: pdf"
- **AND** no objects SHALL be created

### Requirement: The system MUST support bulk import via API

The bulk import API MUST accept an array of objects in a single request body for programmatic import without file upload. This endpoint SHALL leverage `SaveObjects` (internal chunked processing) for high-performance batch processing with configurable chunk sizes.

#### Scenario: Bulk create objects via API
- **GIVEN** schema `contactmomenten` in register `klantcontact`
- **AND** a JSON request body containing an array of 500 objects
- **WHEN** the client sends `POST /api/objects/{register}/{schema}/bulk` with the array
- **THEN** `SaveObjects` SHALL process the objects in chunks (default chunk size: 5 per `ImportService::DEFAULT_CHUNK_SIZE`)
- **AND** the response MUST include `created`, `updated`, `unchanged`, and `errors` arrays

#### Scenario: Bulk import with validation enabled
- **GIVEN** the request includes query parameter `validation=true`
- **WHEN** the bulk import processes 500 objects
- **THEN** `BulkValidationHandler` SHALL validate each object against the schema definition
- **AND** objects that fail validation MUST appear in the `errors` array with their row index and error details
- **AND** valid objects MUST still be created (partial success)
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ImportServiceDuplicateScenariosTest::testRefusedRowIsReportedWithItsRowAndTheValidRowStillCreated (a refused row is listed in `errors` with its row number and message, and the valid row is still created)

#### Scenario: Bulk import with events disabled for performance
- **GIVEN** the request includes query parameter `events=false`
- **WHEN** 10,000 objects are imported
- **THEN** the system SHALL skip dispatching object lifecycle events (webhooks, audit trail entries)
- **AND** processing time MUST be measurably lower than with events enabled
- **AND** a SOLR warmup job SHALL be scheduled via `IJobList` after import completes
- @e2e exclude behaviour with no screen of its own; covered in part by phpunit:Service\ImportServiceEventsOptionTest::testABulkImportSavesWithLifecycleEventsOffByDefault (an import that does not ask for events hands the bulk save `events: false`) and ::testRequestedEventsReachTheBulkSave (the choice is passed through, not a constant). Not asserted: the timing comparison, and the SOLR warmup job, which the import service does not schedule

### Requirement: Import MUST validate data against schema definitions before insertion

Each row or object MUST be validated against the target schema's property definitions, including required fields, type constraints, enum values, format validators, and custom validation rules. Validation SHALL use the same `ValidateObject` infrastructure as single-object saves.

#### Scenario: Validation errors with partial success
- **GIVEN** schema `meldingen` with required property `titel` and enum property `status` with values [nieuw, in_behandeling, afgehandeld]
- **AND** a CSV with 100 rows where rows 15 and 42 have empty `titel` and row 88 has `status: "ongeldig"`
- **WHEN** the import runs with `validation=true`
- **THEN** 97 valid rows MUST be imported successfully
- **AND** 3 invalid rows MUST be skipped
- **AND** the `errors` array MUST contain entries like: `{"row": 15, "field": "titel", "error": "Required property 'titel' is missing"}`, `{"row": 88, "field": "status", "error": "Value 'ongeldig' is not one of the allowed values: nieuw, in_behandeling, afgehandeld"}`

#### Scenario: Import with validation disabled (fast mode)
- **GIVEN** the request includes `validation=false` (the default per `ImportService`)
- **WHEN** a CSV with 5000 rows is imported
- **THEN** the system SHALL skip schema validation for performance
- **AND** all rows MUST be inserted regardless of data quality
- **AND** the import summary MUST include a `validation` field set to `false` to indicate no validation was performed

#### Scenario: Validate relation references during import
- **GIVEN** schema `taken` has property `toegewezen_aan` with `format: uuid` referencing schema `medewerkers`
- **AND** a CSV row has `toegewezen_aan: "550e8400-e29b-41d4-a716-446655440000"`
- **WHEN** the import processes this row with validation enabled
- **THEN** the system SHALL verify that a `medewerkers` object with that UUID exists
- **AND** if the referenced object does not exist, the row MUST be reported as an error with message "Referenced object not found: 550e8400-e29b-41d4-a716-446655440000"

### Requirement: Import MUST provide detailed error reporting with downloadable error files

When an import completes with errors, the system MUST provide a detailed error report. The error report MUST be available as a downloadable CSV file containing the original row data plus error descriptions.

#### Scenario: Download error report after import
- **GIVEN** an import of 200 rows resulted in 12 validation errors
- **WHEN** the import response is returned
- **THEN** the response MUST include an `errors` array with each error containing: `row` (1-based row index), `field` (property name), `error` (human-readable message), and `data` (the original row data)
- **AND** the response MUST include an `errorReportUrl` pointing to a downloadable CSV

#### Scenario: Error CSV format
- **GIVEN** 3 import errors occurred
- **WHEN** the user downloads the error report CSV
- **THEN** the CSV MUST contain the original column headers plus two additional columns: `_error_field` and `_error_message`
- **AND** each error row MUST contain the original data values alongside the error details
- **AND** the CSV MUST use UTF-8 encoding

#### Scenario: Import with zero errors
- **GIVEN** all 500 rows passed validation
- **WHEN** the import completes
- **THEN** the `errors` array MUST be empty
- **AND** the response MUST NOT include an `errorReportUrl`
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ImportServiceDuplicateScenariosTest::testARunWithoutFailuresHasNoErrorsAndNoErrorReportUrl (a run where every row passes ends with an empty `errors` array and no `errorReportUrl`)

### Requirement: Import MUST support duplicate detection and upsert (idempotent import)

The system MUST detect existing objects based on configurable matching fields (UUID, external ID, or unique schema properties) and offer upsert behavior: update existing objects and create new ones. This makes imports idempotent -- running the same import twice SHALL NOT create duplicate records.

#### Scenario: Detect duplicates by UUID
- **GIVEN** schema `personen` with an `id` column in the CSV containing UUIDs
- **AND** 50 of 200 CSV rows have UUIDs that match existing objects in the register
- **WHEN** the import processes these rows
- **THEN** the 50 matching objects MUST be updated with the CSV data
- **AND** the remaining 150 rows MUST create new objects
- **AND** the summary MUST report `created: 150, updated: 50`

#### Scenario: Detect duplicates by unique schema property
- **GIVEN** schema `medewerkers` with property `personeelsnummer` marked as unique in the schema definition
- **AND** a CSV row has `personeelsnummer: "P12345"` which matches an existing object
- **WHEN** the import processes this row
- **THEN** the existing object MUST be updated with the new CSV data
- **AND** the `updated` array MUST include the object UUID

#### Scenario: Deduplication efficiency reporting
- **GIVEN** an import of 1000 rows where 300 are duplicates
- **WHEN** the import completes
- **THEN** the summary MUST include `deduplication_efficiency` (e.g., "30.0%") as already supported by `ImportService`
- **AND** the summary MUST include separate `created`, `updated`, and `unchanged` counts
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ImportServiceSaveOutcomeGoldenTest::testSaveOutcomeMatchesGolden (the summary carries created, updated and unchanged apart and a deduplication_efficiency percentage, e.g. 'one third unchanged' -> '33.3% operations avoided')

#### Scenario: Skip unchanged duplicates
- **GIVEN** a CSV row matches an existing object by UUID
- **AND** the CSV data is identical to the existing object data
- **WHEN** the import processes this row
- **THEN** the object MUST NOT be updated (no unnecessary write)
- **AND** the row MUST be counted in the `unchanged` array
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ImportServiceDuplicateScenariosTest::testIdenticalRowsAreCountedUnchangedAndNotWritten (rows the save step reports unchanged land in `unchanged` and in neither `created` nor `updated`)

### Requirement: Import MUST support progress tracking for large datasets

For imports exceeding 100 rows, the system MUST provide progress tracking. The UI MUST display a progress indicator showing the current position and percentage. The import MUST run asynchronously without blocking the HTTP request.

#### Scenario: Progress tracking for large CSV import


- **GIVEN** a CSV file with 5000 rows
- **WHEN** the import starts
- **THEN** the API response MUST include an `importJobId` for polling progress
- **AND** polling `GET /api/objects/{register}/import/{jobId}/status` MUST return: `{"status": "processing", "processed": 1500, "total": 5000, "percentage": 30, "errors": 2}`

#### Scenario: Import completion notification


- **GIVEN** an asynchronous import of 10,000 rows completes
- **WHEN** the last chunk is processed
- **THEN** the system MUST send a Nextcloud notification via `INotifier` to the importing user
- **AND** the notification MUST include the import summary (created, updated, errors)
- **AND** the SOLR warmup job SHALL be scheduled via `IJobList::add()` as implemented in `ImportService::scheduleSmartSolrWarmup()`

#### Scenario: UI progress indicator
- **GIVEN** a user initiated an import from the objects view
- **WHEN** the import is processing
- **THEN** the UI MUST display a progress bar with text: "Importeren... 1500/5000 (30%)"
- **AND** the progress MUST update every 2 seconds via polling
- **AND** the user MUST be able to navigate away without cancelling the import

### Requirement: The system MUST support structured export to CSV, Excel (XLSX), JSON, XML, and ODS formats

Export MUST generate files in the requested format reflecting the current view state (filters, sort order). The `ExportService` SHALL handle CSV and Excel via `PhpSpreadsheet`, JSON via native `json_encode`, XML via `DOMDocument`, and ODS via `PhpSpreadsheet\Writer\Ods`.

#### Scenario: Export filtered list to CSV
- **GIVEN** 500 `meldingen` objects, filtered to show 45 with `status = afgehandeld`
- **WHEN** the user requests `GET /api/objects/{register}/{schema}/export?format=csv&status=afgehandeld`
- **THEN** `ExportService::exportToCsv()` SHALL return CSV content with exactly 45 data rows
- **AND** the CSV MUST use UTF-8 encoding with BOM (U+FEFF) for Excel compatibility
- **AND** the filename MUST follow the pattern `{register}_{schema}_{datetime}.csv` as implemented in `ObjectsController::export()`

#### Scenario: Export to Excel with schema-aware formatting
- **GIVEN** schema `meldingen` with properties: titel (string), aangemaakt (date-time), aantal (integer), status (enum)
- **WHEN** the user exports to Excel format
- **THEN** the XLSX file MUST include a header row using property keys as column headers (per `ExportService::getHeaders()`)
- **AND** the first column MUST be `id` containing the object UUID
- **AND** relation properties MUST have companion `_propertyName` columns with resolved human-readable names (per `ExportService::identifyNameCompanionColumns()`)
- **AND** admin users MUST see additional `@self.*` metadata columns (created, updated, owner, organisation, etc.)

#### Scenario: Export to JSON
- **GIVEN** 45 filtered `meldingen` objects
- **WHEN** the user exports to JSON format
- **THEN** the response MUST be a JSON array of 45 objects
- **AND** each object MUST use the same structure as the API response from `ObjectEntity::jsonSerialize()`
- **AND** Unicode characters MUST be preserved (JSON_UNESCAPED_UNICODE)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ExportServiceTest::testAJsonExportIsOneArrayOfTheObjectsWithUnicodeKept

#### Scenario: Export to XML
- **GIVEN** 45 filtered `meldingen` objects
- **WHEN** the user exports to XML format
- **THEN** the response MUST be a valid XML document with root element `<objects>` and child elements `<object>`
- **AND** each object property MUST be a child element of `<object>` with the property name as element name
- **AND** array values MUST use repeated child elements
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ExportServiceXmlTest::testTheExportScenarioOneObjectElementPerRecord and Service\ExportServiceXmlTest::testArraysNestedObjectsSelfAndAnInvalidNameAreKept

#### Scenario: Export entire register to Excel (multi-sheet)
- **GIVEN** register `gemeente-register` with schemas `personen` and `adressen`
- **WHEN** the user exports the register without specifying a schema
- **THEN** `ExportService::exportToExcel()` SHALL create one sheet per schema (per `populateSheet()`)
- **AND** each sheet title MUST be the schema slug
- **AND** CSV format MUST be rejected with "Cannot export multiple schemas to CSV format" (per existing implementation)

### Requirement: Export MUST support filtering and column selection

Export operations MUST respect the same filters, sort orders, and search queries available in the list view. Users MUST be able to select which columns to include in the export.

#### Scenario: Export with metadata filters
- **GIVEN** the export request includes filter `@self.owner=admin`
- **WHEN** `ExportService::fetchObjectsForExport()` processes the filter
- **THEN** the `@self.` prefix MUST be stripped and the filter applied as a metadata filter on the `owner` field
- **AND** only objects owned by `admin` SHALL appear in the export
- @e2e exclude query building with no screen of its own; asserted by phpunit:Service\ExportServicePropertyFilterTest::testAPropertyFilterNarrowsTheExport

#### Scenario: Export with multi-tenancy control
- **GIVEN** the export request includes `_multi=false`
- **WHEN** the export fetches objects
- **THEN** `ObjectService::searchObjects()` SHALL be called with `_multitenancy: false`
- **AND** only objects belonging to the current user's organisation SHALL be exported
- @e2e exclude behaviour with no screen of its own; covered in part by phpunit:Service\ExportServiceTest::testAnAdminMayLiftTheOrganisationBoundary (an administrator's `_multi=false` reaches `ObjectService::searchObjects()` as `_multitenancy: false`) and phpunit:Service\ExportServiceTest::testANonAdminExportStaysInsideTheOrganisation (a non-administrator's `_multi=false` keeps `_multitenancy: true`, so the export stays inside their organisation). Not asserted as written: the two Then lines together, which contradict each other for an administrator, who lifts the organisation boundary rather than keeping it

#### Scenario: Export with column selection
- **GIVEN** schema `meldingen` has 15 properties
- **AND** the export request includes `_columns=titel,status,locatie`
- **WHEN** the export generates headers
- **THEN** only the specified columns (plus the mandatory `id` column) SHALL appear in the export
- **AND** companion `_propertyName` columns for relation properties among the selected columns SHALL be included

#### Scenario: Export without personal data
- **GIVEN** schema `zaak` declares `bsn` and `naam` with `x-openregister-personal: true`
- **AND** the export request includes `_excludePersonal=true`
- **WHEN** the export is written as CSV, Excel, ODS, PDF, JSON or XML
- **THEN** the `bsn` and `naam` columns (and their keys in JSON and XML) SHALL NOT appear in the file
- **AND** without `_excludePersonal` the export SHALL keep them, as before
- **AND** `_excludePersonal` SHALL NOT be passed to the search as a property filter
- @e2e exclude file contents with no screen of their own; asserted by phpunit:Service\ExportServicePersonalDataTest::testACsvExportLeavesPersonalColumnsOut, Service\ExportServicePersonalDataTest::testAJsonExportLeavesPersonalKeysOut, Service\ExportServicePersonalDataTest::testAnXmlExportLeavesPersonalElementsOut, Service\ExportServicePersonalDataTest::testACsvExportKeepsPersonalColumnsUnlessAsked and Service\ExportServicePersonalDataTest::testTheFlagIsNotAPropertyFilter

### Requirement: Export MUST resolve relations to human-readable names

When exporting objects with relation properties (UUID references to other objects), the export MUST include companion columns with resolved human-readable names. The resolution SHALL use the two-pass bulk approach in `ExportService::resolveUuidNameMap()` for performance.

#### Scenario: Export with single UUID relation
- **GIVEN** schema `taken` has property `toegewezen_aan` with `format: uuid` referencing schema `medewerkers`
- **AND** object has `toegewezen_aan: "550e8400-e29b-41d4-a716-446655440000"` which resolves to medewerker "Jan de Vries"
- **WHEN** the export generates the spreadsheet
- **THEN** column `toegewezen_aan` MUST contain the UUID
- **AND** companion column `_toegewezen_aan` MUST contain "Jan de Vries"
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ExportServiceTest::testASingleUuidRelationExportsTheUuidAndItsName

#### Scenario: Export with array of UUID relations
- **GIVEN** schema `projecten` has property `teamleden` with `type: array, items: {format: uuid}`
- **AND** object has `teamleden: ["uuid-1", "uuid-2", "uuid-3"]`
- **WHEN** the export resolves names via `CacheHandler::getMultipleObjectNames()`
- **THEN** the `teamleden` column MUST contain the JSON array of UUIDs
- **AND** the `_teamleden` column MUST contain a JSON array of resolved names: `["Jan de Vries", "Piet Bakker", "Anna Smit"]`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ExportServiceTest::testAListOfUuidsExportsTheListAndTheirNames

#### Scenario: Bulk UUID resolution with pre-seeding
- **GIVEN** an export of 1000 objects where 200 have self-references (objects referencing other exported objects)
- **WHEN** `ExportService::resolveUuidNameMap()` runs
- **THEN** the pre-seeding step SHALL populate the name map from already-loaded objects (avoiding DB lookups for self-references)
- **AND** only UUIDs not in the pre-seeded map SHALL be resolved via `CacheHandler::getMultipleObjectNames()`
- @e2e exclude covered by tests/Unit/Service/ExportServiceTest.php::testOnlyUuidsOutsideTheExportAreResolvedThroughTheCache (phpunit)

### Requirement: Export MUST support streaming for large datasets

For datasets exceeding 10,000 objects, the export MUST use streaming output to avoid memory exhaustion. The system SHALL NOT build the complete file in memory before sending the response.

#### Scenario: Stream large CSV export
- **GIVEN** 50,000 `meldingen` objects match the export filter
- **WHEN** the user requests CSV export
- **THEN** the system SHALL use `php://output` with `ob_start()`/`ob_get_clean()` (as currently implemented) for datasets under the memory threshold
- **AND** for datasets exceeding 10,000 rows, the system SHALL use chunked streaming with `Transfer-Encoding: chunked`
- **AND** memory usage MUST NOT exceed 256MB regardless of dataset size

#### Scenario: Stream large Excel export
- **GIVEN** 50,000 objects to export
- **WHEN** the user requests Excel export
- **THEN** the system SHALL write directly to `php://output` using `PhpSpreadsheet\Writer\Xlsx::save('php://output')`
- **AND** the response MUST include appropriate Content-Disposition and Content-Type headers
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\Support\SpreadsheetExportFormatsTest::testExcelIsTheWorkbookWrittenToTheOutputAsAnXlsxDownload (the xlsx is written to `php://output` as a real workbook with the xlsx Content-Type and an attachment Content-Disposition; the test does not export 50,000 objects)

#### Scenario: JSON Lines export for very large datasets
- **GIVEN** more than 100,000 objects match the export filter
- **WHEN** the user requests JSON export with `format=jsonl`
- **THEN** the system SHALL output one JSON object per line (JSON Lines / JSONL format per RFC 7464)
- **AND** each line MUST be a complete, parseable JSON object
- **AND** the Content-Type MUST be `application/x-ndjson`

### Requirement: Import MUST support field mapping and value transformation

Users MUST be able to map source file columns to target schema properties and define value transformations. This SHALL support renaming columns, setting default values for unmapped properties, and applying simple value conversions.

#### Scenario: Column-to-property mapping
- **GIVEN** a CSV with columns: Titel, Omschrijving, Locatie (Dutch names)
- **AND** schema `meldingen` has properties: title, description, location (English names)
- **WHEN** the user provides a mapping: `{"Titel": "title", "Omschrijving": "description", "Locatie": "location"}`
- **THEN** the system SHALL apply the mapping before creating objects
- **AND** unmapped CSV columns SHALL be ignored
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\MigrationPack\MappingEngineColumnMappingTest::testDutchColumnsBecomeEnglishPropertiesAndUnmappedColumnsAreIgnored (Titel, Omschrijving and Locatie become title, description and location; a column the mapping does not name is left out)

#### Scenario: Default values for unmapped properties
- **GIVEN** the CSV has no `status` column
- **AND** the import configuration includes `{"defaults": {"status": "nieuw"}}`
- **WHEN** the import creates objects
- **THEN** all imported objects MUST have `status: "nieuw"`
- **AND** if a CSV column `status` does exist, its value SHALL override the default
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\MigrationPack\MappingEngineDefaultsTest::testObjectsOfAFileWithoutTheColumnGetTheDefault and testAColumnThatExistsOverridesTheDefault (every mapped row carries the default `status`, and a mapped `status` column replaces it)

#### Scenario: Array value parsing from CSV
- **GIVEN** a CSV cell contains `["tag1", "tag2", "tag3"]` (JSON array syntax)
- **WHEN** the `ImportService` processes this cell
- **THEN** the value MUST be parsed as a PHP array (as implemented in the existing array parsing logic)
- **AND** comma-separated values without JSON syntax (e.g., `tag1, tag2, tag3`) MUST also be parsed as arrays when the schema property type is `array`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Import\ImportValueCasterTest::testAJsonTagCellAndACommaSeparatedTagCellBothBecomeTheSameArray

#### Scenario: Metadata column import for admin users
- **GIVEN** an admin user imports a CSV with `@self.owner` and `@self.organisation` columns
- **WHEN** `ImportService::isUserAdmin()` returns true
- **THEN** the `@self.*` columns SHALL be used to set object metadata (owner, organisation, created, etc.)
- **AND** for non-admin users, `@self.*` columns MUST be silently ignored
- @e2e exclude covered by tests/Unit/Service/ImportServiceTest.php::testImportFromCsvWithSelfPublishedColumnForAdmin and tests/Unit/Service/ImportServiceTest.php::testImportFromCsvWithAtColumnsSkippedForNonAdmin (phpunit)

### Requirement: Import MUST support rollback on critical failure

When a critical (non-validation) error occurs during import -- such as database connection loss, disk full, or schema deletion -- the system MUST roll back all objects created in the current import batch to maintain data consistency.

#### Scenario: Database error during chunked import
- **GIVEN** an import of 1000 objects processed in chunks of 5 (per `ImportService::DEFAULT_CHUNK_SIZE`)
- **AND** a database connection error occurs at row 500
- **WHEN** the error is caught
- **THEN** objects created in the current chunk (rows 496-500) MUST be rolled back
- **AND** objects from previously completed chunks (rows 1-495) MUST remain (they were already committed)
- **AND** the error response MUST indicate how many objects were successfully imported before failure

#### Scenario: Schema not found during import
- **GIVEN** a multi-sheet Excel import where sheet `orders` references a non-existent schema
- **WHEN** `processMultiSchemaSpreadsheetAsync()` fails to find a matching schema
- **THEN** that sheet MUST be skipped with an error in the summary
- **AND** other sheets MUST continue processing normally
- **AND** the response MUST include per-sheet results

#### Scenario: Memory limit during large import
- **GIVEN** a CSV with 100,000 rows and complex nested JSON values
- **WHEN** PHP memory usage approaches the limit during chunk processing
- **THEN** the system SHALL reduce the chunk size (down to `ImportService::MINIMAL_CHUNK_SIZE` of 2)
- **AND** the import MUST continue with reduced chunk size rather than crashing

### Requirement: Import templates MUST be downloadable per schema

Users MUST be able to download a template file pre-configured for a specific schema, containing headers matching schema properties, example data, and documentation of required fields and valid values.

#### Scenario: Download CSV import template
- **GIVEN** schema `meldingen` with properties: titel (required, string), omschrijving (string), status (enum: nieuw, in_behandeling, afgehandeld), locatie (string)
- **WHEN** the user requests `GET /api/objects/{register}/{schema}/template?format=csv`
- **THEN** the CSV MUST contain a header row: `titel,omschrijving,status,locatie`
- **AND** a second row with example data: `"Voorbeeld melding","Beschrijving van de melding","nieuw","Amsterdam"`
- **AND** the filename MUST follow pattern `{schema_slug}_template.csv`

#### Scenario: Download Excel import template with documentation
- **GIVEN** the same `meldingen` schema
- **WHEN** the user requests an Excel template
- **THEN** the XLSX file MUST contain two sheets: `data` (with headers and example row) and `instructies` (with field documentation)
- **AND** the `instructies` sheet MUST list each property with: name, type, required (yes/no), description, allowed values (for enums)

#### Scenario: Template respects property visibility
- **GIVEN** schema `meldingen` has property `interne_notitie` with `hideOnCollection: true`
- **WHEN** the template is generated
- **THEN** the `interne_notitie` column MUST still be included in the template (it is importable even if hidden on collection views)
- **AND** properties with `visible: false` MUST be excluded from the template

### Requirement: Import and export MUST respect RBAC permissions

Users MUST only be able to import into and export from registers and schemas they have appropriate permissions for. Property-level RBAC SHALL control which columns appear in exports and which columns are accepted during import. The existing `PropertyRbacHandler` and `MagicRbacHandler` SHALL be the single source of truth.

#### Scenario: Export blocked for unauthorized user
- **GIVEN** user `medewerker-1` has no access to register `vertrouwelijk`
- **WHEN** they request an export via `GET /api/objects/vertrouwelijk/documenten/export`
- **THEN** the system MUST return HTTP 403
- **AND** no data SHALL be returned
- @e2e exclude an HTTP refusal with no screen of its own; asserted by phpunit:Controller\ObjectExportControllerTest::testExportIsRefusedWhenTheCallerDoesNotHoldTheVerb (403 naming the missing export verb, no file and no object data)

#### Scenario: Import blocked for read-only user
- **GIVEN** user `lezer-1` has only `read` access to schema `meldingen`
- **WHEN** they attempt to upload a CSV via `POST /api/objects/{register}/import`
- **THEN** the system MUST return HTTP 403 with message "Insufficient permissions for import"

#### Scenario: Property-level RBAC on export columns
- **GIVEN** schema `personen` has property `bsn` with authorization rule restricting read access to group `privacy-officers`
- **AND** user `medewerker-1` is NOT in group `privacy-officers`
- **WHEN** the export generates headers via `ExportService::getHeaders()`
- **THEN** the `bsn` column MUST be excluded (per `PropertyRbacHandler::canReadProperty()`)
- **AND** the companion `_bsn` column MUST also be excluded
- @e2e exclude spreadsheet columns with no screen of their own; asserted by phpunit:Service\ExportServiceTest::testAnUnreadableRelationLosesItsColumnAndItsCompanion

#### Scenario: Admin metadata columns in export
- **GIVEN** user `admin` is in the `admin` group
- **WHEN** the export generates headers
- **THEN** `@self.*` metadata columns (created, updated, deleted, locked, owner, organisation, etc.) MUST be included (per `ExportService::getHeaders()` admin check)
- **AND** non-admin users MUST NOT see these columns
- @e2e exclude spreadsheet columns with no screen of their own; asserted by phpunit:Service\ExportServiceTest::testExportToExcelAddsMetadataColumnsForAdmin and Service\ExportServiceTest::testExportToExcelNoMetadataForNonAdmin

### Requirement: The system MUST support i18n for export headers and templates

Export header labels and import template documentation MUST support internationalization. At minimum, Dutch (nl) and English (en) MUST be supported.

#### Scenario: Export with Dutch header labels
- **GIVEN** the user's Nextcloud locale is set to `nl`
- **AND** schema `meldingen` has property `titel` with `title: "Titel"` in its definition
- **WHEN** the export generates the spreadsheet
- **THEN** the header row MAY optionally use the property's `title` field as a display label
- **AND** the property key (`titel`) MUST remain available as a secondary header or in a documentation sheet for re-import compatibility

#### Scenario: Template documentation in user language
- **GIVEN** the user's locale is `nl`
- **WHEN** the user downloads an Excel import template
- **THEN** the `instructies` sheet MUST use Dutch labels: "Veldnaam", "Type", "Verplicht", "Beschrijving", "Toegestane waarden"
- **AND** the system messages (e.g., "Dit veld is verplicht") MUST be in Dutch

#### Scenario: Export with English header labels
- **GIVEN** the user's Nextcloud locale is set to `en`
- **WHEN** the export generates the spreadsheet
- **THEN** the template documentation MUST use English labels: "Field name", "Type", "Required", "Description", "Allowed values"

### Requirement: Configuration import/export MUST support full register portability


The `Configuration/ExportHandler` and `Configuration/ImportHandler` SHALL support exporting and importing complete register configurations (schemas, objects, mappings, workflows) as OpenAPI 3.0.0 + `x-openregister` extension files. This enables register portability between OpenRegister instances.

#### Scenario: Export configuration with objects
- **GIVEN** configuration `gemeente-config` with register `gemeente-register` containing 2 schemas and 100 objects
- **WHEN** the admin exports with `includeObjects=true`
- **THEN** `ExportHandler::exportConfig()` SHALL produce an OpenAPI 3.0.0 spec with `components.registers`, `components.schemas`, and `components.objects`
- **AND** all internal IDs MUST be converted to slugs for portability (per `exportSchema()` slug resolution)
- **AND** `$ref` references in schema properties MUST be converted from numeric IDs to schema slugs

#### Scenario: Import configuration into new instance
- **GIVEN** an OpenAPI 3.0.0 JSON file exported from another instance
- **WHEN** `ImportHandler` processes the file
- **THEN** schemas SHALL be created first, then objects imported (a `workflows` component is not deployed, per `workflow-in-import`)
- **AND** slug-based references SHALL be resolved to new numeric IDs on the target instance
- **AND** the import MUST be idempotent -- re-importing the same file SHALL update existing entities rather than creating duplicates

#### Scenario: Export configuration with workflows
- **GIVEN** schema `organisatie` has a deployed n8n workflow attached to the `created` event
- **WHEN** the configuration is exported
- **THEN** `ExportHandler::exportWorkflowsForSchema()` SHALL include the workflow definition fetched from the engine
- **AND** the `attachTo` block MUST reference the schema by slug, not by ID

#### Scenario: Export mappings
- **GIVEN** configuration has 3 associated mappings
- **WHEN** the configuration is exported
- **THEN** each mapping SHALL appear in `components.mappings` keyed by its slug
- **AND** instance-specific properties (id, uuid, organisation, created, updated) MUST be removed

### Requirement: The system MUST support scheduled and automated imports

Administrators MUST be able to configure recurring imports from files stored in Nextcloud Files or external URLs. Scheduled imports SHALL use Nextcloud's `QueuedJob` infrastructure.

#### Scenario: Schedule daily CSV import from Nextcloud Files
- **GIVEN** an admin configures a scheduled import: source file `/Documents/daily-export.csv`, target register `meldingen-register`, schema `meldingen`, schedule: daily at 02:00
- **WHEN** the scheduled time arrives
- **THEN** a `QueuedJob` SHALL read the file from Nextcloud Files via WebDAV
- **AND** process it through `ImportService::importFromCsv()`
- **AND** the import result SHALL be logged and a notification sent to the admin

#### Scenario: Schedule import from external URL
- **GIVEN** an admin configures a scheduled import from `https://data.overheid.nl/export/besluiten.json`
- **WHEN** the scheduled job runs
- **THEN** the system SHALL fetch the file via HTTP (using `GuzzleHttp\Client` as already used in `ImportHandler`)
- **AND** process it as a JSON import into the configured register and schema

#### Scenario: Scheduled import with unchanged data detection
- **GIVEN** a daily import runs and the source file has not changed since the last import
- **WHEN** the import processes all rows
- **THEN** the summary MUST show all objects as `unchanged`
- **AND** no database writes SHALL occur for unchanged objects (deduplication optimization)

### Requirement: Configuration imports MUST be tracked in a per-app Configuration entity for idempotent re-import

`ImportHandler::createOrUpdateConfiguration(array $data, string $appId, string $version, array $result, ?string $owner = null): Configuration` MUST find-or-create a single `Configuration` entity per `$appId` (looked up via `ConfigurationMapper::findByApp($appId)`, taking the first match) so repeated imports of the same app reconcile into one tracking record rather than accumulating duplicates.

Metadata MUST be extracted via a fallback chain: title and description MUST be read from `data.info.*` (OAS) first, then `data.x-openregister.*`, then top-level `data.*`, falling back to `"Configuration for {appId}"` / `"Imported configuration for application {appId}"`; `type` MUST be read from `x-openregister.type` → `data.type` → `'imported'`. Imported entity IDs MUST be collected from `$result['registers']`, `$result['schemas']`, and `$result['objects']`, taking only `Register` / `Schema` / `ObjectEntity` instances.

On an **existing** configuration the handler MUST update title/description/type/version and MUST merge the freshly imported register/schema/object IDs with the previously tracked IDs using `array_unique(array_merge(existing, new))` — so re-importing never loses previously tracked entities — then persist via `ConfigurationMapper::update()`.

On a **new** configuration the handler MUST set title/description/type/app/version and the fresh ID lists, MUST mark it `isLocal = true`, `syncEnabled = false`, `syncStatus = 'never'`, MUST fold optional `x-openregister` source/version metadata (`openregister`, `sourceType`, `sourceUrl`), MUST accept GitHub coordinates in either the new nested `x-openregister.github.{repo,branch,path}` shape or the legacy flat `x-openregister.github{Repo,Branch,Path}` shape, MUST set `owner` when the `$owner` argument is provided, then persist via `ConfigurationMapper::insert()`.

Any failure MUST be logged and re-thrown wrapped as `Failed to create or update configuration: {message}`.

#### Scenario: Re-import merges entity IDs into the existing configuration
- **GIVEN** an existing `Configuration` for app `myapp` tracking registers `[1]`, schemas `[10]`, objects `[100]`
- **WHEN** `createOrUpdateConfiguration` runs with a result importing registers `[1, 2]`, schemas `[11]`, objects `[100, 101]`
- **THEN** the existing record MUST be updated (not a new one created)
- **AND** its registers MUST become `[1, 2]`, schemas `[10, 11]`, objects `[100, 101]` (union, de-duplicated)
- **AND** title/description/type/version MUST be refreshed from the new import data
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\Configuration\AppConfigurationRecordCreateTest::testAReimportMergesTheIdsIntoTheExistingRecord

#### Scenario: First import creates a local, sync-disabled tracking record
- **GIVEN** no existing `Configuration` for app `freshapp`
- **WHEN** `createOrUpdateConfiguration` runs
- **THEN** a new `Configuration` MUST be inserted with `app = 'freshapp'`, `isLocal = true`, `syncEnabled = false`, `syncStatus = 'never'`
- **AND** the register/schema/object ID lists MUST equal the freshly imported IDs
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\Configuration\AppConfigurationRecordCreateTest::testAFirstImportCreatesALocalRecordHoldingTheImportedIds

#### Scenario: Metadata falls back through OAS → x-openregister → default
- **GIVEN** import data with no `info.title` and no `x-openregister.title` and no top-level `title`, for app `acme`
- **WHEN** `createOrUpdateConfiguration` runs
- **THEN** the configuration title MUST default to `"Configuration for acme"`
- **AND** when `info.title` IS present it MUST take precedence over both `x-openregister.title` and the default
- @e2e exclude covered by tests/Unit/Service/Configuration/AppConfigurationRecordCreateTest.php::testAnUndeclaredAppGetsALocalRecordNamedAfterIt and ::testInfoTextWinsOverTheExtensionAndTheDocument (phpunit)

#### Scenario: GitHub coordinates accepted in nested or legacy-flat shape
- **GIVEN** a new configuration import whose `x-openregister` carries `github: {repo, branch, path}` (nested)
- **WHEN** the new-configuration branch runs
- **THEN** `githubRepo`/`githubBranch`/`githubPath` MUST be populated from the nested keys
- **AND** an import using the legacy flat `githubRepo`/`githubBranch`/`githubPath` keys MUST populate the same fields
- @e2e exclude covered by tests/Unit/Service/Configuration/AppConfigurationRecordCreateTest.php::testANestedGithubSourceIsRecorded and ::testAFlatGithubSourceIsRecorded (phpunit)

### Requirement: Configuration Management and Git-Remote Sync HTTP Surface

The system MUST expose a configuration-management REST surface and a
Git-remote synchronisation surface so administrators can manage configuration
entities and import/sync configurations from GitHub or GitLab.
`ConfigurationsController` MUST provide resource CRUD
(`index`/`show`/`create`/`update`/`patch`/`destroy`) over configuration
entities, returning `404` for unknown ids and `201` on create where set
explicitly. `ConfigurationController` MUST additionally expose:

- `checkVersion` (`POST /api/configurations/{id}/check-version`) — compare the
  stored configuration against its remote source version;
- `preview` (`GET /api/configurations/{id}/preview`) — return the diff/preview
  of pending changes without applying them;
- `enrichDetails` (`GET /api/configurations/enrich`) — fetch and attach the
  actual remote file contents to configuration descriptors;
- `getGitHubRepositories` (`GET /api/configurations/github/repositories`) —
  list repositories the authenticated user can access;
- `getGitHubConfigurations` (`GET /api/configurations/github/files`) — list
  configuration files in a GitHub repository; and
- `getGitLabConfigurations` (`GET /api/configurations/gitlab/files`) — the
  GitLab equivalent.

The Git-discovery endpoints MUST resolve the caller's credentials/token from
configuration and MUST NOT leak repository contents the caller cannot access.
The configuration `export` and `import` methods on both controllers remain
governed by the existing "Configuration import/export MUST support full
register portability" requirement and are not redefined here.

#### Scenario: CRUD over configuration entities
- **GIVEN** a configuration entity with a known id
- **WHEN** `GET /api/configurations/{id}` is called
- **THEN** the response MUST return HTTP 200 with the entity's JSON serialization
- **AND** an unknown id MUST return HTTP 404 with an `{error}` body
- **AND** `PATCH /api/configurations/{id}` MUST apply a partial update via the same write path as `update`
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\ConfigurationsControllerTest::testShowAnswersTheEntityOrA404AndPatchUpdates

#### Scenario: Check a configuration against its remote version
- **GIVEN** a configuration with a remote source
- **WHEN** `POST /api/configurations/{id}/check-version` is called
- **THEN** the response MUST report whether the remote version is newer, equal, or older than the stored configuration
- @e2e exclude a version comparison with no screen of its own; asserted by phpunit:Service\ConfigurationServiceVersionAndHostsDirectTest::testANewerRemoteIsAnUpdate, Service\ConfigurationServiceVersionAndHostsDirectTest::testEqualVersionsAreUpToDate and Service\ConfigurationServiceVersionAndHostsDirectTest::testANewerLocalIsNoUpdate

#### Scenario: Discover GitHub configuration files
- **GIVEN** an authenticated user with a configured GitHub token
- **WHEN** `GET /api/configurations/github/files` is called for a repository
- **THEN** the response MUST list the configuration files in that repository
- **AND** repositories or files the caller cannot access MUST NOT be returned
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ConfigurationControllerTest::testDiscoverGitHubConfigurationFilesListsTheRepositoryFiles and ConfigurationControllerTest::testDiscoveryEndpointsRejectNonAdmin; gap: the route is admin-only and lists what the instance's GitHub credential can read, with no per-caller file filtering of its own

### Requirement: Configurations MUST be publishable to and discoverable from remote GitHub, GitLab, and URL sources

`ConfigurationController` MUST support a remote configuration-package
portability surface that complements the local OpenAPI 3.0.0 export/import:
discovering OpenRegister configurations hosted on GitHub or GitLab, listing
their branches, importing a configuration from a GitHub/GitLab repository or an
arbitrary URL, and publishing a local configuration to a GitHub repository.
Discovery MUST validate the `source` against `github`/`gitlab`. Import-from-source
MUST construct a `Configuration` entity and run it through the standard import
flow. Publishing MUST validate the configuration is publishable, prepare the
OpenAPI payload, detect an existing file SHA for updates, and update the local
configuration with the resulting GitHub source information.

> NOTE: several of these methods were mislabeled in the upstream coverage scan as
> "triaged DROP from chat-ai / actions / object-lifecycle / geo-metadata". That
> triage is incorrect — they are configuration-package GitHub/GitLab publishing
> and belong to this capability.

#### Scenario: Discover configurations on GitHub
- **GIVEN** a discover request with `source=github` and a `_search` term
- **WHEN** `ConfigurationController::discover()` runs
- **THEN** the GitHub handler's `searchConfigurations()` MUST be invoked and the results returned (HTTP 200)
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\ConfigurationControllerTest::testDiscoverOnGitHubSearchesTheTermAndAnswersTheResults

#### Scenario: Reject an invalid discovery source
- **GIVEN** a discover request with `source` that is neither `github` nor `gitlab`
- **WHEN** `discover()` validates the source
- **THEN** the response MUST be HTTP 400 with `error: 'Invalid source. Must be "github" or "gitlab"'`
- @e2e exclude covered by tests/Unit/Controller/ConfigurationControllerRepositoryAccessGoldenTest.php::testDiscoverInvalidSource (phpunit)

#### Scenario: List repository branches
- **GIVEN** a request supplying `owner` and `repo`
- **WHEN** `getGitHubBranches()` (or `getGitLabBranches()`) runs
- **THEN** the response MUST contain the branch list; a missing `owner` or `repo` MUST return HTTP 400
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\ConfigurationControllerTest::testGetGitHubBranchesSuccess and Controller\ConfigurationControllerTest::testGetGitHubBranchesMissingParams

#### Scenario: Import a configuration from a remote source
- **GIVEN** an import-from-source request (GitHub, GitLab, or URL)
- **WHEN** `importFromGitHub()` / `importFromGitLab()` / `importFromUrl()` runs
- **THEN** a `Configuration` entity MUST be constructed from the fetched config and run through the standard import flow
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\ConfigurationControllerImportGoldenTest::testImportMatchesTheRecording (an admin's GitHub and GitLab import fetches the file, inserts a `Configuration` carrying the source type, URL and app of the fetched config, and hands the config and that entity to `importFromJson`; a non-admin and an invalid URL are refused before any fetch)

#### Scenario: Publish a local configuration to GitHub
- **GIVEN** a publishable local configuration and valid GitHub publish parameters
- **WHEN** `publishToGitHub()` runs
- **THEN** the configuration MUST be exported, an existing file SHA detected for updates, the content published to the target repository, and the local configuration updated with the GitHub source info
- @e2e exclude covered by tests/Unit/Controller/ConfigurationControllerHelperChainGoldenTest.php::testAPublishSendsTheLocationAndAnswersTheCommit (phpunit)

#### Scenario: Reject publishing with missing parameters
- **GIVEN** a publish request missing required GitHub parameters
- **WHEN** `extractGitHubPublishParams()` returns an error
- **THEN** the response MUST be HTTP 400 with the error message
- @e2e exclude covered by tests/Unit/Controller/ConfigurationControllerCrudAccessGoldenTest.php::testPublishRefusals (phpunit)

### Requirement: The system MUST support bulk delete of objects scoped by register and schema

`BulkController` MUST expose mass-delete operations scoped by register and/or
schema: `deleteSchema()` and `deleteSchemaObjects()` delete all objects for a
register+schema combination, and `deleteRegister()` deletes all objects for a
register. These endpoints MUST accept an optional `hardDelete` flag (soft delete
by default), resolve slug/numeric identifiers to numeric IDs, and return a
`{success, message, deleted_count, deleted_uuids, ...scope ids, hard_delete}`
envelope. Invalid (non-numeric where required) identifiers MUST return HTTP 400;
unresolvable register/schema MUST return HTTP 404; failures MUST return HTTP 500.

#### Scenario: Bulk delete all objects for a register+schema
- **GIVEN** a register and schema with objects and an optional `hardDelete` flag
- **WHEN** `BulkController::deleteSchemaObjects()` runs
- **THEN** the register/schema identifiers MUST be resolved to numeric IDs and `deleteObjectsBySchema()` invoked
- **AND** the response MUST include `success: true`, `deleted_count`, `deleted_uuids`, `register_id`, `schema_id`, and `hard_delete`
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\BulkControllerCharacterisationTest::testDeletingASchemasObjectsResolvesTheSlugsAndReportsTheDelete

#### Scenario: Bulk delete rejects a non-numeric schema id where one is required
- **GIVEN** a `deleteSchema()` request with a non-numeric `schema`
- **WHEN** the controller validates the input
- **THEN** the response MUST be HTTP 400 with `error: "Invalid schema ID. Must be numeric."`
- @e2e exclude covered by tests/Unit/Controller/BulkControllerTest.php::testDeleteSchemaInvalidId (phpunit)

#### Scenario: Bulk delete all objects for a register
- **GIVEN** a numeric register id
- **WHEN** `deleteRegister()` runs
- **THEN** `deleteObjectsByRegister()` MUST be invoked and the response MUST include `deleted_count`, `deleted_uuids`, and `register_id`
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\BulkControllerCharacterisationTest::testDeletingARegistersObjectsReportsTheDelete

#### Scenario: Unresolvable register/schema returns 404
- **GIVEN** a `deleteSchemaObjects()` request whose register or schema cannot be resolved
- **WHEN** `resolveRegisterSchemaIds()` throws
- **THEN** the response MUST be HTTP 404 with the error message
- @e2e exclude covered by tests/Unit/Controller/BulkControllerCharacterisationTest.php::testDeleteSchemaObjectsAnswers404ForAnUnknownSchema (phpunit)

### Requirement: ConfigurationService MUST provide the public facade over the configuration import/export handlers

`ConfigurationService` MUST expose the public entry points for register
configuration portability, delegating to the dedicated handlers (which own the
detailed import/export contract): `exportConfig()` → `Configuration/ExportHandler`,
`getUploadedJson()` → `Configuration/UploadHandler`, `importFromFilePath()` /
`importFromApp()` / `importFromJson()` → `Configuration/ImportHandler`,
`fetchRemoteConfiguration()` → `Configuration/FetchHandler`,
`previewConfigurationChanges()` → `Configuration/PreviewHandler`, and
`importConfigurationWithSelection()` → `Configuration/FetchHandler` plus
`Configuration/ImportSelection` plus `Configuration/ImportHandler` (see
"Selective configuration import and auto-update MUST import what they name").
The facade MUST pass through the handler results
unchanged and MUST be the single service consuming apps inject for
configuration import/export.

#### Scenario: App imports its bundled configuration through the facade
- **GIVEN** a consuming app calls `ConfigurationService::importFromApp('opencatalogi', $data, $version)`
- **WHEN** the facade runs
- **THEN** it MUST delegate to `Configuration/ImportHandler::importFromApp()` with the same arguments
- **AND** the returned summary MUST carry the handler's `registers`, `schemas`, `objects`, `endpoints`, `sources`, `mappings`, `jobs`, `synchronizations`, and `rules` keys unchanged
- @e2e exclude a PHP facade with no screen of its own; asserted by phpunit:Service\ConfigurationServiceDelegationTest::testAnAppImportRunsAsASystemOperation

#### Scenario: Export configuration through the facade
- **GIVEN** a `Configuration` entity
- **WHEN** `ConfigurationService::exportConfig($config, includeObjects: true)` is called
- **THEN** the facade MUST delegate to `Configuration/ExportHandler::exportConfig()`, supplying the OpenConnector configuration service only when OpenConnector is installed (`hasOpenConnector()` true)
- **AND** return the OpenAPI 3.0.0 export array unchanged
- @e2e exclude a PHP facade with no screen of its own; asserted by phpunit:Service\ConfigurationServiceDelegationTest::testExportWithoutTheConnectorPassesNone and Service\ConfigurationServiceDelegationTest::testAResolvedConnectorIsHandedToExportAndImport

#### Scenario: Upload resolution accepts file, URL, or inline JSON
- **GIVEN** a request whose body carries one of an uploaded file, a `url`, or an inline `json` dump
- **WHEN** `ConfigurationService::getUploadedJson($data, $uploadedFiles)` is called
- **THEN** it MUST delegate to `Configuration/UploadHandler::getUploadedJson()` which resolves the payload in that precedence order
- **AND** return either the parsed array or a `JSONResponse` error
- @e2e exclude request parsing with no screen of its own; asserted by phpunit:Service\ConfigurationServiceDelegationTest::testStraightDelegations, Service\Configuration\UploadHandlerTest::testGetUploadedJsonPrioritizesFileOverUrl and Service\Configuration\UploadHandlerTest::testGetUploadedJsonPrioritizesUrlOverJsonBody

### Requirement: Selective configuration import and auto-update MUST import what they name @e2e exclude backend import path driven by the preview modal and a background job — covered by PHPUnit

`ConfigurationService::importConfigurationWithSelection()` MUST fetch the
configuration's remote document fresh and import it through the ImportHandler
with its per-entity version gates (`force` false). Its two callers are the
preview's import endpoint (`POST /api/configurations/{id}/import`, body
`selection: {registers: [slug], schemas: [slug], objects: ['register:schema:slug']}`)
and `ConfigurationCheckJob` for a configuration with `autoUpdate` on, which
passes an empty selection. An empty selection MUST mean the whole document,
seed data included. A non-empty selection MUST narrow the document to the
named registers, schemas and objects (slugs compare case-insensitively), keep
its metadata, and drop seed data and components the preview cannot select.
The configuration MUST then track the ids of every register, schema and object
the import returned, next to the ids it already tracked. Only a whole import
MUST move `localVersion` to the remote version.

#### Scenario: The preview imports only the selection
- **GIVEN** a remote configuration at version `2.0.0` with schemas `Klant` and `zaak`, two objects and seed data, and a local configuration at `1.0.0` tracking schema `5`
- **WHEN** an administrator posts `selection: {schemas: ['klant'], objects: ['demo:Klant:k1']}` to its import endpoint
- **THEN** the importer MUST receive only schema `Klant` and object `k1`, and no seed data
- **AND** the response MUST be HTTP 200 with `schemasCount` 1 and `objectsCount` 1
- **AND** the configuration MUST track schema `5` plus the imported schema, and keep `localVersion` `1.0.0`
- @e2e exclude covered by tests/Unit/Service/Configuration/SelectiveImportTest.php::testPreviewImportImportsOnlyTheSelection (phpunit)

#### Scenario: A remote that cannot be read is an error
- **GIVEN** the remote source answers with a body that is not JSON or YAML
- **WHEN** the import endpoint is called
- **THEN** it MUST NOT answer 200, and nothing MUST be imported
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Configuration\SelectiveImportTest::testUnreachableRemoteIsAnError

#### Scenario: Auto-update imports the whole document
- **GIVEN** a configuration with `autoUpdate` on whose remote version is newer than its `localVersion`
- **WHEN** `ConfigurationCheckJob` runs
- **THEN** the importer MUST receive the whole remote document
- **AND** `localVersion` MUST become the remote version, so the next run finds no update and sends no notification
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Configuration\SelectiveImportTest::testAutoUpdateImportsEverythingAndMovesLocalVersion

### Requirement: The configuration preview names what an import would change

`PreviewHandler::previewConfigurationChanges()` MUST return one row per remote
object with `type` `object`, the object's `register`, `schema` and `slug` as
the remote document names them, a `title`, and an `action`. These three slugs
are the `register:schema:slug` key the preview modal posts back as the
selection, so a row without them cannot be selected. The object MUST be looked
up the way the import looks it up: by slug in the local register and schema,
without RBAC or multitenancy. A missing object MUST be `create`, and so MUST an
object whose register and schema each exist locally or are listed as `create`
in the same preview (the import creates them first). An object whose remote
version is strictly newer MUST be `update` when at least one compared field
differs, and `skip` with a `reason` when none does. An object for which the
local register holds more than one row with its slug MUST be `skip` with a
`reason` naming the slug, as the import skips it, and MUST NOT fail the rest of
the preview. Any other existing object, and an object whose slug is missing or
whose register or schema is neither present locally nor created by the same
preview, MUST be `skip` with a `reason`. Every `update` row, for registers and schemas as
well as objects, MUST list the fields it changes as `{field, current, proposed}`:
only keys the remote side carries are compared, nested maps by dotted path,
lists whole, and a row's own `id`, `uuid`, `created` and `updated` are ignored.
An object row MUST compare what the import would write: its `@self.version`
(which only gates the update) is not a change, and the seed format's top-level
`uuid` and `slug` are not compared unless the schema declares a property of
that name, because the import strips them from the data. Other top-level
properties the target schema does not declare are not compared either, because
the import discards them; the row MUST list them under `discarded`.

#### Scenario: A remote object can be selected from its row
- **GIVEN** a remote object `omgevingsvergunning` in register `zaken` and schema `zaaktype`, both present locally, and no such object locally
- **WHEN** the preview is built
- **THEN** its row MUST be `create` with register `zaken`, schema `zaaktype` and slug `omgevingsvergunning`
- **AND** the key `zaken:zaaktype:omgevingsvergunning` built from that row MUST select exactly that object for import
- @e2e exclude the preview rows the import modal renders, asserted on the handler that builds them; asserted by phpunit:Service\Configuration\PreviewHandlerChangesTest::testMissingObjectIsACreateRowWithItsSelectionKey

#### Scenario: A newer object shows its diff
- **GIVEN** a local object `bouw` at version `1.0.0` titled `Bouw` and the remote one at `1.1.0` titled `Bouwen`
- **WHEN** the preview is built
- **THEN** its row MUST be `update` and its changes MUST include `title` from `Bouw` to `Bouwen`
- @e2e exclude the preview rows the import modal renders, asserted on the handler that builds them; asserted by phpunit:Service\Configuration\PreviewHandlerChangesTest::testNewerObjectIsAnUpdateWithItsChanges

#### Scenario: An object that is not newer is skipped
- **GIVEN** a local object at the same version as the remote one
- **WHEN** the preview is built
- **THEN** its row MUST be `skip` with a reason naming the versions and no changes
- @e2e exclude the preview rows the import modal renders, asserted on the handler that builds them; asserted by phpunit:Service\Configuration\PreviewHandlerChangesTest::testObjectThatIsNotNewerIsSkipped

#### Scenario: A seeded object's identity and version are no change
- **GIVEN** a local object `livepass-lane11-a1` stored at version `0.0.1` with colour `red`, imported from a seed that carries a top-level `slug` and `uuid`
- **WHEN** the preview is built for the seed at version `1.0.1` with colour `blue`
- **THEN** its row MUST be `update` and its changes MUST be exactly `colour` from `red` to `blue`
- @e2e exclude the preview rows the import modal renders, asserted on the handler that builds them; asserted by phpunit:Service\Configuration\PreviewHandlerChangesTest::testSeedIdentityAndVersionAreNotReportedAsChanges

#### Scenario: Two live rows share a seed slug
- **GIVEN** the local register holds two `consent` objects with slug `standing-consent-verbal-bakker`
- **WHEN** the preview is built
- **THEN** that row MUST be `skip` with a reason naming the slug, and every other object MUST be previewed as usual
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Configuration\PreviewHandlerComesToRestTest::testADuplicateSeedSlugIsAFindingNotAFailure

#### Scenario: An undeclared property does not keep the preview busy
- **GIVEN** an imported object whose remote data carries `notInSchema`, which the schema does not declare, and otherwise matches the stored object
- **WHEN** the preview is built again with a newer remote version
- **THEN** its row MUST be `skip` with no changes and MUST list `notInSchema` under `discarded`
- @e2e exclude covered by tests/Unit/Service/Configuration/PreviewHandlerComesToRestTest.php::testAnUndeclaredPropertyIsDiscardedNotAChange (phpunit; row skip, no changes, notInSchema under discarded)

#### Scenario: The import creates the register and schema too
- **GIVEN** a configuration whose register and schema do not exist locally yet
- **WHEN** the preview is built for the first time
- **THEN** the register and schema MUST be `create` and so MUST their objects
- @e2e exclude covered by tests/Unit/Service/Configuration/PreviewHandlerComesToRestTest.php::testAnObjectUnderARegisterAndSchemaThisImportCreatesIsACreate (phpunit; register, schema and their object all 'create')

### Requirement: ConfigurationService MUST track and compare imported-configuration versions

The system MUST support remote-version awareness for imported configurations.
`checkRemoteVersion()` MUST fetch a remote-sourced configuration, extract its
`version` (or `info.version`), and persist `remoteVersion` + `lastChecked` on the
`Configuration` entity; it MUST be a no-op returning `null` for non-remote
configurations or configurations without a source URL. `compareVersions()` MUST
use `version_compare()` to report `hasUpdate` with a human-readable message.
`getConfiguredAppVersion()` / `setConfiguredAppVersion()` MUST read/write the
last-imported version per app in appconfig.

#### Scenario: Remote version check persists the discovered version
- **GIVEN** a `Configuration` that `isRemoteSource()` with a valid source URL serving `{"version": "1.4.0"}`
- **WHEN** `checkRemoteVersion()` runs
- **THEN** the configuration's `remoteVersion` MUST be set to `1.4.0` and `lastChecked` MUST be updated
- **AND** the method MUST return `1.4.0`
- @e2e exclude covered by tests/Unit/Service/ConfigurationServiceCheckRemoteVersionGoldenTest.php::testCheckRemoteVersionGolden (data set "top-level version") (phpunit)

#### Scenario: Version check is a no-op for non-remote configurations
- **GIVEN** a `Configuration` whose `isRemoteSource()` is false
- **WHEN** `checkRemoteVersion()` runs
- **THEN** the method MUST return `null` without performing an HTTP fetch
- @e2e exclude covered by tests/Unit/Service/ConfigurationServiceCheckRemoteVersionGoldenTest.php::testCheckRemoteVersionGolden (data set "local source") (phpunit)

#### Scenario: Version comparison reports an available update
- **GIVEN** a configuration with `localVersion = 1.2.0` and `remoteVersion = 1.3.0`
- **WHEN** `compareVersions()` runs
- **THEN** the result MUST report `hasUpdate: true`
- **AND** the message MUST read `Update available: 1.2.0 → 1.3.0`
- @e2e exclude covered by tests/Unit/Service/ConfigurationServiceVersionAndHostsDirectTest.php::testANewerRemoteIsAnUpdate (phpunit)

#### Scenario: Missing version information is reported, not assumed
- **GIVEN** a configuration with a `localVersion` but no `remoteVersion`
- **WHEN** `compareVersions()` runs
- **THEN** the result MUST report `hasUpdate: false`
- **AND** the message MUST indicate the remote version is unknown and prompt checking it first
- @e2e exclude covered by tests/Unit/Service/ConfigurationServiceVersionAndHostsDirectTest.php::testAMissingVersionSaysWhichOne (phpunit)

### Requirement: importFromApp auto-creates a Register for application-type configurations

The `ImportHandler::importFromApp` flow SHALL, when the imported
configuration root carries `x-openregister.type=application`, create
or reconcile a Register entity using the document's
`x-openregister.app` as `slug`, `info.title` as `title`, and
`info.description` as `description`. Lookup MUST be idempotent per
`(slug, organisationId)` so a re-import on the same slug and
organisation updates the existing register rather than inserting a
duplicate. Every schema created or matched during the same import call
MUST have its numeric ID appended to the resulting Register's
`schemas[]` field if not already present.

For configurations that do NOT declare
`x-openregister.type=application` (including legacy configurations
that pre-date the marker, and `library`-type configurations), the
pre-spec behaviour MUST be preserved: importFromApp creates only the
Configuration + Schemas rows and the caller is responsible for any
Register wiring.

An `application`-type configuration that declares at least one register
under `components.registers` MUST NOT get an application register: its
declared registers already say which register holds which schema, and a
register listing every imported schema would duplicate them and their
magic tables. Registers and tables such duplicates left on earlier
installs are not removed by this rule.

#### Scenario: Application import that declares its own registers
- **WHEN** `importFromApp` runs against a configuration carrying
  `x-openregister.type=application`, `x-openregister.app=opencatalogi`
  and a `components.registers` entry `publication` listing its schemas
- **THEN** no Register row with slug `opencatalogi` is created or
  reconciled, and each schema belongs only to the register(s) that
  declare it
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerApplicationTypeTest::testApplicationConfigDeclaringRegistersCreatesNoApplicationRegister

#### Scenario: Application import without an existing register
- **WHEN** `importFromApp` runs against a configuration carrying
  `x-openregister.type=application`, `x-openregister.app=openbuild`,
  `info.title='OpenBuild'`, `info.description='Citizen developer surface'`,
  and 3 schemas where no Register row exists for `(openbuild, currentOrg)`
- **THEN** a new Register row is inserted with slug=`openbuild`,
  title=`OpenBuild`, description=`Citizen developer surface`, and
  `schemas` set to the 3 newly-created schema IDs
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerApplicationTypeTest::testFirstImportCreatesRegisterWithSchemaIds

#### Scenario: Application re-import on the same organisation
- **WHEN** `importFromApp` runs against the same configuration in the
  same organisation a second time
- **THEN** the existing Register row identified by
  `(slug=openbuild, organisationId=currentOrg)` is loaded, its
  `schemas[]` field is reconciled to include any newly-imported schema
  IDs without duplicating existing entries, and no second Register row
  is inserted
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerApplicationTypeTest::testReimportIsIdempotentOnSlug

#### Scenario: Library or untyped import
- **WHEN** `importFromApp` runs against a configuration whose root has
  no `x-openregister.type` field, or where the field is set to
  `library`
- **THEN** no Register row is auto-created; the Configuration row and
  Schemas are persisted as before
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerApplicationTypeTest::testLibraryTypedConfigDoesNotCreateRegister

### Requirement: Bulk data paths are memory-bounded

Bulk data paths SHALL NOT load an unbounded amount of data into memory in a
single pass — this covers schema property exploration, object export, object
import, and file text extraction. Each SHALL either sample, page, chunk, or
size-guard its input, and any cap applied SHALL be logged, never silent.

#### Scenario: Schema exploration samples rather than full-scans

- **WHEN** schema property exploration runs on a schema with a very large object
  count
- **THEN** it analyses a bounded sample
- **AND** the result indicates it is a sample ("sampled N of M")

#### Scenario: Export streams large result sets

- **WHEN** an export is requested for a large object set
- **THEN** results are fetched in bounded batches and streamed into the writer
- **AND** if any cap is applied, the number of omitted rows is logged
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ExportServiceAnonymousPagingTest::testAPageReadsOneBoundedSlice; gap: no batch streaming into the writer or omitted-row log asserted

#### Scenario: Import processes in chunks

- **WHEN** a large import payload is processed
- **THEN** objects are persisted in bounded chunks (multiple save operations)
- **AND** the whole payload is not buffered before a single save
- @e2e exclude a PHP write path with no screen of its own; asserted by phpunit:Service\Import\ImportPreviewServiceTest::testALargeImportIsSavedInBoundedBatches

#### Scenario: Oversized file skips extraction

- **WHEN** a file exceeds the configured extraction size ceiling
- **THEN** its content is not loaded into memory
- **AND** it is skipped with a logged, non-fatal outcome
- @e2e exclude covered by tests/Unit/Files/Service/TextExtraction/ExtractionCeilingTest.php::testAnOversizedFileIsSkippedWithALoggedNonFatalOutcome (phpunit)

### Requirement: Raw append for high-volume writers

The object service SHALL offer a raw append entry point, `appendObjectsRaw()`,
for high-volume, low-value rows such as traffic events and telemetry, and a
matching sweep, `purgeExpiredObjectsRaw()`. The raw append SHALL write straight
into the register+schema table in chunked multi-row statements and SHALL skip
RBAC, multitenancy, schema validation, the audit trail, lifecycle events, the
search index, relations and files. The caller takes the authorisation
responsibility, as with `_rbac: false` (ADR-022). Both entry points SHALL be
part of `ObjectServiceInterface` so a leaf app can reach them without
OpenRegister internals, and neither SHALL alter the service's current
register/schema context.

#### Scenario: Rows are appended without side effects @e2e exclude server-side PHP API with no UI, covered by the PHPUnit DB test tests/Db/RawAppendIntegrationTest.php
- **GIVEN** a register and a schema the register carries
- **WHEN** a caller passes three plain property maps to `appendObjectsRaw()`
- **THEN** the register+schema table holds three rows, each with a uuid (generated when the caller passed none)
- **AND** no audit trail entry, lifecycle event or search-index update is produced for them
- **AND** the return value is the number of rows written
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by RawAppendIntegrationTest::testAppendThenPurgeRemovesOnlyTheExpiredRow; gap: no lifecycle-event or search-index absence asserted

#### Scenario: An expiry lands in the indexed expires column @e2e exclude server-side PHP API with no UI, covered by the PHPUnit DB test tests/Db/RawAppendIntegrationTest.php
- **GIVEN** a row passed with an `expires` value
- **WHEN** it is appended
- **THEN** the row's `_expires` column holds that instant
- **AND** a row passed without `expires` keeps `_expires` NULL
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by RawAppendIntegrationTest::testAppendThenPurgeRemovesOnlyTheExpiredRow

#### Scenario: Expired rows are hard-deleted by the purge @e2e exclude server-side PHP API with no UI, covered by the PHPUnit DB test tests/Db/RawAppendIntegrationTest.php
- **GIVEN** three appended rows of which one has an `expires` in the past
- **WHEN** `purgeExpiredObjectsRaw()` runs for that register and schema
- **THEN** exactly that row is removed, with no soft-delete marker and no audit entry
- **AND** the return value is 1
- **AND** a register+schema whose table does not exist yet answers 0
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by RawAppendIntegrationTest::testAppendThenPurgeRemovesOnlyTheExpiredRow

#### Scenario: Identifiers resolve within the register @e2e exclude server-side PHP API with no UI, covered by the PHPUnit unit test tests/Unit/Service/ObjectServiceRawAppendTest.php
- **GIVEN** a register slug and a schema slug
- **WHEN** either raw entry point is called with them
- **THEN** the schema is resolved among the schemas that register carries, never instance-wide
- **AND** the service's current register and schema context is unchanged afterwards
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ObjectServiceRawAppendTest::testSlugsResolveWithinTheRegisterAndLeaveTheContextAlone

### Requirement: Auto-create a missing register from a bundle (REQ-IMP-AC-01)

The register-bundle import MUST create a missing register and its referenced
schemas from the bundle metadata before importing objects into it, when the
target register does not already exist and the payload is a bundle — an envelope
carrying the register definition (slug, title, description) and its schemas.
Register/schema creation MUST reuse the existing configuration/register-import
machinery rather than duplicate creation logic.

#### Scenario: Bundle imports into an instance without the register

- **GIVEN** an instance that does not have register `products`
- **WHEN** a client imports a `products` bundle (register + schemas + objects)
- **THEN** the `products` register and its schemas are created and the objects
  are imported into it.
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportServiceRegisterAutoCreateTest::testBundleAutoCreatesRegisterAndSchemaAndImportsObjects

### Requirement: Clear failure when auto-create is impossible (REQ-IMP-AC-02)

The import MUST fail with a clear, actionable error when it references a register
that does not exist and the payload does not carry enough metadata to create it
(not a bundle); the error MUST name the missing register slug and state that
either the register must be created first or a full bundle supplied, and MUST
surface as an actionable 4xx response, not a silent no-op and not an opaque 500.

#### Scenario: Plain object list for a missing register

- **GIVEN** an instance without register `orders`
- **WHEN** a client imports a plain object list targeting `orders` with no
  register metadata
- **THEN** the import fails with an error naming `orders` and describing the two
  remedies, returned as a 4xx.
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportServiceRegisterAutoCreateTest::testPlainObjectListForMissingRegisterThrowsClearNamedError; gap: 4xx status not asserted at the HTTP layer

### Requirement: Idempotent register-bundle re-import (REQ-IMP-AC-03)

Re-importing a register bundle whose register already exists MUST NOT create a
duplicate register; it MUST skip register creation (slug lookup before create)
and proceed to the existing idempotent schema/object upsert.

#### Scenario: Re-import does not duplicate

- **GIVEN** register `products` already exists from a prior import
- **WHEN** the same `products` bundle is imported again
- **THEN** no second `products` register is created and schemas/objects are
  upserted, not duplicated.
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportServiceRegisterAutoCreateTest::testReimportOfExistingBundleDoesNotDuplicateRegister

### Requirement: A schema slug is unique within a single register's schema set

The system SHALL treat a schema slug as unique **within the set of schemas a
single register references**, not globally and not merely per application. Two
**distinct** schema rows MUST NOT both carry the same slug while both are
referenced by the same register's `schemas` id list. Two different registers —
whether owned by the same application or different applications — MAY each own
a distinct schema row with the same slug. A schema referenced by more than one
register (the many-to-many case) remains a single row; this requirement does
not restrict how many registers may share one schema.

This invariant is enforced at the service layer
(`ImportHandler::importSchema()`'s resolve-before-create logic), not by a
database unique index, because a schema's register membership is a
many-to-many relationship (no `register_id` column on `openregister_schemas`)
and cannot be expressed as a single-table unique constraint.

#### Scenario: Two registers each import a schema with the same slug
- **GIVEN** register A does not (yet) reference any schema with slug
  `automation`
- **AND** register B, in a separate import, also does not reference any schema
  with slug `automation`
- **WHEN** register A's configuration imports a schema with slug `automation`
- **AND** register B's configuration, separately, also imports a schema with
  slug `automation`
- **THEN** two distinct schema rows are created, one attached to register A and
  one attached to register B
- **AND** neither row is reused by, bound to, or overwritten by the other
  register's import
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerPerRegisterSlugUniquenessTest::testTwoRegistersImportingSameSlugGetDistinctSchemas

#### Scenario: A schema shared across multiple registers is untouched
- **GIVEN** a schema is already referenced by both register A's and register
  B's `schemas` id list (the many-to-many case)
- **WHEN** register A re-imports its configuration, which still declares that
  same schema slug
- **THEN** the existing shared schema row is updated in place (per the existing
  version-gate / content-diff logic)
- **AND** register B's reference to that same row is unaffected
- **AND** no duplicate schema row is created
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerPerRegisterSlugUniquenessTest::testSchemaSharedAcrossMultipleRegistersIsUntouched

### Requirement: Configuration import resolves a schema by slug within the target register's existing schema set

The system SHALL resolve, during `ImportHandler::importFromJson()`, an existing schema for each imported slug by matching only against the schema ids already attached (pre-import) to the register(s) this import's `components.registers.*.schemas` declares for that slug — via `SchemaMapper::findBySlugInIds()`.

When a match is
found, the existing schema MUST be updated in place (subject to the existing
version-gate and force-flag semantics). When no match is found within that
scope, a **new** schema MUST be created and attached to the importing
register(s), even when a schema with the same slug already exists elsewhere
(owned by a different register or application) — the importer MUST NOT bind to
or overwrite a schema outside the target register's own scope. A schema slug
with no register context in the current import (not declared by any register in
`components.registers.*.schemas`) retains the previous application-scoped (or,
without an application id, organisation-scoped) resolution as a fallback.

#### Scenario: Importing a slug owned by a different register creates the importer's own schema
- **GIVEN** a schema with slug `automation` already exists, referenced only by a
  different register's `schemas` id list
- **WHEN** the importing register's configuration imports its own schema
  definition with slug `automation`
- **THEN** a new schema is created and attached to the importing register
- **AND** the pre-existing `automation` schema (and the register that
  references it) is left completely unchanged
- @e2e exclude import/export service behaviour with no screen of its own (configuration import); asserted by ImportHandlerPerRegisterSlugUniquenessTest::testTwoRegistersImportingSameSlugGetDistinctSchemas

#### Scenario: Re-importing the same slug into the same register updates in place
- **GIVEN** a register already references a schema with slug `automation` (id
  N), created by a prior import
- **WHEN** the same register's configuration is re-imported with an updated
  definition for slug `automation`
- **THEN** schema id N is updated (not duplicated)
- **AND** the register's `schemas` id list still contains exactly one entry for
  that slug (id N)
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerPerRegisterSlugUniquenessTest::testReimportingSameSlugIntoSameRegisterUpdatesInPlace

### Requirement: No database-level uniqueness constraint scopes schema slugs

`openregister_schemas` SHALL NOT carry a database-level unique index over any
combination of `organisation`, `application`, and `slug`. The
`schemas_org_app_slug_unique` index (added by `Version1Date20260723000000`) MUST
be dropped by a migration that is idempotent (checks index existence before
dropping) and does not fail on, or modify, existing data. No replacement unique
index is added; slug uniqueness within a register's schema set is enforced
exclusively by the service-layer resolution described above. Register slug
uniqueness (`registers_org_app_slug_unique` on `openregister_registers`) is
unaffected by this requirement.

#### Scenario: Migration drops the coarse unique index idempotently
- **GIVEN** `openregister_schemas` carries the `schemas_org_app_slug_unique`
  index
- **WHEN** the migration runs
- **THEN** the index no longer exists on `openregister_schemas`
- **AND** running the migration again (index already absent) is a no-op that
  does not error
- **AND** no existing schema row is modified or deleted by the migration
- @e2e exclude a database migration (Version1Date20260726000000) with no screen; gap: no test runs the migration twice against a schema table

### Requirement: Seed metadata keys are not stored as data

A seed object under `x-openregister.seedData`, and an object listed under a
configuration's `components.objects`, carries its `uuid` and `slug` at the top
level. The importer SHALL use them for the idempotency lookup and set them as
the object's metadata, and SHALL remove them from the object's data before it
is written, unless the target schema declares a property of that name. For a
listed object an `@self.uuid` SHALL win over the top-level `uuid`. An import
MUST NOT make the storage layer report `uuid` or `slug` as discarded
undeclared properties.

#### Scenario: A schema that declares neither key
- **GIVEN** a seed object with top-level `uuid` and `slug` for a schema that
  declares neither property
- **WHEN** the seed data is imported
- **THEN** the stored object's uuid and slug metadata equal the seed's values
- **AND** the object's data holds neither `uuid` nor `slug`
- **AND** no "Discarding" warning names them
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedMetadataKeysTest::testUndeclaredUuidAndSlugAreNotStoredAsData

#### Scenario: A schema that declares slug
- **GIVEN** the same seed object for a schema that declares a `slug` property
- **WHEN** the seed data is imported
- **THEN** the object's data keeps `slug` and drops `uuid`
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedMetadataKeysTest::testADeclaredSlugStaysInTheData

#### Scenario: An object listed under components.objects
- **GIVEN** a configuration listing an object under `components.objects` with
  `@self.slug`, a top-level `uuid` and a top-level `slug`, for a schema that
  declares neither
- **WHEN** the configuration is imported and the object does not exist yet
- **THEN** the object is created under the listed uuid
- **AND** its data holds neither `uuid` nor `slug`
- @e2e exclude covered by tests/Unit/Service/Configuration/ImportHandlerComponentsObjectsIdentityTest.php::testTopLevelUuidAndSlugAreIdentityNotData (phpunit)

### Requirement: A remote configuration is read by its content, not its Content-Type

Fetching a configuration from a remote source (github, gitlab or url) SHALL try to decode the body as JSON and then as YAML whatever Content-Type the source answers with; the Content-Type SHALL only decide which is tried first. A body that decodes to neither SHALL be refused with 400 naming the Content-Type.

#### Scenario: a configuration on raw GitHub is previewed

- **GIVEN** a configuration with sourceType github and sourceUrl on raw.githubusercontent.com, which answers valid JSON as `text/plain; charset=utf-8`
- **WHEN** an administrator opens its preview
- **THEN** the preview lists what an import would change instead of answering "Failed to parse response body as JSON or YAML"
- @e2e exclude covered by tests/Unit/Service/Configuration/FetchHandlerTest.php::testFetchRemoteConfigurationReadsJsonServedAsTextPlain (phpunit; JSON served as text/plain; charset=utf-8 from raw.githubusercontent.com is decoded, so the preview has a configuration to compare)

### Requirement: An app configuration import MUST run under its own import job id

Every call to `importFromApp()` SHALL generate a fresh import job id (UUID v4) and SHALL
stamp it on every audit row written while the import runs, for created and for updated
objects alike. The stamp SHALL be cleared when the import ends, including when it throws,
and a stamp that was already active before the call (an outer import) SHALL be restored
rather than cleared. The import result SHALL carry the id as `importJobId` when the job was
recorded (see the next requirement), and `null` otherwise.

@e2e exclude Backend import path with no UI of its own; the consuming app's setup wizard owns the button. Asserted in tests/Unit/Service/Configuration/AppImportJobRecorderTest.php (testBeginStampsAndEndRestoresTheOuterScope) and tests/Unit/Service/Configuration/ImportHandlerImportJobTest.php (testImportFromAppStampsTheImportAndClearsTheStamp, testTheStampIsClearedWhenTheImportThrows). Covered by PHPUnit.

#### Scenario: Objects written by an app import carry the job id

- **GIVEN** an app calls `importFromApp()` with data holding seed objects
- **WHEN** the import creates two objects and updates one
- **THEN** the three audit rows MUST carry the same import job id
- **AND** after the call no import job id MUST be active

#### Scenario: A failing import does not leak its stamp

- **GIVEN** an app import that throws halfway
- **WHEN** the exception leaves `importFromApp()`
- **THEN** no import job id MUST be active afterwards

---
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\Configuration\ImportHandlerImportJobTest::testTheStampIsClearedWhenTheImportThrows and Service\Configuration\AppImportJobRecorderTest::testEndClearsTheStampWhenNoImportWasOuter

### Requirement: The job id of an app import that created objects MUST be recorded per app

After an app import, OpenRegister SHALL count the `create` audit rows carrying the job id.
When there is at least one, it SHALL append `{jobId, version, created, importedAt}` to the
list it keeps in its own app config for that app id (the `appId` passed to
`importFromApp()`, so `learniq` and `learniq.demo` keep separate lists). An import that
created nothing traceable SHALL NOT be recorded, so re-imports that only update or skip do
not grow the list. The list SHALL keep at most the 50 most recent jobs.

When the import wrote objects and no audit row at all carries the job id, OpenRegister
SHALL log a warning naming the app: the audit trail is off, so the import cannot be removed
by job. A silent empty list would read as "nothing to remove".

@e2e exclude Backend bookkeeping with no UI of its own. Asserted in tests/Unit/Service/Configuration/AppImportJobRecorderTest.php (testRecordAppendsAJobThatCreatedObjects, testRecordSkipsAJobThatCreatedNothing, testRecordWarnsWhenObjectsWereWrittenButNothingWasTraced, testRecordKeepsTheFiftyMostRecentJobs). Covered by PHPUnit.

#### Scenario: A first demo import is recorded

- **GIVEN** `importFromApp('learniq.demo', ...)` creates 405 objects with audit trails on
- **WHEN** the import returns
- **THEN** the `learniq.demo` list MUST hold one job with `created` 405
- **AND** the result's `importJobId` MUST be that job's id
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\Configuration\AppImportJobRecorderTest::testRecordAppendsAJobThatCreatedObjects and Service\Configuration\ImportHandlerImportJobTest::testImportFromAppStampsTheImportAndClearsTheStamp

#### Scenario: A re-import that only updates is not recorded

- **GIVEN** a second import of the same data whose objects all exist already
- **WHEN** it returns
- **THEN** the list MUST still hold one job
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\Configuration\AppImportJobRecorderTest::testRecordSkipsAJobThatCreatedNothing

#### Scenario: An untraceable import says so

- **GIVEN** audit trails are disabled and an import writes objects
- **WHEN** it returns
- **THEN** no job MUST be recorded
- **AND** a warning MUST be logged naming the app

---
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\Configuration\AppImportJobRecorderTest::testRecordWarnsWhenObjectsWereWrittenButNothingWasTraced

### Requirement: An app MUST be able to remove the objects its recorded imports created

`ConfigurationService::listImportJobs($appId)` SHALL return the recorded list for that app id.
`ConfigurationService::softDeleteAppImports($appId)` SHALL soft-delete, through
`ImportService::softDeleteByImportJobId()`, every object each recorded job created, and
SHALL run as a system operation, as the import did. A job whose report has no errors SHALL
be forgotten; a job with errors SHALL stay recorded so the removal can be retried or
finished with `occ`. The result SHALL name the app, list each job's report, and total the
soft-deleted objects and the errors.

Objects a job only updated SHALL NOT be removed: they existed before the import. Removal is
a soft delete, so an object can be restored from the trash. Who may remove is the calling
app's decision; this method is not reachable over HTTP.

@e2e exclude Backend service call; the consuming app's setup wizard owns the button. Asserted in tests/Unit/Service/ConfigurationServiceAppImportsTest.php (testSoftDeleteAppImportsRemovesEveryRecordedJobAndForgetsCleanOnes, testAJobWithErrorsStaysRecorded, testAnAppWithNoRecordedJobsRemovesNothing). Covered by PHPUnit.

#### Scenario: Removing an example set

- **GIVEN** `learniq.demo` has two recorded jobs that created 405 and 5 objects
- **WHEN** `softDeleteAppImports('learniq.demo')` runs
- **THEN** 410 objects MUST be soft-deleted
- **AND** the `learniq.demo` list MUST be empty afterwards
- **AND** the `learniq` list MUST be untouched
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\ConfigurationServiceAppImportsTest::testSoftDeleteAppImportsRemovesEveryRecordedJobAndForgetsCleanOnes

#### Scenario: A partial removal stays recorded

- **GIVEN** one object of a recorded job cannot be deleted
- **WHEN** `softDeleteAppImports()` runs
- **THEN** that job MUST stay in the list
- **AND** the result MUST name the object and the error

---
- @e2e exclude import bookkeeping with no screen of its own; asserted by phpunit:Service\ConfigurationServiceAppImportsTest::testAJobWithErrorsStaysRecorded

### Requirement: The HTTP rollback route MUST refuse an app import's job id

`POST` to the import rollback route SHALL answer `409` when the job id belongs to a
recorded app import, and SHALL delete nothing. Archival schemas refuse HTTP deletes, and an
app's example data spans archival and append-only schemas, so it leaves through the app's
own service call or through `occ openregister:objects:purge --import-job`, never through
HTTP. The response SHALL name those two paths. CSV and Excel import rollbacks SHALL keep
working unchanged.

@e2e exclude REST refusal with no UI surface; asserted in tests/Unit/Controller/RegistersControllerTest.php (testRollbackRefusesAnAppImportJob). Covered by PHPUnit.

#### Scenario: An admin tries to roll back a demo import over HTTP

- **GIVEN** a job id recorded for `learniq.demo`
- **WHEN** an administrator posts it to the rollback route
- **THEN** the response MUST be `409`
- **AND** no object MUST be deleted
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Controller\RegistersControllerTest::testRollbackRefusesAnAppImportJob

### Requirement: A stored seed object follows a higher shipped version @e2e exclude backend import path run by repair steps and occ, no UI: covered by PHPUnit

A seed object is an object listed in a configuration with a `@self.slug`. The
import SHALL find it by register, schema and slug. When the stored object
exists and the shipped `@self.version` is higher, the import SHALL update the
stored object to the shipped values. At the same or a lower version it SHALL
leave the object alone and count it as unchanged. Objects the configuration does
not list SHALL NOT be read or written.

The update SHALL store the shipped version on the object, so the next import
reads the seed as current. Any other update SHALL bump the patch version. A
version carried in `@self.version` SHALL count only for a save that runs
without RBAC (the import, an administrator, a system caller): a caller judged
by RBAC SHALL NOT set an object's version, so the seed channel cannot be
steered from the object API.

The import SHALL compare the shipped version with the version it LAST SHIPPED
for that seed, which it remembers apart from the object (per app id, never on
the object), not with the object's own version: every later save of the object
bumps its patch, so an edited seed would otherwise read as already current and
a changed shipped seed would never arrive. A seed stored before the import
remembered anything is compared with its stored version once, and remembered
at the version the file then ships.

#### Scenario: An upgraded instance receives the shipped case type

- **GIVEN** an instance holding the seed `woo-verzoek` at version `1`, without a handling team
- **WHEN** the app's configuration ships it at `1.4.7` with `handling.defaultGroup: behandelaars`
- **THEN** the stored object is updated to the shipped values
- **AND** its `@self.version` is `1.4.7`

#### Scenario: A seed edited on the instance still receives the next shipped version

- **GIVEN** a seed shipped at `1.4.7`, then saved once on the instance (its own version is now `1.4.8`)
- **WHEN** the configuration ships it at `1.4.8`
- **THEN** the stored object is updated to the shipped values, and `1.4.8` is remembered as the shipped version
- @e2e exclude covered by tests/Unit/Service/Configuration/ImportHandlerSeedObjectUpgradeTest.php::testASeedEditedOnTheInstanceStillReceivesTheNextShippedVersion (phpunit)

#### Scenario: A seed at the shipped version is left alone

- **GIVEN** an instance holding the seed at the shipped version
- **WHEN** the configuration is imported
- **THEN** the object is not saved and is counted under `unchanged.objects`
- @e2e exclude a backend import path run by repair steps and occ; asserted by phpunit:Service\Configuration\ImportHandlerSeedObjectUpgradeTest::testASeedAtTheSameVersionIsLeftAlone

### Requirement: A failed seed object is retried, named, and not forgotten @e2e exclude backend import path run by repair steps and occ, no UI: covered by PHPUnit

A listed object whose save fails SHALL be tried once more after every other
listed object of the import has been written. An object that fails again SHALL
be named in the result's `failed.objects` with its slug, register, schema, the
reason, and whether a save listener refused it.

When a save listener refused a listed object, the import SHALL NOT store its
content hash, so the next run imports again instead of fast-skipping. A failure
caused by the file itself SHALL NOT withhold the hash.

#### Scenario: A seed listed before the row it depends on

- **GIVEN** a case type listed before the flow it names, and a listener that refuses the case type while that flow is missing
- **WHEN** the configuration is imported
- **THEN** the flow is written, the case type is retried and saved
- **AND** `failed.objects` is empty and the content hash is stored
- @e2e exclude a backend import path run by repair steps and occ; asserted by phpunit:Service\Configuration\ImportHandlerSeedObjectUpgradeTest::testAStoredSeedUpdatesToTheShippedVersionAfterItsFlowIsWritten

#### Scenario: A listener keeps refusing

- **WHEN** a listener refuses a listed object on both attempts
- **THEN** `failed.objects` names it with `refusedByListener: true`
- **AND** the content hash is stored empty, so the next run imports again
- @e2e exclude a backend import path run by repair steps and occ; asserted by phpunit:Service\Configuration\ImportHandlerSeedObjectUpgradeTest::testAListenerRefusalWithholdsTheHashSoTheNextRunRetries

#### Scenario: The file itself is invalid

- **WHEN** a listed object fails schema validation on both attempts
- **THEN** `failed.objects` names it with `refusedByListener: false`
- **AND** the content hash is stored
- @e2e exclude a backend import path run by repair steps and occ; asserted by phpunit:Service\Configuration\ImportHandlerSeedObjectUpgradeTest::testAValidationFailureKeepsTheHash

### Requirement: An export of selected ids holds only those objects

The export endpoint SHALL accept `_ids`, as a list or as a comma-separated
string, and SHALL export only the objects with those ids, within what the
caller may read under RBAC and multitenancy. Without `_ids` the export SHALL be
unchanged.

#### Scenario: Two selected case types
- **GIVEN** a schema with 52 objects
- **WHEN** a caller requests `export?format=json&_ids[]=a&_ids[]=b`
- **THEN** the search behind the export SHALL be narrowed to the ids `a` and `b`
- @e2e exclude query narrowing with no screen of its own; asserted by phpunit:Service\ExportServiceSelectedIdsTest::testAListOfIdsNarrowsTheExport

#### Scenario: A comma-separated selection
- **GIVEN** the same schema
- **WHEN** a caller requests `export?format=csv&_ids=a,b`
- **THEN** the search SHALL be narrowed to the ids `a` and `b`
- @e2e exclude query narrowing with no screen of its own; asserted by phpunit:Service\ExportServiceSelectedIdsTest::testACommaSeparatedSelectionNarrowsTheExport

### Requirement: A seed object follows its shipped content, not only its version

The import SHALL remember, per seed object, the hash of the content it last shipped (`@self` excluded, key order ignored). When a re-import ships a seed whose version is not newer:
- if the shipped content differs from the remembered hash, the import SHALL write the shipped seed over the stored object;
- if it equals the remembered hash, the import SHALL keep every value the stored object holds, and SHALL add only the shipped fields it lacks;
- with no remembered hash, the import SHALL add only the shipped fields the stored object lacks (null or absent), and SHALL keep every value it holds.

A change to the rules an import writes by SHALL invalidate the app-level fast-skip once. The hash the fast-skip compares SHALL cover the configuration's `components` and its `x-openregister.seedData`, so a change to the seed data alone is imported.

#### Scenario: a status type gains its phase
- **GIVEN** a stored status type without `phase`, and no remembered hash
- **WHEN** the app ships the same version with `phase: Ontvangst`
- **THEN** the stored status type gets `phase: Ontvangst` and keeps its other values
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedObjectUpgradeTest::testASeedThatLacksAShippedFieldGainsIt

#### Scenario: changed content without a version bump
- **GIVEN** a remembered hash of the content shipped before
- **WHEN** the app ships different content at the same version
- **THEN** the seed is written
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedObjectUpgradeTest::testChangedShippedContentArrivesAtAnUnchangedVersion

#### Scenario: unchanged content
- **GIVEN** a remembered hash equal to the shipped content
- **WHEN** the app imports again
- **THEN** the stored object, edits included, is left alone
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ShippedSeedContentTest::testUnchangedContentLeavesAnEditedSeedAlone

#### Scenario: only the seed data changed
- **GIVEN** a configuration imported before, with the same version and the same `components`, whose `x-openregister.seedData` now holds one more object
- **WHEN** the configuration is imported again without `force`
- **THEN** the import is not skipped, and the new seed object is created
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerTest::testTheDefinitionHashCoversTheSeedData (the hash differs when the seed data differs, and the unchanged-configuration skip compares that hash)

#### Scenario: nothing changed
- **GIVEN** the same configuration, unchanged in every part
- **WHEN** it is imported again without `force`
- **THEN** the fast skip still fires and no component or seed is written
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerTest::testImportFromJsonStillSkipsWhenComponentsAndSeedDataAreUnchanged

The import SHALL remember a seed's content hash only after the seed is written, so a refused write is tried again on the next import.
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedObjectUpgradeTest::testUnchangedShippedContentIsNotWrittenAgain

#### Scenario: a refused write is tried again
- **GIVEN** a seed whose fill-in write the store refuses
- **WHEN** the app imports again
- **THEN** the import tries the fill-in again, because no hash was remembered for it
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedObjectUpgradeTest::testAFailedWriteIsNotRememberedAsShipped

### Requirement: A newer seed keeps the fields the administrator owns

A schema property marked `"x-openregister-administrator-owned": true` belongs
to the administrator, not to the app that ships the seed (a source's
`isEnabled`, a job's schedule). When the import writes a newer seed over a
stored object (a higher shipped version, or changed shipped content), it SHALL
keep the stored value of every such property and write the shipped value of
every other field. A property the stored object holds no value for (null or
absent) SHALL take the shipped value, and a fresh install SHALL get the shipped
values. The remembered shipped version and content hash SHALL be those of the
shipped seed, not of the object written. (integriq#2459)

#### Scenario: an upgrade leaves a source the administrator switched on, on
- **GIVEN** a stored source `github-api` at `1.0.0` that the administrator switched on (`isEnabled: true`), its schema marking `isEnabled` as the administrator's
- **WHEN** the app ships the source at `1.0.1` with `isEnabled: false` and a new `location`
- **THEN** the stored source gets the new `location` and keeps `isEnabled: true`
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedAdministratorOwnedTest::testANewerSeedKeepsTheAdministratorsSwitch

#### Scenario: changed content at the same version keeps the switch too
- **GIVEN** the same stored source and a remembered hash of older shipped content
- **WHEN** the app ships different content at `1.0.0`
- **THEN** the content is written and `isEnabled` stays `true`
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedAdministratorOwnedTest::testChangedContentAtTheSameVersionKeepsTheAdministratorsSwitch

#### Scenario: an unmarked field takes the shipped value
- **GIVEN** a schema that does not mark `isEnabled`
- **WHEN** the app ships the source at `1.0.1` with `isEnabled: false`
- **THEN** the stored source gets `isEnabled: false`
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerSeedAdministratorOwnedTest::testAnUnmarkedFieldTakesTheShippedValue

### Requirement: An export profile declares its field set, value mode and format (REQ-EXP-002)

An export profile SHALL be an object carrying a name, an ordered field
set, a value mode of `stored` or `rendered`, a format and an optional
filter, bound to a register and a schema. The field set SHALL be
independent of any saved view's columns. `stored` SHALL write values as
the object holds them; `rendered` SHALL write resolved relations, code
list labels and formatted dates as a surface would show them. The export
SHALL name its value mode in its own metadata.

#### Scenario: the monthly aanlevering has a fixed shape

- **GIVEN** a profile naming six fields in an order, and a saved view showing three different ones
- **WHEN** the profile is exported
- **THEN** the file holds the six fields in the profile's order
- @e2e exclude no screen of its own; asserted by phpunit:Service\Export\ExportProfileWriterTest::testTheMonthlyAanleveringHasTheProfilesShapeNotTheSchemas

#### Scenario: one file, one value mode, stated

- **GIVEN** a profile with value mode `rendered`
- **WHEN** it is exported
- **THEN** relations and code list values appear as labels, and the file's metadata names the mode

#### Scenario: a stored export keeps the codes

- **GIVEN** the same profile with value mode `stored`
- **WHEN** it is exported
- **THEN** the raw values are written, unresolved
- @e2e exclude the bytes of a profile export, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Export\ExportProfileWriterTest::testAStoredExportKeepsTheCodesAndTheRawTimestamp

### Requirement: A profile runs on a schedule and a whole-set extract runs as a bulk job (REQ-EXP-003)

An export profile SHALL be runnable on a schedule through the scheduled
report runner, using its owner's access. A profile with no filter and
every register in scope SHALL run as a background job through the bulk
action mechanism, writing one file per schema and reporting progress and
skips like any other bulk act.

#### Scenario: the datawarehouse extract runs overnight

- **GIVEN** a whole-set profile scheduled nightly
- **WHEN** it runs
- **THEN** one file per schema is produced and progress is readable while it runs

#### Scenario: a scheduled export uses its owner's access

- **GIVEN** a scheduled profile owned by a principal who may read half the register
- **WHEN** it runs
- **THEN** the file holds that half
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ScheduledReportServiceProfileRunTest::testAScheduledExportRunsAsItsOwner; gap: asserts the profile runs as the owner principal, not that the file holds only the readable half

### Requirement: Every export is recorded on the audit trail (REQ-EXP-004)

Each completed export SHALL write one audit entry naming the actor, the
profile, the row count and the time. A refused export SHALL also be
recorded, with the reason.

#### Scenario: an incident can be reconstructed

- **GIVEN** three exports taken in one week
- **WHEN** an administrator reads the audit trail
- **THEN** each names its actor, profile and row count

#### Scenario: the refusal is recorded too

- **GIVEN** a principal refused the export verb
- **WHEN** the trail is read
- **THEN** one entry names the refusal and its reason
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Export\ExportGateTest::testARefusalIsRecordedWithItsProfileRegisterAndSchema

### Requirement: A bundle uploaded by a register manager stays inside that register

A configuration bundle uploaded to a register by a caller who is not an administrator MUST hold only the schemas of that register and, optionally, that register itself. Any other register, schema or component MUST be refused with 403 before anything is written, and so MUST a schema that adds a `crossOrganisation: true` rule its stored form did not hold. The app id and the owner of the import MUST come from the server: the register's application and the signed-in user, never from the request or the bundle.

#### Scenario: A manager's bundle names another schema
- **GIVEN** a register manager who is not an administrator
- **WHEN** the manager uploads a bundle with a schema that is not in that register, or another register
- **THEN** the import MUST be refused with 403 and the importer MUST NOT run
- @e2e exclude covered by tests/Unit/Controller/RegistersControllerTest.php::testAManagersBundleWithAForeignSchemaIsRefused (phpunit)

#### Scenario: A manager's bundle adds a crossing
- **GIVEN** the same manager and a schema of that register
- **WHEN** the bundle gives the schema a new `crossOrganisation: true` rule
- **THEN** the import MUST be refused with 403
- @e2e exclude covered by tests/Unit/Controller/RegistersControllerTest.php::testAManagersBundleWithANewMarkerIsRefused (phpunit)

#### Scenario: A request names an app
- **GIVEN** an upload with an `appId` parameter or an `appId` key in the bundle
- **WHEN** the import runs
- **THEN** the importer MUST get the register's application as the app id
- @e2e exclude covered by tests/Unit/Controller/RegistersControllerTest.php::testABundleImportTakesAppIdAndOwnerFromTheServer (phpunit)

### Requirement: An import MUST NOT write its configuration into the log

A stack trace created while a configuration import runs MUST NOT carry the arguments of its frames. Every frame of an import holds the decoded configuration, and Nextcloud writes the arguments of a logged trace into its log, unabridged at the debug level, which `occ upgrade` always uses. The setting that withholds them MUST be in effect for the import only and MUST be put back afterwards, also when the import throws. Measured on an app with 538 schemas before this requirement: 6.8 MB a log entry, four entries a schema, and 895 of 901 seconds of the import spent writing them (#9945).

#### Scenario: A trace logged during an import
- **GIVEN** PHP running with `zend.exception_ignore_args` off
- **WHEN** an exception is created while `importFromApp()` or `importFromJson()` runs
- **THEN** its trace MUST hold the frames and MUST NOT hold their arguments
- @e2e exclude {process-level setting with no screen of its own; covered by TraceArgumentsTest}

#### Scenario: After the import
- **GIVEN** PHP running with `zend.exception_ignore_args` off
- **WHEN** the import has returned or thrown
- **THEN** the setting MUST be off again
- @e2e exclude {process-level setting with no screen of its own; covered by TraceArgumentsTest}

### Requirement: The second schema pass MUST write only what resolving references changed

A configuration import creates or updates every schema in a first pass and imports each again in a second, so a reference to a schema declared later in the file resolves. In the second pass a schema MUST NOT be written when the definition about to be written, references resolved, is identical to the definition the first pass of the same import wrote for it: no store write, no shipped baseline write, no changelog entry and no installer run. A schema the first pass did not write, because it was unchanged, MUST still be imported by the second pass as before. What the first pass wrote MUST NOT be remembered beyond the import's second pass, so an import of a single schema outside a run always writes.

#### Scenario: A schema without references
- **GIVEN** a configuration in which `product` references no other schema
- **WHEN** the configuration is imported
- **THEN** `product` MUST be written once
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerSecondPassTest}

#### Scenario: A schema referencing one declared after it
- **GIVEN** a configuration in which `order` references `customer`, declared after it
- **WHEN** the configuration is imported
- **THEN** `order` MUST be written in the first pass and again in the second, and MUST end up holding the id of `customer`
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerSecondPassTest}

### Requirement: A demo import onto installed registers MUST fill their own schemas

A configuration whose `x-openregister.type` is `mock` and whose registers all already exist MUST resolve each schema it ships among those registers' own schemas by slug. It MUST NOT create or update a schema and MUST NOT write the registers. A schema slug the registers do not hold MUST be reported as skipped and its objects MUST NOT be imported. A `mock` configuration naming a register that does not exist MUST import as any other configuration.

#### Scenario: Demo data under the app's demo id
- **GIVEN** app `filinq` installed register `filinq` with schemas `template` and `document`
- **WHEN** its mock configuration for register `filinq` is imported under app id `filinq.demo`
- **THEN** no schema MUST be created, the register's schema list and version MUST be unchanged, and its objects MUST be saved in the app's own `template` and `document` schemas
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerMockImportTargetTest}

#### Scenario: A slug the register does not hold
- **GIVEN** the same register and a mock configuration that also ships schema `unknownThing`
- **WHEN** it is imported
- **THEN** `unknownThing` MUST NOT be created, MUST count as one skipped schema, and its objects MUST NOT be imported
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerMockImportTargetTest}

#### Scenario: Demo data with a register of its own
- **GIVEN** no register `petstore-demo` exists
- **WHEN** a mock configuration for register `petstore-demo` is imported
- **THEN** the register and its schemas MUST be created as for any configuration
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerMockImportTargetTest}

### Requirement: A produced export is recorded as a run

Every export this platform produces SHALL be recorded as an export run
carrying its profile, its actor, its register and schema, its format, its
row count, the file it produced, when it was produced and when it expires.

The run SHALL be written by every export path: the API, the scheduled report
runner and the whole-dataset extract. An export that produces no run is a
copy of the register nobody can account for, and "who holds an export of
this register" is a question an administrator is asked rather than one they
choose to ask.

The data-subject bundle SHALL NOT be recorded here. `SubjectExport` has its
own lifecycle and its own legal clock, and a data subject's bundle does not
belong in an administrator's export list.

#### Scenario: A scheduled report writes a run

- **GIVEN** a scheduled report that delivers to the owner's Files
- **WHEN** the runner executes it
- **THEN** an export run SHALL be recorded naming the profile, the owner,
  the row count and the produced file
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ScheduledReportServiceProfileRunTest::testTheRunCopiesTheProfilesRetention; gap: only that a run is recorded with the retention; profile, owner, row count and file not asserted

#### Scenario: An AVG bundle is not an export run

- **GIVEN** a data-subject export bundle is generated
- **WHEN** an administrator lists export runs
- **THEN** the bundle SHALL NOT appear
- @e2e exclude OpenRegister has no export-runs screen (GET /api/exports is read by consuming apps); ExportRunsHaveAProducerTest lists every run producer; gap: no test asserts a data-subject bundle writes no run

---

### Requirement: An export expires, and the row outlives the file

An export profile SHALL declare a retention for the files it produces. A run
SHALL carry the expiry it was produced under, so a later edit to the profile
does not move an existing file's deadline without anybody deciding to.

A background job SHALL delete the file of an expired run and SHALL keep the
run. The fact that an export happened outlives the copy it made.

A profile that declares no retention SHALL keep its files, and a run
produced under it SHALL say so on the row rather than showing an empty
expiry.

#### Scenario: An expired export loses its file and keeps its row

- **GIVEN** an export run whose expiry has passed
- **WHEN** the sweep runs
- **THEN** the file SHALL be deleted
- **AND** the run SHALL still list, naming the actor, the row count and the
  expiry
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ExportRunRecorderTest::testTheSameRunLosesItsFileAndKeepsItsRow

#### Scenario: A profile edit does not move an existing deadline

- **GIVEN** an export run produced under a 30 day retention
- **WHEN** an administrator changes the profile to 7 days
- **THEN** the existing run SHALL keep its original expiry
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ExportRunRecorderTest::testTheStoredExpiryIsTheRetentionItWasProducedUnder; gap: no profile edit simulated

#### Scenario: A run whose file is already gone is not a failure

- **GIVEN** an expired run whose file a user already deleted
- **WHEN** the sweep runs
- **THEN** the sweep SHALL complete and SHALL NOT record an error

---
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ExportRunRecorderTest::testARunWhoseFileIsAlreadyGoneIsNotAFailure

### Requirement: Downloads are counted on the run

A download served from the register SHALL increment the run's own download
count.

The count SHALL be the run's and not only the file's. A file copied or moved
inside Files is no longer the thing the register handed out, so a count that
follows the file answers a different question from the one an administrator
asked.

#### Scenario: Two downloads of one export

- **GIVEN** an export run whose file has been downloaded twice from the
  register
- **WHEN** an administrator reads the run
- **THEN** its download count SHALL be 2

---

### Requirement: An exports area lists the runs

The platform SHALL offer a list of export runs, filterable by register,
schema, profile, actor and period, showing the row count, the format, the
expiry and the download count.

The list SHALL be scoped by the export verb: a principal sees the runs they
made, and an administrator sees every run. The scope SHALL be resolved
through the authorization layer that already answers who may read what,
never through a second rule written for this page.

An expired run SHALL be named as expired rather than rendered as a link to
nothing. A missing file and a file nobody produced look the same on a list,
and only one of them means the retention did its job.

#### Scenario: A handler sees their own exports

- **GIVEN** two principals who have each produced an export
- **WHEN** the first opens the exports area
- **THEN** they SHALL see their own run
- **AND** SHALL NOT see the second principal's run

#### Scenario: An expired run is named

- **GIVEN** an expired export run
- **WHEN** it is listed
- **THEN** it SHALL be shown as expired
- **AND** SHALL NOT offer a download
- @e2e exclude OpenRegister has no export-runs screen (GET /api/exports is read by consuming apps); asserted by ExportRunJsonTest::testIsExpiredAt and ExportRunsControllerTest::testAnExpiredDownloadCountsNothing

### Requirement: A register groups record types and moves as one unit

A register MUST hold a named set of schemas. The register MUST list its schemas, and an export
of the register MUST carry those schemas and, when asked, their records. Importing that export on
another instance MUST create the register with the same schemas.

#### Scenario: A register lists its record types
- **GIVEN** a register `meldingen` holding the schemas `melding` and `melder`
- **WHEN** a client requests `GET /api/registers/meldingen/schemas`
- **THEN** the response lists `melding` and `melder` and no other schema
- @e2e exclude a REST API read (GET /api/registers/{id}/schemas) with no screen of its own; asserted by RegistersControllerTest::testSchemasReturnsSchemasList and newman openregister-api-registers-schemas

#### Scenario: A register is shared as one file
- **GIVEN** the register `meldingen` with its two schemas and 40 records
- **WHEN** an administrator exports it with its records and imports the file on another instance
- **THEN** that instance has a register `meldingen` with the schemas `melding` and `melder` and 40 records

#### Scenario: A register's own Import takes an export of several of its schemas
- **GIVEN** the register `meldingen` with the schemas `melding` and `melder`, and an export of it with records of both
- **WHEN** an administrator imports that JSON file from the register's own Import, without choosing a schema
- **THEN** each record is saved into the register's schema its `@self.schema` names, matched among that register's schemas only
- **AND** a record naming a schema the register lacks is reported as unassigned and saved nowhere
- **AND** a file naming none of the register's schemas is refused with "JSON import requires a specific schema"

### Requirement: A configuration package is published to a GitLab repository

An administrator SHALL be able to publish a configuration package to a GitLab repository, as
they can to a GitHub repository. The package SHALL be written to the chosen project, branch and
path, and the configuration SHALL remember that GitLab source so a later import finds it.

#### Scenario: An administrator publishes to GitLab
- **GIVEN** a configuration `afval-meldingen` and a GitLab project the administrator may write to
- **WHEN** the administrator publishes it to that project on branch `main` at `configurations/afval-meldingen.json`
- **THEN** the file exists in the project with the exported configuration
- **AND** the configuration records the GitLab project, branch and path as its source
- @e2e exclude needs a GitLab project and a write token, an outside system the test stack does not run; asserted by ConfigurationControllerGitLabPublishTest::testAnAdministratorPublishesToAGitLabProject and GitLabHandlerPublishTest::testAFileThatIsNotOnTheBranchIsCreatedWithPost

#### Scenario: A second publish updates the same file
- **GIVEN** a configuration already published to GitLab
- **WHEN** the administrator publishes it again after a change
- **THEN** the file in the project holds the new content and no second file is made
- @e2e exclude needs a GitLab project and a write token, an outside system the test stack does not run; asserted by GitLabHandlerPublishTest::testASecondPublishUpdatesTheSameFileWithPut and ConfigurationControllerGitLabPublishTest::testASecondPublishReportsAnUpdateOfTheSameFile

### Requirement: Objects export as tab-separated values

`GET /api/objects/{register}/{schema}/export` SHALL accept `format=tsv` and SHALL return the same rows and columns as `format=csv`, separated by tabs, UTF-8 with a byte order mark, with a value quoted when it contains a tab, a line break or a double quote. The response SHALL be `text/tab-separated-values` with a file name ending in `.tsv`. The export dialog SHALL offer TSV, JSON and XML beside Excel and CSV.

#### Scenario: a data steward downloads TSV

- **GIVEN** schema `meldingen` with 45 records whose `status` is `afgehandeld`, one of them with a description containing a tab
- **WHEN** a signed-in data steward opens the export dialog on the register page, chooses TSV and exports with that filter
- **THEN** the browser saves `{register}_meldingen_{datetime}.tsv` with a header row and 45 data rows
- **AND** the record with the tab reads back as one row with the tab inside its quoted value

### Requirement: The public downloads what a schema grants it for export

The export route SHALL be reachable without a session. An anonymous caller SHALL be allowed to export a schema only when the schema's effective export grant includes the `public` principal: its `export` list when it declares one, otherwise its `read` list. Otherwise the answer SHALL be 401 with rule `not-public`. An anonymous export SHALL contain only the rows and columns the `public` principal may read, SHALL omit administration metadata columns, SHALL accept only `csv`, `tsv`, `json` and `xml`, and SHALL answer 406 for another format. Every anonymous export SHALL write an export audit row with actor `anonymous`.

#### Scenario: a visitor downloads published decisions as XML

- **GIVEN** schema `besluit` in register `publicaties` grants `read` and `export` to `public`, and 300 of its records are readable by the public
- **WHEN** an anonymous visitor calls `GET /api/objects/publicaties/besluit/export?format=xml&thema=milieu`
- **THEN** the response is 200 with `application/xml` holding only the public `milieu` decisions
- **AND** no property restricted to a group appears as an element
- **AND** the audit trail holds an export row with actor `anonymous`, format `xml` and the row count

#### Scenario: a schema that is readable but not exportable stays in place

- **GIVEN** schema `besluit` grants `read` to `public` and declares `export` as `["redactie"]`
- **WHEN** an anonymous visitor calls `GET /api/objects/publicaties/besluit/export?format=csv`
- **THEN** the response is 401 with rule `not-public` and no file
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Export\ExportRightServiceAnonymousTest::testAReadableButNotExportableSchemaIsRefused

#### Scenario: a rendered document is not an open format

- **GIVEN** the public schema `besluit`
- **WHEN** an anonymous visitor asks for `format=pdf`
- **THEN** the response is 406 naming `csv`, `tsv`, `json` and `xml`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Export\PublicExportServiceTest::testAPdfIsNotAcceptable

### Requirement: A public export is paged and rate limited

An anonymous export SHALL return at most 10,000 rows per response, SHALL honour `_page`, and SHALL send `X-Total-Count`, `X-Page`, `X-Pages` and, while more pages exist, a `Link` header with `rel="next"`. The route SHALL limit anonymous callers to 10 exports per minute per address. A signed-in export SHALL keep its current limits.

#### Scenario: a harvester walks a large table

- **GIVEN** 23,500 public records in schema `subsidie`
- **WHEN** a harvester calls `GET /api/objects/publicaties/subsidie/export?format=csv` without a session
- **THEN** the response holds 10,000 rows with `X-Total-Count: 23500`, `X-Page: 1`, `X-Pages: 3` and a `Link` to `_page=2`
- **AND** following the links returns the remaining 13,500 rows over two more responses
- @e2e exclude covered by tests/Unit/Service/Export/PublicExportServiceTest.php::testTheFirstPageOfALargeSetLinksToTheNext (phpunit; anonymous read, 10,000 rows, X-Total-Count 23500, X-Page 1, X-Pages 3, Link to _page=2) and tests/Unit/Service/Export/PublicExportServiceTest.php::testTheLastPageHoldsTheRestAndHasNoNextLink (phpunit)

### Requirement: An import leaves a durable record with an outcome per row (REQ-RCN-005)

An import SHALL write a run record carrying the file name, a fingerprint of
the file, the column mapping, the conflict policy, the actor, the moment,
and the counts of created, updated, skipped and refused rows. Each row SHALL
have an outcome on the run naming what happened to it and, where it was
skipped or refused, why, with the object it wrote or matched where there is
one. The run SHALL be readable after the import has finished, and its rows
SHALL be paged.

#### Scenario: last month's load is still readable

- **GIVEN** an import run that finished four weeks ago
- **WHEN** it is read
- **THEN** the file, the mapping, the policy, the actor and the counts are returned
- **AND** its rows are readable with their outcomes
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportRunRetentionTest::testNothingPastThePeriodPrunesNothing; gap: only that a run within the period is not pruned; reading file, mapping, policy, actor and rows not asserted

#### Scenario: a refused row says why

- **GIVEN** a run holding a row refused by the conflict policy
- **WHEN** that row is read
- **THEN** the reason names the policy and the objects it matched
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ConflictPolicyTest::testRefuseOnConflictRefusesAMatchAndCreatesOtherwise; gap: reason names the matched object but the policy name is not asserted

#### Scenario: the written object is reachable from the row

- **GIVEN** a run holding a row that created an object
- **WHEN** the row is read
- **THEN** it names the object it created
- @e2e exclude {an import run record with no screen of its own; asserted by phpunit:Service\Import\ImportRunRecordTest::testAWrittenRowNamesTheObjectItCreatedAndUpdated (the created and the updated row each carry the uuid of their object)}

### Requirement: The failed rows of an import are exportable and retryable (REQ-RCN-006)

The refused and skipped rows of a run SHALL be exportable in the shape they
were submitted, so they can be corrected and loaded again. A retry SHALL
create a new run naming the original as its cause, and SHALL NOT change the
original. Audit entries produced by a run SHALL name that run as their
cause.

#### Scenario: the corrections are loaded as their own run

- **GIVEN** a run with twelve refused rows, exported and corrected
- **WHEN** they are imported again
- **THEN** a new run is created naming the original as its cause
- **AND** the original run is unchanged
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportRunRecordTest::testARetryNamesTheOriginalRunAsItsCause; gap: original run unchanged not asserted

#### Scenario: the trail points back at the load

- **GIVEN** an object created by an import run
- **WHEN** its audit trail is read
- **THEN** the creating entry names the run as its cause
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportRunRecordTest::testEveryWriteOfACommitIsCausedByThatRun; gap: asserts the write-cause frame names the run, not the stored audit entry

### Requirement: Import detail is pruned while the run survives (REQ-RCN-007)

Per-row detail SHALL be pruned by the retention pass on an administered
period, and the run header with its counts SHALL survive the prune. A run
whose detail has been pruned SHALL say so rather than reading as a run with
no rows.

#### Scenario: an old run keeps its shape

- **GIVEN** a run whose per-row detail has passed the retention period
- **WHEN** the retention pass runs and the run is read afterwards
- **THEN** the header and the counts are returned
- **AND** the run reports that its row detail was pruned
- @e2e exclude a background retention pass, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Import\ImportRunRetentionTest::testAnOldRunLosesItsRowsAndKeepsItsHeaderAndCounts

### Requirement: Schema slugs are unique per application, not per organisation
The system SHALL scope schema and register slug-uniqueness by
`(organisation, application, slug)` rather than `(organisation, slug)`, so two
applications sharing one OpenRegister instance MAY each own a schema (or register)
with the same generic slug. The `Version1Date20260723000000` migration MUST replace
the `(organisation, slug)` unique indexes on `openregister_schemas` and
`openregister_registers` with `(organisation, application, slug)` indexes, and MUST
be idempotent (swap each index only when the old one is present and the new one is
absent).

#### Scenario: Two apps import a schema with the same slug
- **GIVEN** application `pipelinq` already owns a schema with slug `conversation`
- **WHEN** application `hermiq` imports its own schema with slug `conversation`
- **THEN** the database MUST accept both rows
- **AND** each schema MUST retain its own `application` (`pipelinq` and `hermiq`)
- **AND** neither schema's definition is overwritten by the other's import
- @e2e exclude configuration import by apps at install, no screen of its own; asserted by ImportHandlerPerRegisterSlugUniquenessTest::testTwoRegistersImportingSameSlugGetDistinctSchemas; gap: the application column of each row is not asserted

### Requirement: Schema import binds only to schemas the importing app owns
When `ImportHandler::importSchema()` runs with an application context, it MUST
resolve the existing schema by `(slug, application)` — an application only ever
updates a schema it owns. If a schema with the same slug exists but is owned by a
different application, the import MUST create the importing application's own schema
(and SHOULD log the foreign owner) rather than binding to or overwriting the foreign
schema. Imports without an application context (manual/UI single imports) retain the
historical global slug behaviour.

#### Scenario: Importing a slug owned by another app creates your own schema
- **GIVEN** slug `conversation` is owned by application `pipelinq`
- **WHEN** application `hermiq` imports a schema with slug `conversation`
- **THEN** a new schema owned by `hermiq` MUST be created
- **AND** `pipelinq`'s `conversation` schema MUST be left unchanged
- @e2e exclude configuration import by apps at install, no screen of its own; asserted by ImportHandlerForeignSeedSchemaTest::testAStaleSeedIsNotWrittenIntoAnotherAppsSchema and ImportHandlerPerRegisterSlugUniquenessTest::testTwoRegistersImportingSameSlugGetDistinctSchemas

### Requirement: A slug resolves within its register context
When an object operation carries a register context, `ObjectService` MUST resolve a
schema slug among the schemas that register references, so a generic slug resolves to
the schema the register owns rather than an arbitrary same-slug row from another
application. When the register does not reference a schema with that slug, resolution
MUST fall back to the global lookup so register-less callers are unaffected.

#### Scenario: Saving an object resolves the app's own schema
- **GIVEN** register `hermiq` references schema `conversation` owned by `hermiq`
- **AND** another application owns a different schema with slug `conversation`
- **WHEN** a caller does `saveObject(register: 'hermiq', schema: 'conversation')`
- **THEN** the object MUST be validated and stored against `hermiq`'s `conversation`
  schema, not the other application's
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by SchemaMapperScopedSlugTest::testAScopedSlugResolvesToTheRegistersOwnSchema; gap: resolution checked at mapper level, not through saveObject validation and storage

### Requirement: Re-import heals a register polluted with a foreign schema
When `ImportHandler` reconciles an application's auto-created register, it MUST prune
any referenced schema id that is shadowed by a freshly-imported schema sharing the
same slug, so a register that had a foreign application's same-slug schema bound into
it before this change is cleaned up on the next import.

#### Scenario: Re-import drops a foreign shadowed schema id
- **GIVEN** register `hermiq` still lists `pipelinq`'s `conversation` schema id
- **WHEN** `hermiq` re-imports and creates its own `conversation` schema
- **THEN** the register MUST list `hermiq`'s `conversation` schema id
- **AND** the register MUST NOT list `pipelinq`'s `conversation` schema id
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerUnshadowedSchemaIdsTest::testShadowedIdsArePrunedAndTheRestKept

### Requirement: A seed is never written into another app's schema its register does not list

When an import resolves a seed object's `@self.schema` slug, it SHALL skip the
seed with a warning when the register lists schemas, the resolved schema is not
among them, the schema names an owning application, and that application is
neither the importing app nor the register's own application. The same rule SHALL
apply to `components.objects`, to `@ref:` pre-resolution and to `seedData`.

#### Scenario: A stale seed resolves to another app's schema

- **GIVEN** stackiq is installed with its schema `organization` (application `stackiq`)
- **AND** opencatalogi's register `publication` lists `catalog` but not `organization`
- **WHEN** opencatalogi imports a seed `{register: publication, schema: organization, slug: default-org}`
- **THEN** the seed is skipped and counted in `skipped.objects`
- **AND** the sibling seed of schema `catalog` is saved
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerForeignSeedSchemaTest::testAStaleSeedIsNotWrittenIntoAnotherAppsSchema

#### Scenario: The app's own schema not yet linked

- **WHEN** opencatalogi imports a seed whose schema has application `opencatalogi` but is not yet in the register's list
- **THEN** the seed is saved
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerForeignSeedSchemaTest::testTheAppsOwnSchemaIsAcceptedBeforeItIsLinked

#### Scenario: A cross-app seed into a register that lists the schema

- **WHEN** an app seeds `{register: stackiq, schema: organization}` and register `stackiq` lists that schema
- **THEN** the seed is saved
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by ImportHandlerForeignSeedSchemaTest::testACrossAppSeedIntoARegisterThatListsTheSchemaIsAccepted

### Requirement: A schema keeps and serves its exportable flag

OpenRegister SHALL keep a schema's `exportable` flag when it arrives as
`configuration.exportable` or as a top-level `exportable`, on save and on
import, storing it once as `configuration.exportable`. Every schema read SHALL
return `configuration.exportable` and a top-level `exportable` with the same
value, false when unset.

#### Scenario: an administrator flags a schema exportable

- **GIVEN** an administrator editing schema `contract`
- **WHEN** the administrator saves it through `PUT /api/schemas/{id}` with `configuration: { "exportable": true }`
- **THEN** `GET /api/schemas/{id}` returns `configuration.exportable` true and top-level `exportable` true
- **AND** an index page with `allowExport` shows the Export menu for `contract`
- @e2e exclude covered in part by phpunit:OCA\OpenRegister\Tests\Unit\Db\Schema\SchemaExportableFlagScenarioTest::testAFlagSavedInConfigurationIsReadInConfigurationAndAtTheTopLevel (a schema saved with `configuration.exportable` true reads back with `configuration.exportable` and top-level `exportable` true). Not asserted: the index page's Export menu, which is rendered by the component library

#### Scenario: an app's register import keeps the flag

- **GIVEN** stackiq's register fragment that sets top-level `exportable: true` on schema `catalogContract`
- **WHEN** the register is imported
- **THEN** the stored schema has `configuration.exportable` true, and a read returns both places true
- @e2e exclude register import, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Configuration\SchemaExportableImportTest::testTheImportKeepsTheFlagAndServesItInBothPlaces

### Requirement: A column mapping is authored, saved and reusable (REQ-IPC-001)

An uploaded file's columns SHALL be mappable onto a schema's properties in
an authored mapping, with the first rows shown as they would be mapped. A
mapping SHALL be saveable under a name and reusable against another file
with the same columns. A mapping naming a property the schema does not
have SHALL be refused, naming the property.

#### Scenario: a monthly correction reuses last month's mapping

- **GIVEN** a saved mapping and a new file with the same columns
- **WHEN** the mapping is applied
- **THEN** the columns are mapped without being reassigned by hand

#### Scenario: an unknown property is refused

- **GIVEN** a mapping naming a property that no longer exists on the schema
- **WHEN** it is applied
- **THEN** it is refused, naming the property
- @e2e exclude a refusal of the import API, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Import\ImportPreviewLookupPackTest::testAMappingOntoAPropertyTheSchemaLostIsRefusedNamingIt and phpunit:OCA\OpenRegister\Tests\Unit\Service\Import\SchemaMappingCheckTest::testAnUnknownPropertyIsNamed

### Requirement: An import is previewed, and the write applies the preview (REQ-IPC-002)

An import SHALL be previewable. The preview SHALL report how many rows
would be created, updated, skipped and refused, with a reason for each
refused row, and SHALL write nothing. The write SHALL apply the decisions
the preview made. A file that changed since the preview SHALL be refused.
The preview SHALL run as a background job with progress.

#### Scenario: a migration is inspected before it lands

- **GIVEN** a file of two hundred rows against a register holding fifty of them
- **WHEN** it is previewed
- **THEN** the counts of created, updated, skipped and refused are reported and nothing is written
- @e2e exclude covered by tests/Unit/Service/Import/ImportPreviewServiceTest.php::testAMigrationIsInspectedBeforeItLands (phpunit)

#### Scenario: a changed file is refused
@e2e exclude covered by tests/Unit/Service/Import/ImportPreviewServiceTest.php::testAChangedFileIsRefusedAndNothingIsWritten (phpunit)

- **GIVEN** a preview taken of one file
- **WHEN** the write is requested with a different file
- **THEN** it is refused and nothing is written

### Requirement: A conflict policy is declared and a double match is refused (REQ-IPC-003)

An import SHALL declare a conflict policy of `create-only`,
`update-only`, `upsert` or `refuse-on-conflict`, and a match key. A row
that conflicts SHALL be handled by the declared policy. A row matching
more than one existing object SHALL be refused, naming the candidates,
whatever the policy. An import declaring no policy SHALL keep the current
upsert behaviour.

#### Scenario: a first migration refuses an unexpected match

- **GIVEN** policy `create-only` and a row matching an existing object
- **WHEN** the import runs
- **THEN** the row is refused with its reason, and the existing object is unchanged
- @e2e exclude covered by tests/Unit/Service/Import/ImportPreviewServiceTest.php::testAFirstMigrationRefusesAnUnexpectedMatch (phpunit)

#### Scenario: an ambiguous row is never resolved by guessing

- **GIVEN** a row whose key matches two objects
- **WHEN** the import runs under `upsert`
- **THEN** the row is refused, naming both objects
- @e2e exclude import decisions with no screen of their own; asserted by phpunit:Service\Import\ConflictPolicyTest::testARowMatchingTwoObjectsIsRefusedUnderEveryPolicy

### Requirement: A destruction writes a restorable copy first (REQ-IPC-004)

Before an object or a file is destroyed, the system SHALL write a
restorable copy to a configured location outside the application, and the
recorded destruction SHALL name that copy. A destruction whose copy cannot
be written SHALL NOT run, and the failure SHALL be reported.

#### Scenario: the archivaris has something to sign

- **GIVEN** an object due for destruction and a configured copy location
- **WHEN** it is destroyed
- **THEN** a copy exists at that location and the destruction record names it
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by DestructionCopyWriterTest::testTheCopyHoldsWhatARestoreNeeds; gap: destruction record naming the copy not asserted

#### Scenario: no copy, no destruction

- **GIVEN** a copy location that cannot be written to
- **WHEN** a destruction is attempted
- **THEN** it does not run and the failure names the location
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:BackgroundJob\DestructionListRunBehaviourTest::testNoCopyNoDestruction

### Requirement: The instance serialises and loads, without secrets (REQ-IPC-005)

The system SHALL serialise registers, schemas, objects, files and
configuration into a portable set, and SHALL load such a set into another
instance. Both SHALL run as background jobs with progress and a per-row
outcome. Secrets SHALL be excluded, and the serialisation SHALL record
that they were excluded so the absence is not read as their absence.

#### Scenario: an instance moves to another host

- **GIVEN** a serialised instance
- **WHEN** it is loaded into an empty instance
- **THEN** the registers, schemas, objects and files are present, with a per-row outcome reported
- @e2e exclude {an import job with no screen of its own; asserted by phpunit:Service\Import\InstanceSetLoaderTest::testALoadedSetReportsOneOutcomePerRow (register, schema and objects are loaded with one outcome per row) and phpunit:Service\Import\InstanceSetLoaderTest::testTheFilesAreWrittenToTheirObjectsAndAFailedFileIsNamed (the files land on their objects)}

#### Scenario: the file says the secrets are missing

- **GIVEN** an instance holding configured credentials
- **WHEN** it is serialised
- **THEN** no credential value is present and the set records that secrets were excluded
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by InstanceSetSerialiserTest::testAnInstanceWithCredentialsIsSerialisedWithoutThemAndSaysSo

### Requirement: A whole base from another product is imported as one job (REQ-IPC-006)

The system SHALL accept a base from another product (such as Airtable, Baserow or NocoDB) as one set of tables, either uploaded as that product's export archive or handed over by a source adapter, and SHALL import it in one job. From the set the system SHALL propose one register, one schema per table with a property per column and its type, and a relation for every link column between tables. The administrator SHALL confirm or change the proposal before anything is written. The objects SHALL then be imported through the preview and conflict policy of REQ-IPC-002 and REQ-IPC-003, with links resolved after every table is written, and the job SHALL report a per-table and per-row outcome.

#### Scenario: an exported base becomes a register

- **GIVEN** an Airtable base export with the tables `Projecten` and `Taken`, where `Taken.Project` links to `Projecten`
- **WHEN** a functional administrator uploads it, confirms the proposed schemas and runs the import
- **THEN** a register holds the schemas `projecten` and `taken`, and `taken.project` is a relation to `projecten`
- **AND** every imported task points at its imported project

#### Scenario: a link to a row that was not exported

- **GIVEN** a base export where one task links to a project missing from the export
- **WHEN** the import runs
- **THEN** that task is imported without the link and the outcome names the task and the missing project

### Requirement: An instance set can be encrypted with a passphrase or an export key

When an administrator serialises the instance, they SHALL be able to encrypt the set with a passphrase of at least 12 characters, stretched with Argon2id, or with an export key held in the credential broker. The set SHALL be written as authenticated chunks of XChaCha20-Poly1305 with a cleartext header that carries only the format, the key derivation parameters or the key fingerprint, and no instance name, count or date. A passphrase SHALL NOT be stored anywhere, including a background job's arguments.

#### Scenario: an administrator exports a register encrypted

- **GIVEN** register `zaken` holding a case titled `Kapvergunning Dorpsstraat 12`
- **WHEN** a functional administrator starts an instance export, chooses "Encrypt with a passphrase", enters and confirms a passphrase, and confirms the lost-key warning
- **THEN** the export job produces a file that starts with `ORSETENC1`
- **AND** the text `Kapvergunning Dorpsstraat 12` does not occur anywhere in the file
- **AND** no job argument, setting, audit row or log line contains the passphrase

### Requirement: A load checks the whole set before writing anything

Loading an encrypted set SHALL ask for the same passphrase or export key, SHALL decrypt and authenticate every chunk up to the final chunk before the load writes a single row, and SHALL refuse a set that was altered, truncated or opened with the wrong key with one message that does not say which of the three it was.

#### Scenario: a wrong passphrase writes nothing

- **GIVEN** an encrypted set and an empty receiving instance
- **WHEN** an administrator loads it with the wrong passphrase
- **THEN** the load is refused with "This file was changed or the key is wrong"
- **AND** the receiving instance holds no register, schema or object from the set
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Import\InstanceSetJobsTest::testAWrongPassphraseIsRefusedAndLoadsNothing

#### Scenario: a truncated file is not read as a smaller set

- **GIVEN** an encrypted set whose last 64 KiB were cut off in transfer
- **WHEN** an administrator loads it with the right passphrase
- **THEN** the load is refused and nothing is written
- @e2e exclude a property of the encrypted-set reader every load goes through; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Exchange\EncryptedSetRoundTripTest::testAMissingFinalChunkIsRefused and phpunit:OCA\OpenRegister\Tests\Unit\Service\Exchange\EncryptedSetRoundTripTest::testVerifyingWritesNothingAndRefusesBeforeAnyWrite

### Requirement: Export keys are kept in the credential broker

An administrator SHALL be able to create, rotate and delete export keys. An export key SHALL be a random 32-byte key stored as an organisation-scoped credential in the credential broker, shown once as a recovery string on creation, and never shown again. Creating, rotating, deleting and using a key SHALL each write an audit row that carries the key's fingerprint and never the key. A key SHALL only be usable by its own organisation.

#### Scenario: an administrator creates an export key

- **GIVEN** a functional administrator in the Open Register admin settings
- **WHEN** they create an export key in the "Export keys" section
- **THEN** the recovery string is shown once with the advice to store it elsewhere
- **AND** after a reload the section lists the key by fingerprint and creation date, without the recovery string

### Requirement: Field-encrypted values leave the instance only inside encryption

In an encrypted set, a property flagged for field-level encryption SHALL be written as its plaintext inside the encrypted stream and SHALL be re-encrypted with the receiving instance's key when loaded. In a plain set, such a property SHALL be omitted, and the set SHALL list each omitted schema and property.

#### Scenario: a protected field moves to a new host

- **GIVEN** schema `persoon` with property `bsn` flagged for field-level encryption, and one person
- **WHEN** an administrator exports encrypted and loads the set into a second instance with the right passphrase
- **THEN** reading the person on the second instance returns the `bsn` value
- **AND** the stored value on the second instance is an envelope of the second instance's key
- @e2e exclude the content of an export set and the stored value, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Exchange\EncryptedSerialisationTest::testTheRightPassphraseLoadsTheSetWithTheOpenedValue (the load hands the opened bsn to the import) and ProtectedFieldMovesHostTest::testTheLoadedValueIsStoredUnderTheSecondHostsKeyAndReadsBack (the write on the second host stores it as an envelope of that host's key, which that host reads back and the first cannot)

#### Scenario: a plain set says what it left out

- **GIVEN** the same schema
- **WHEN** an administrator exports without encryption
- **THEN** the set holds no `bsn` value and its manifest lists `persoon.bsn` as omitted because it is encrypted at rest
- @e2e exclude the content of an export set, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Exchange\EncryptedSerialisationTest::testAPlainSetLeavesFieldEncryptedValuesOutAndListsThem

### Requirement: The copy before a destruction can be required to be encrypted

The archival setting `destructionCopyEncryption` SHALL accept `off`, `when-key` and `required`, with `off` as the default. With `when-key` or `required` and a usable export key, the copy written before a destruction SHALL be encrypted with it, and the destruction record SHALL name the copy and the key's fingerprint. With `required` and no usable export key, the destruction SHALL NOT run and the report SHALL name the missing key.

#### Scenario: no key, no destruction

- **GIVEN** `destructionCopyEncryption` set to `required` and no export key for the organisation
- **WHEN** an approved destruction list is carried out
- **THEN** no record is destroyed and the report says the copy could not be encrypted because no export key exists
- @e2e exclude a background destruction run with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\BackgroundJob\DestructionListRunBehaviourTest::testRequiredEncryptionWithoutAKeyDestroysNothingAndTheReportNamesTheKey

### Requirement: The whole-base import screen follows its board (REQ-WBB-001)

The whole-base import screen SHALL offer the source as product tiles, show what each source table becomes in one table with rows and a remark, offer the board's options (saved views, update instead of duplicate, trial import of 100 rows), and show the running job's progress per table, as drawn in `screens-src/zuiddrecht/OrImport.dc.html`.

#### Scenario: an administrator sees what a base becomes before importing

- GIVEN an administrator has read a base with two tables, one linking to the other
- WHEN step 2 is shown
- THEN one row per source table names the type it becomes, its row count and that the link field becomes a relation
- AND no raw policy identifier is shown

#### Scenario: an administrator reads a NocoDB base with its id and a personal token

- GIVEN a NocoDB base with two tables, one linking to the other, and a personal API token that can read it
- WHEN an administrator chooses the NocoDB tile, fills in the address, the base id and the token, and reads the base
- THEN step 2 shows the same proposal an export of that base gives
- AND the token is used for that call only: it is not stored, not written to a file and not logged
- AND a token NocoDB refuses, or a base id it does not know, is answered with a 400 naming the base, not the token
- @e2e exclude the server reads a live NocoDB instance, an outside system the test stack does not run (the export-file path of the same screen is driven in import-base.spec.ts); asserted by NocoDbConnectionTest::testABaseReadOverItsConnectionReadsAsItsExport, NocoDbConnectionTest::testARefusedTokenIsNamedWithoutTheToken and NocoDbConnectionTest::testAnUnknownBaseIsNamed

#### Scenario: an administrator rolls a base import back within seven days

- GIVEN a whole-base import completed less than seven days ago and was not rolled back before
- WHEN an administrator chooses "Terugdraaien" on its task and confirms
- THEN the records the import created are deleted through the normal delete path
- AND records the import updated keep their new values, and the register and its types stay
- AND the task says how many records were removed and no longer offers the rollback

#### Scenario: a rollback after seven days, or a second one, is refused

- GIVEN a whole-base import that finished more than seven days ago, or was rolled back before
- WHEN its rollback is asked for
- THEN the server answers 400 with a reason and deletes nothing
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by BaseImportRollbackTest::testAfterSevenDaysItIsRefusedAndNothingIsDeleted; gap: second-rollback case and the HTTP 400 are in other tests

#### Scenario: the base's record views become saved views

- GIVEN an administrator has read a base whose table "Taken" has the views "Alle taken" (grid), "Per status" (kanban) and "Nieuwe taak" (form)
- WHEN step 2 is shown
- THEN the option to take over the views from the product as saved views shows the count 2
- WHEN the administrator imports with the option ticked
- THEN two private saved views named "Alle taken" and "Per status", owned by the administrator, list the objects of the new type "Taken"
- AND the task says how many views were saved

#### Scenario: attachments in a base become files on the imported objects

- GIVEN an administrator has read a base whose table "Projectdossiers" holds a 24-byte text file on one row and declares a 200 MB video on another
- WHEN step 2 is shown
- THEN the table's remark says its attachments become files, with their total size
- WHEN the administrator imports the base
- THEN each attachment of a created record is read from the export archive (or fetched from the product's address), scanned as every upload is scanned, and stored in that record's folder with its scan verdict
- AND the record's attachment property holds the file names
- AND an attachment larger than 100 MB, one the scan refuses, or one that cannot be read is skipped and named in the task, while the rest of the table is imported
- AND the task names per table how many files were stored and how many attachments were too large

#### Scenario: a history table becomes the audit trail of the records it describes

- GIVEN an administrator has read a base whose table "Statushistorie" has exactly one link field, to the table "Meldingen"
- WHEN step 2 is shown
- THEN "Statushistorie" is listed with its rows, the type "skipped" and the remark that it becomes the audit trail on "Meldingen"
- AND no type is proposed for it, and a link field "Meldingen" has back to it is left out
- WHEN the administrator imports the base
- THEN every history row becomes one audit trail entry on the imported record it links to, carrying the row's values and its source table
- AND a history row whose record was not imported is counted as skipped, and the task names per history table how many entries were written

### Requirement: An installation is seeded from an operator's mounted directory without the admin (REQ-SMD-001)

When `config.php` holds `openregister.seed_directory`, OpenRegister SHALL import every `*.json` file directly in that directory, in lexical order, through `ImportHandler::importFromJson()` as the system context with write cause `seed`. It SHALL do so from a repair step on install and upgrade, from a background job every five minutes when the SHA-256 over the directory's file names and contents differs from the last imported digest, and from `occ openregister:seed:import`. Registers, schemas and objects SHALL be matched by slug or uuid and updated or skipped, never duplicated. A file resolving outside the directory or larger than 50 MB SHALL be refused and named; a file that does not parse SHALL be named and the other files SHALL still be imported. When the setting is absent nothing SHALL happen. A path that is not absolute or not readable SHALL be reported as such and nothing imported.

#### Scenario: a fresh container comes up with the organisation's data
- **GIVEN** a new instance whose `config.php` names `/seed`, and a mounted `/seed` holding `10-registers.json` with a register and two schemas and `20-objects.json` with 25 objects
- **WHEN** the instance is installed and cron has run once
- **THEN** the register, both schemas and the 25 objects exist, created by `system` with cause `seed`, and nobody opened the admin
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by SeedDirectoryImporterTest::testFilesImportInLexicalOrder; gap: no install+cron path and no system/seed attribution asserted

#### Scenario: a restart does not duplicate

- **GIVEN** the seeded instance above
- **WHEN** the job runs again with the directory unchanged, and again after one object's title changed
- **THEN** the first run imports nothing and the second updates exactly one object
- @e2e exclude a background seed job with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Configuration\SeedDirectoryImporterTest::testASecondRunUpdatesOrSkips

#### Scenario: a symlink out of the directory is refused

- **GIVEN** `/seed/99-secrets.json` linking to `/etc/passwd`
- **WHEN** the seed runs
- **THEN** that file is refused and named, and the others import
- @e2e exclude a background seed job with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Configuration\SeedDirectoryImporterTest::testASymlinkOutsideTheDirectoryIsRefused

### Requirement: Every seed run reports what it did, and a partial run says it is partial (REQ-SMD-002)

Each seed run SHALL produce a report: the digest, the moment, and per file the counts of created, updated, skipped and failed registers, schemas and objects with each failure named (file, entity, slug, reason). The run status SHALL be `success` only when nothing failed, otherwise `partial`, or `failed` when nothing imported. The last report SHALL be returned by `GET /api/settings/seed` (administrator only), shown on the operations console, logged, and printed by the occ command, whose exit code SHALL be non-zero for `partial` and `failed`.

#### Scenario: a schema without a slug is named, not hidden
- **GIVEN** a seed file holding a schema with no slug and ten objects of a valid schema
- **WHEN** the seed runs
- **THEN** the report says `partial`, names the schema without a slug as failed and counts the ten objects as created, and the occ command exits non-zero
- @e2e exclude import/export service behaviour with no screen of its own (API, file format, CLI or background job); asserted by SeedReportTest::testASchemaWithoutASlugMakesTheRunPartial; gap: occ non-zero exit not asserted


## Current Implementation Status
- **Implemented:**
  - `ImportService` (`lib/Service/ImportService.php`) with `importFromCsv()` and `importFromExcel()` methods for batch import with ReactPHP optimization
  - `ExportService` (`lib/Service/ExportService.php`) with `exportToCsv()` and `exportToExcel()` methods with RBAC-aware header generation, relation name resolution, and multi-tenancy support
  - `Configuration/ImportHandler` (`lib/Service/Configuration/ImportHandler.php`) for importing OpenAPI 3.0.0 configuration data (registers, schemas, objects, workflows, mappings)
  - `Configuration/ExportHandler` (`lib/Service/Configuration/ExportHandler.php`) for exporting configurations to OpenAPI format with slug-based references
  - `Object/ExportHandler` (`lib/Service/Object/ExportHandler.php`) for coordinating export and import operations between controller and services
  - `SaveObjects` (`lib/Service/Object/SaveObjects.php`) with internal chunked processing for bulk operations (60-70% fewer DB calls, 2-3x faster)
  - `BulkRelationHandler` (`lib/Service/Object/SaveObjects/BulkRelationHandler.php`) for handling inverse relations during bulk import
  - `BulkValidationHandler` (`lib/Service/Object/SaveObjects/BulkValidationHandler.php`) for schema analysis caching and bulk validation
  - `ObjectsController::export()` endpoint returning `DataDownloadResponse` with CSV or XLSX
  - `ObjectsController::import()` endpoint accepting file upload with optional schema, validation, events, rbac, and multitenancy parameters
  - `BulkController` for API-based bulk object operations
  - SOLR warmup scheduling after import via `IJobList` and `SolrWarmupJob`
  - Deduplication efficiency reporting in import summaries
  - Multi-sheet Excel import with per-sheet schema matching
  - Two-pass UUID-to-name resolution in exports with pre-seeding optimization
  - Property-level RBAC enforcement on export columns via `PropertyRbacHandler`
  - Admin-only `@self.*` metadata columns in exports
- **NOT implemented:**
  - JSON and XML import formats (only CSV and Excel currently supported)
  - JSON, XML, and ODS export formats (only CSV and Excel currently supported)
  - JSON Lines (JSONL) export for very large datasets
  - Interactive column mapping UI (upload CSV, map columns to schema properties, preview)
  - Default values for unmapped properties during import
  - Progress tracking UI and polling endpoint for large imports
  - Downloadable error report CSV after import
  - Import template generation (downloadable CSV/Excel with headers, example data, and documentation)
  - Column selection for exports (`_columns` parameter)
  - Streaming export for datasets exceeding 10,000 rows
  - Scheduled/recurring imports from Nextcloud Files or external URLs
  - i18n of export headers and template documentation
  - Import rollback on critical failure (chunk-level transactions)
  - UTF-8 BOM for CSV export
- **Partial:**
  - CSV and Excel import/export is fully functional at the service level but lacks the full user-facing workflow (mapping, preview, validation reporting, progress)
  - Bulk operations exist with deduplication but without explicit upsert mode selection (skip/update/create options)
  - Relation reference validation during import not yet enforced
  - Validation during import is opt-in (`validation=false` by default) and uses SaveObjects infrastructure rather than full ValidateObject pipeline

## Standards & References
- **RFC 4180** -- CSV format specification
- **RFC 7464** -- JSON Text Sequences (JSONL/NDJSON)
- **ECMA-376 / ISO/IEC 29500** -- Office Open XML (XLSX) format
- **ISO/IEC 26300** -- Open Document Format (ODS)
- **PhpOffice/PhpSpreadsheet** -- PHP library for Excel/CSV/ODS file generation (already used)
- **UTF-8 BOM (U+FEFF)** -- Required for Excel CSV compatibility
- **Nextcloud QueuedJob (OCP\BackgroundJob\QueuedJob)** -- For async import processing
- **Nextcloud INotifier (OCP\Notification\INotifier)** -- For import completion notifications
- **OpenAPI 3.0.0** -- Configuration export/import format with `x-openregister` extensions
- **Nextcloud Files WebDAV** -- For import template storage and scheduled file imports

## Cross-References
- **mock-registers** -- Mock register JSON files use the same `ConfigurationService -> ImportHandler` pipeline for seed data import. The `components.objects[]` array follows the `@self` envelope format processed by this import pipeline.
- **data-sync-harvesting** -- The three-stage sync pipeline (gather, fetch, import) uses the import infrastructure for its final stage. Field mapping and transformation requirements overlap significantly with import mapping.
- **workflow-in-import** -- A `workflows` component in an import file is not deployed; the result and the export keep an empty `workflows` section for readers of the format.
- **workflow-engine-abstraction** -- Exported configurations include workflow definitions via `ExportHandler::exportWorkflowsForSchema()`.

## Specificity Assessment
- The spec is comprehensive with 15 requirements covering all requested areas: format support, bulk API, schema validation, error reporting, duplicate detection, progress tracking, export formats, export filtering, relation resolution, streaming, field mapping, rollback, templates, RBAC, i18n, configuration portability, and scheduled imports.
- The core import/export services are mature and production-ready with significant optimization (chunked processing, bulk relation handling, deduplication, two-pass name resolution).
- Primary gaps are in user-facing workflow (interactive mapping UI, progress UI, error report downloads) and format expansion (JSON, XML, ODS, JSONL).
- Open questions resolved: imports run synchronously by default with async support planned; references are resolved by UUID; export currently outputs all columns with column selection as a planned feature; no hard file size limit but chunk size adapts to complexity.

## Nextcloud Integration Analysis

**Status**: Partially Implemented

**Existing Implementation**: `ImportService` and `ExportService` provide CSV and Excel import/export at the service layer with comprehensive bulk optimization via `SaveObjects` (internal chunked processing), `BulkRelationHandler`, and `BulkValidationHandler`. Configuration import/export is handled by `Configuration/ImportHandler` and `Configuration/ExportHandler` using OpenAPI 3.0.0 format. Object-level export is available via `Object/ExportHandler`. The `ObjectsController` exposes `export()` and `import()` endpoints. RBAC is enforced via `PropertyRbacHandler` for column visibility and admin checks for metadata columns.

**Nextcloud Core Integration**: The import pipeline leverages `QueuedJob` (OCP\BackgroundJob\QueuedJob) for SOLR warmup scheduling after imports. Completion notifications should use `INotifier` (OCP\Notification\INotifier). File handling should integrate with Nextcloud Files (WebDAV) for import template storage, scheduled file imports, and export file delivery. The `IJobList` service is already injected into `ImportService` for background job management.

**Recommendation**: The core import/export services are solid and production-ready for backend operations. Priority enhancements should be: (1) Add JSON and XML import/export formats to match competitor feature parity, (2) Implement progress tracking with a polling endpoint for imports over 100 rows, (3) Add downloadable error report generation, (4) Implement import template generation per schema, (5) Add UTF-8 BOM to CSV exports for Excel compatibility. For streaming large exports, consider using `StreamResponse` or chunked transfer encoding rather than buffering in `ob_start()`. The existing `PropertyRbacHandler` integration is excellent and should be extended to import operations (rejecting writes to RBAC-protected properties for non-authorized users).

### Requirement: An import warns about x-property-rbac, which is not enforced

OpenRegister does not read `x-property-rbac`, at the schema level or on a
property. A configuration import SHALL accept a schema that declares it, and
SHALL add one entry per such schema to the import result's `warnings`
(`{family: 'property-rbac', schema, messages}`), naming each place it is declared
and telling the author to declare the rule as an `authorization` block with
`match` entries. When the schema has no `authorization` block the message SHALL
also say that every signed-in user of the organisation can read its objects. The
warning SHALL be logged as well. Decision (#4064, 8 Dec 2026): apps move to
native match rules, and the import warns on `x-property-rbac`.

#### Scenario: A schema with only x-property-rbac
- **GIVEN** a configuration whose schema `grade` declares `x-property-rbac` and no `authorization`
- **WHEN** it is imported
- **THEN** the schema is imported and the result's `warnings` hold a `property-rbac` entry for `grade` saying the rule is not enforced and every signed-in user can read its objects
- @e2e exclude an import warning with no screen of its own; asserted by phpunit:Service\Configuration\UnenforcedRbacDeclarationsTest::testEachPlaceIsNamedAndOpenReadsAreSaid

#### Scenario: A schema without the keyword
- **WHEN** a schema without `x-property-rbac` is imported
- **THEN** no `property-rbac` warning is added
- @e2e exclude an import warning with no screen of its own; asserted by phpunit:Service\Configuration\UnenforcedRbacDeclarationsTest::testASchemaWithoutTheKeywordGetsNoWarning

### Requirement: A migration record is matched on its provenance

The import preview SHALL accept a JSON source of integriq `MigrationRecord`s (`kind`, `data`, `provenance` `{provider, sourceIdentifier, readAt}`, `match` `{matchable}`) (openregister#4167). Each record SHALL be read as its `data`; its provenance SHALL travel with the row but SHALL NOT reach the schema. Under the reserved match key `@provenance` the engine SHALL match a record on its provenance through a ledger of which object each record became per destination register and schema, so a target schema needs no extra properties. A committed record SHALL be written to that ledger; the first write wins. A record whose kind has no stable key (`matchable: false`) SHALL match nothing under any match key and is only ever created. A row without provenance under `@provenance` SHALL be refused, never created.

#### Scenario: A first run creates and remembers
- **WHEN** a preview of MigrationRecords runs with match key `@provenance` and the ledger knows none of them
- **THEN** every record is decided as a create of its `data`
- **AND** on commit each written record is stored in the ledger with the object it became
- @e2e exclude import decisions with no screen of their own; asserted by phpunit:Service\Import\ImportPreviewProvenanceTest::testAMigrationRecordIsReadAsItsDataWithoutItsProvenance and Service\Import\ImportPreviewProvenanceTest::testACommittedRecordIsRememberedInTheLedger

#### Scenario: A second run updates the same objects
- **WHEN** the same records are previewed again with match key `@provenance`
- **THEN** each record is decided as an update of the object the ledger names
- @e2e exclude import decisions with no screen of their own; asserted by phpunit:Service\Import\ImportPreviewProvenanceTest::testARecordTheLedgerKnowsIsAnUpdateOfThatObject

#### Scenario: A record without a stable key
- **WHEN** a record carries `match.matchable: false`
- **THEN** it is decided as a create and is not written to the ledger
- @e2e exclude import decisions with no screen of their own; asserted by phpunit:Service\Import\ImportPreviewProvenanceTest::testARecordWithoutAStableKeyIsOnlyEverCreated

#### Scenario: A plain row under the provenance key
- **WHEN** a row without provenance is previewed with match key `@provenance`
- **THEN** the row is refused with a reason naming `@provenance`
- @e2e exclude import decisions with no screen of their own; asserted by phpunit:Service\Import\ImportPreviewProvenanceTest::testAProvenanceMatchOnAPlainRowIsRefused
