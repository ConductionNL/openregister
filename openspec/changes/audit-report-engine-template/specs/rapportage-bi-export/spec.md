## ADDED Requirements

### Requirement: OpenRegister ships its audit report as the template `audit`
OpenRegister MUST ship a report template with slug `audit` and app `openregister` whose data source is the audit trail. Rendered for a period and an optional user, it MUST give the total number of audit trail entries, the count per action and the ten most active objects, each ordered by count, largest first, then by key, and every entry as a row, newest first. Its figures MUST equal those of the audit report code it replaces for an administrator, except for the differences the change names. The audit report screen, route, exports and schedules MUST read the engine render of this template, and the rendering user's read rights MUST limit what is counted.

#### Scenario: The template gives the same figures
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Service\Audit\AuditReportEngineParityTest}
- GIVEN a fixture of audit trail entries and the figures the current audit report code produces for it
- WHEN the template `audit` renders through the engine for the same period and filters
- THEN every figure equals the old output, or the change names each deliberate difference

#### Scenario: The screen and the route read the engine
@e2e exclude {no screen reads the audit report; the engine route is asserted by phpunit:Architecture\RouteTableSnapshotTest and the template render by phpunit:Service\Audit\AuditReportEngineParityTest}
- GIVEN the audit report in openregister
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone
@e2e exclude {a source-tree property with no screen; asserted by phpunit:Architecture\RouteTableSnapshotTest (the route is gone from the snapshot)}
- GIVEN openregister main after this change
- WHEN the tree is searched for `AuditReportController`, `AuditReport`, `AuditReportFile` and `AuditReportServices`
- THEN they no longer exist, the route `/api/reports/audit` is removed or answers from the engine render, and gate-119's count for the app is not higher

### Requirement: An optional parameter without a value leaves its filter out
When a template is rendered without a value for an optional parameter that has no default, a filter whose value is that parameter's marker (`{"$param": "<name>"}`) MUST be left out, so the render is not narrowed by it. A marker naming a parameter the template does not declare MUST still be refused with 400.

#### Scenario: The audit template without a user
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportParametersTest::testAnOptionalParameterWithoutAValueLeavesItsFilterOut}
- GIVEN the template `audit`, whose `user` filter is the marker of the optional parameter `user`
- WHEN it is rendered without `user`, or with an empty `user`
- THEN the trail is not narrowed to an actor, as the old report without `userId`

## MODIFIED Requirements

### Requirement: The system MUST support audit report generation
The system MUST generate audit reports from the audit trail, showing who accessed, created, modified, or deleted which objects and when, as the report template `audit` rendered through the report engine (`POST /api/reports/generate` with `templateId: audit`). Only entries about objects the rendering user may read are counted or listed. The route `GET /api/reports/audit` and its own report code are removed.

#### Scenario: Generate audit report for a date range
@e2e exclude an HTTP contract (the engine render of template `audit`) with no screen of its own; asserted by PHPUnit (AuditReportEngineParityTest)
- **GIVEN** register `zaken` with audit trail data for March 2026
- **WHEN** a user renders the template `audit` with `dateRange` 2026-03-01 to 2026-03-31 and `format: xlsx`
- **THEN** the file MUST contain one row per readable audit trail entry with the columns created, action, object UUID, object name, user and the names of the changed fields
- **AND** the rows MUST be sorted newest first, the later id first at the same moment

#### Scenario: Audit report with action distribution chart
@e2e exclude covered by tests/Unit/Service/Audit/AuditReportEngineParityTest.php (phpunit)
- **GIVEN** audit data in the period
- **WHEN** the template `audit` renders
- **THEN** it MUST include the count per action and the ten most active objects, each ordered by count, largest first, then by key

#### Scenario: User activity audit report
@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportParametersTest.php (phpunit)
- **GIVEN** a user needs a report of all actions by user `medewerker-1`
- **WHEN** they render the template `audit` with the parameter `user` set to `medewerker-1`
- **THEN** the report MUST contain only audit trail entries for `medewerker-1`
