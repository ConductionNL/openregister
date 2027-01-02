# export-pdf-format Specification

## Purpose
TBD - created by archiving change export-pdf-format. Update Purpose after archive.
## Requirements
### Requirement: The system MUST support PDF export of register/schema object lists
`ExportService` SHALL expose `exportToPdf(?Register $register, ?Schema $schema, array $filters, ?IUser $currentUser): string`, returning raw PDF bytes. The method SHALL reuse the same column/data-extraction pipeline as `exportToExcel()`/`exportToCsv()` (`fetchObjectsForExport()`, `getHeaders()`, `identifyNameCompanionColumns()`, `resolveUuidNameMap()`, `getObjectValue()`, `resolveUuidsToNames()`), so PDF output has identical RBAC-filtered columns, multi-tenancy filtering, and relation-name resolution to the existing CSV/Excel formats. The rendered document SHALL be A4 landscape, and SHALL contain a header (register/schema title, export timestamp, object count), a striped data table with the selected columns, page numbers, and truncation of long cell values.

#### Scenario: Export a single schema's objects to PDF
- **GIVEN** register `meldingen-register` has schema `meldingen` with 12 objects and properties `titel`, `status`, `locatie`
- **WHEN** the user requests export with `format=pdf` for that register/schema
- **THEN** `ExportService::exportToPdf()` returns bytes beginning with the `%PDF` magic header
- **AND** the document is A4 landscape with a title section naming the register and schema, the export timestamp, and "12" as the object count
- **AND** the table contains one row per object with columns `id`, `titel`, `status`, `locatie` matching the same header set `getHeaders()` produces for CSV/Excel
- @e2e exclude a PDF export of the export service with no screen of its own; asserted by phpunit:Service\ExportServicePdfTest::testExportToPdfProducesValidPdfMagicBytes (the `%PDF` header), ::testExportToPdfIsMadeFromAnA4LandscapeDocumentOfTheObjects (A4 landscape page and the count of 12) and ::testBuildPdfSectionNamesTheSchemaCountsTheObjectsAndHasOneRowPerObject (title, timestamp, count, one row per object and the columns); also asserted end to end by ::testAnExportOfTwelveObjectsIsALandscapeTableWithOneRowEach (register, schema, count 12, the property columns as headers and one row per object)

#### Scenario: Column selection and property-RBAC parity with CSV/Excel
- **GIVEN** a schema property is hidden via `hideOnCollection: true` or denied by `PropertyRbacHandler::canReadProperty()` for the current user
- **WHEN** the same register/schema is exported to `pdf`, `csv`, and `excel` for that user
- **THEN** the hidden/denied property SHALL be absent from all three outputs' header sets identically
- @e2e exclude a column rule of the export service with no screen of its own; asserted by phpunit:Service\ExportServicePdfTest::testBuildPdfSectionOmitsHiddenOnCollectionProperties and ::testBuildPdfSectionOmitsPropertyDeniedByRbac (PDF), Service\ExportServiceTest::testExportToCsvSkipsHiddenOnCollectionProperties and ::testExportToCsvWithRbacRestrictions (CSV), and Service\ExportServiceTest::testExportToExcelSkipsHiddenOnCollectionProperties and ::testExportToExcelSkipsRbacRestrictedProperties (Excel)

#### Scenario: Empty result set still yields a valid PDF
- **GIVEN** a schema with zero matching objects for the given filters
- **WHEN** the user exports that schema to `format=pdf`
- **THEN** the system returns a well-formed PDF (`%PDF`-prefixed) containing the header section, an object count of 0, and a table with only the header row
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\ExportServicePdfTest::testExportToPdfEmptyResultSetStillYieldsValidPdf

