# data-import-export Delta: export-multi-scenario-wording

## MODIFIED Requirements

### Requirement: Export MUST support filtering and column selection

Export operations MUST respect the same filters, sort orders, and search queries available in the list view. Users MUST be able to select which columns to include in the export.

#### Scenario: Export with metadata filters
- **GIVEN** the export request includes filter `@self.owner=admin`
- **WHEN** `ExportService::fetchObjectsForExport()` processes the filter
- **THEN** the `@self.` prefix MUST be stripped and the filter applied as a metadata filter on the `owner` field
- **AND** only objects owned by `admin` SHALL appear in the export
- @e2e exclude query building with no screen of its own; asserted by phpunit:Service\ExportServicePropertyFilterTest::testAPropertyFilterNarrowsTheExport

#### Scenario: An administrator lifts the organisation boundary
- **GIVEN** an administrator exports with `_multi=false`
- **WHEN** the export fetches objects
- **THEN** `ObjectService::searchObjects()` SHALL be called with `_multitenancy: false`, so objects of every organisation are exported
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ExportServiceTest::testAnAdminMayLiftTheOrganisationBoundary

#### Scenario: A non-administrator stays inside the organisation
- **GIVEN** a user who is not an administrator exports with `_multi=false`
- **WHEN** the export fetches objects
- **THEN** `ObjectService::searchObjects()` SHALL be called with `_multitenancy: true`, so only objects of the user's own organisation are exported
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ExportServiceTest::testANonAdminExportStaysInsideTheOrganisation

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