#### Scenario: Register-level export without a schema renders one section per schema
- **GIVEN** register `zaken-register` has schemas `zaak` and `besluit`
- **WHEN** the user exports the register to PDF without specifying a schema
- **THEN** the PDF contains one table section per schema (mirroring `exportToExcel()`'s one-sheet-per-schema behaviour), each starting on a fresh page with its own title/count header
- @e2e exclude the export dialog always names a schema, so no screen asks for a register-level PDF, and rendering needs an office server; PHPUnit ExportServicePdfTest::testExportToPdfWithRegisterRendersOneSectionPerSchema

### Requirement: PDF export enforces a row-count cap to bound memory use
A PDF is laid out by the office server from one document holding every row, unlike the streaming CSV writer, so its cost grows with the row count. `ExportService::MAX_PDF_EXPORT_ROWS` SHALL be a public class constant set to `5000`. When the fetched object count (summed across all schema sections for a register-level export) exceeds this cap, `exportToPdf()` SHALL throw `OCA\OpenRegister\Exception\ExportTooLargeException` before any document is built or sent for conversion. Controllers exposing PDF export SHALL catch this exception specifically and return HTTP 400 with a structured JSON body identifying the actual row count and the limit — never a 500, and never a silently truncated PDF.

#### Scenario: Export request under the cap succeeds
- **GIVEN** a schema with 4,000 matching objects
- **WHEN** the user requests `format=pdf`
- **THEN** the export proceeds and returns a valid PDF
- @e2e exclude an export under the cap has no screen of its own and rendering needs an office server; asserted by phpunit:Service\ExportServicePdfTest::testGuardPdfRowCapAllowsExactlyAtCap (even exactly the cap is not refused) and ::testExportToPdfProducesValidPdfMagicBytes (the bytes start with %PDF)

#### Scenario: Export request over the cap is rejected with 400
- **GIVEN** a schema with 6,000 matching objects
- **WHEN** the user requests `format=pdf` via `GET /api/objects/{register}/{schema}/export`
- **THEN** the controller returns HTTP 400 with a JSON body containing `error`, the actual row count (6000), and the configured limit (5000)
- **AND** no document is built or converted (the guard runs immediately after the object fetch)
- @e2e exclude {an API refusal with no screen of its own; asserted by phpunit:Service\ExportServicePdfTest::testExportToPdfShortCircuitsBeforeRenderingWhenOverCap (over the cap throws with row count and limit before any document is built) and phpunit:Controller\ObjectExportControllerTest::testExportPdfTooLargeReturns400 (400 with error, rowCount 6000 and maxRows 5000)}

#### Scenario: Row cap applies to combined multi-schema register export
- **GIVEN** a register-level PDF export (no schema specified) whose schemas' object counts sum to more than 5,000
- **WHEN** the user requests `format=pdf`
- **THEN** the export is rejected with the same `ExportTooLargeException` → HTTP 400 mapping, using the combined count across all schema sections
- @e2e exclude a register-level PDF export has no screen (the dialog always names a schema) and needs over 5,000 objects; PHPUnit ExportServicePdfTest::testExportToPdfThrowsWhenCombinedMultiSchemaRowCountExceedsCap

### Requirement: PDF output is converted by an office server
openregister SHALL NOT render PDFs itself. It SHALL write the export (and a dashboard report) as an A4 ODT, with the first heading as document title and a "Page n / N" footer, and SHALL convert that ODT to PDF through Nextcloud's file conversion API (`OCP\Files\Conversion\IConversionManager`), which an office server provides: Collabora through richdocuments, or Euro-Office. `ExportService::isPdfAvailable()` SHALL report whether a registered provider converts ODT to PDF. When none does, PDF export and PDF reports SHALL throw `OCA\OpenRegister\Exception\OfficeServerRequiredException` before reading any objects, and controllers SHALL return HTTP 501 with `error: office_server_required` and a message naming the missing office server. The UI SHALL show that message; a PDF request SHALL never fail silently. PDF/A cannot be requested through the conversion API, so the PDF is plain PDF.

#### Scenario: PDF export without an office server
- **GIVEN** no installed app registers a conversion provider for ODT to PDF
- **WHEN** the user requests `GET /api/objects/{register}/{schema}/export?format=pdf`
- **THEN** the controller returns HTTP 501 with `error` `office_server_required` and a message naming Collabora and Euro-Office
- **AND** no objects are read
- @e2e tests/e2e/ci/export-pdf-dialog.spec.ts

#### Scenario: PDF export with an office server
- **GIVEN** richdocuments or Euro-Office registers a provider for ODT to PDF
- **WHEN** the user requests a PDF export
- **THEN** the PDF is the provider's conversion of an ODT holding the export table, so text in any script keeps its characters
- @e2e exclude the conversion is server-side with no screen of its own; asserted by phpunit:Service\ExportServicePdfTest::testRenderRowsToPdfConvertsAnOdtOfTheRows (the PDF is the converter's output of an ODT holding the title and a Polish name with its own characters)

### Requirement: PDF format is wired into the objects and register export endpoints
`ObjectsController::export()` (`GET /api/objects/{register}/{schema}/export`) and `RegistersController::export()` (`GET /api/registers/{id}/export`) SHALL accept `format=pdf` alongside their existing `csv`/`excel`/`json`/`configuration` values, returning a `DataDownloadResponse` with `Content-Type: application/pdf` and a `.pdf` filename following the same `{register}_{schema}_{timestamp}` naming convention already used for `.csv`/`.xlsx` downloads. `RegistersController::export()`'s `pdf` case SHALL require an explicit `schema` query parameter and return HTTP 400 when absent, mirroring the existing `csv` case's single-schema requirement. `RegistersController::importTemplate()` SHALL NOT gain a `pdf` option — it downloads a blank, re-importable header-only template, and PDF cannot round-trip back through the import endpoint the way its existing `xlsx`/`csv` outputs do.

#### Scenario: Objects export accepts format=pdf
- **WHEN** the user calls `GET /api/objects/{register}/{schema}/export?format=pdf`
- **THEN** the response is a `DataDownloadResponse` with `Content-Type: application/pdf`, a filename ending in `.pdf`, and a body starting with `%PDF`
- @e2e exclude an HTTP contract (Content-Type, file name) of GET /api/objects/{register}/{schema}/export that needs an office server to answer 200; an API check is Newman's job; PHPUnit ObjectExportControllerTest::testExportReturnsPdfDownloadResponse

#### Scenario: Register export accepts format=pdf with a schema
- **WHEN** the user calls `GET /api/registers/{id}/export?format=pdf&schema={schemaId}`
- **THEN** the response is a `DataDownloadResponse` with `Content-Type: application/pdf` and a `.pdf` filename
- @e2e exclude an HTTP contract of GET /api/registers/{id}/export that no screen calls with format=pdf and that needs an office server; PHPUnit RegistersControllerTest::testExportPdfWithSchemaSuccess

#### Scenario: Register export rejects format=pdf without a schema
- **WHEN** the user calls `GET /api/registers/{id}/export?format=pdf` with no `schema` parameter
- **THEN** the controller returns HTTP 400 with an error message stating that PDF export requires a specific schema, mirroring the existing `csv` case's behaviour
- @e2e exclude an API refusal no screen can provoke (no screen calls the register export with format=pdf); an API check is Newman's job; PHPUnit RegistersControllerTest::testExportPdfMissingSchemaReturns400

#### Scenario: Import template endpoint does not offer PDF
- **WHEN** the user calls `GET /api/registers/{id}/schemas/{schema}/import-template?format=pdf`
- **THEN** the controller returns its existing "Unsupported template format" 400 response (the allow-list stays `['xlsx', 'csv']`)
- @e2e exclude an API refusal of the import-template endpoint, which no screen asks for a PDF; PHPUnit RegistersControllerTest::testImportTemplateRejectsAnUnsupportedFormat

### Requirement: A PDF export carries the organisation's house style

When thematiq is installed and returns a document style profile for the
requesting user, a PDF export SHALL show the profile's logo in the header, use
its custom fonts where they can be embedded, colour the table header with its
primary colours, and print its footer lines and links on every page. Remote
loading SHALL stay off: every asset SHALL be embedded. Without a profile, the
export SHALL be the current layout, and a failure to read the profile SHALL
NOT fail the export.

#### Scenario: a municipality's export carries its logo and footer

- **GIVEN** a functional administrator who set a document logo and the footer line "Gemeente Hilversum, Dudokpark 1" in thematiq's Documents block
- **WHEN** a case handler exports the `vergunning` list as PDF through `GET /api/objects/{register}/vergunning/export?format=pdf`
- **THEN** every page of the file has the logo in the header and the footer line with the page number
- **AND** the table header uses the profile's primary colour

#### Scenario: without thematiq nothing changes

- **GIVEN** an instance without thematiq
- **WHEN** the same export runs
- **THEN** the file has the current layout and the export succeeds
- @e2e exclude the absence of an app on the instance, not drivable on the shared CI stack that has thematiq; asserted by phpunit:Service\ExportServicePdfTest::testWithoutAProfileTheExportKeepsThePlainLayout (no house-style profile: the plain layout, and the export succeeds)

### Requirement: A single record exports as a PDF

A user who may read a record SHALL be able to export that one record as a PDF from the record
page. The PDF SHALL list the record's fields with their labels and values, and SHALL leave out
every field the user may not read. It SHALL carry the house style when one is set, as a list
export does.

#### Scenario: A caseworker prints one case
- **GIVEN** a case `Z-2026-0042` with the fields `omschrijving`, `status` and `startdatum`
- **WHEN** a caseworker chooses "Export as PDF" on the record page
- **THEN** the browser saves a PDF that shows the three fields with their labels and values

#### Scenario: A hidden field stays out of the PDF
- **GIVEN** a case whose `bsn` field the caseworker may not read
- **WHEN** the caseworker exports the case as a PDF
- **THEN** the PDF does not contain the `bsn` field or its value
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\ExportServicePdfTest::testARecordExportsItsReadableFieldsAndLeavesOutAHiddenOne
