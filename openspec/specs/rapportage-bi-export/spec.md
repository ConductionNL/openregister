---
status: implemented
---
# Rapportage en BI Export

## Purpose

Provide a comprehensive reporting and business intelligence export layer for OpenRegister that enables government organisations to generate management reports, perform data aggregation queries, connect external BI tools, and satisfy Dutch public accountability requirements (WOO, jaarverslag, verantwoording). The system exposes a general-purpose aggregation API (count, sum, avg, min, max, count_distinct, group by) on top of the existing `MagicMapper` and `MagicStatisticsHandler` infrastructure, supports scheduled report generation via the `ReportRenderJob` daily TimedJob, produces exports in CSV, XLSX, ODS, HTML, and PDF formats via `ReportRenderService` (PhpSpreadsheet for spreadsheets, the office server for PDF), and provides GraphQL as the primary external-BI integration surface (Power BI, Tableau, Looker, Metabase all speak it via existing connectors). All reporting operations enforce RBAC via `PermissionHandler`, `MagicRbacHandler`, and `PropertyRbacHandler`, and respect multi-tenancy boundaries to guarantee data isolation between organisations.

**Tender demand**: 89% of analyzed government tenders require reporting and BI export capabilities. Key recurring requirements include management dashboards, KPI tracking, periodic status reports (wekelijkse voortgangsrapportage), WOO transparency reporting, and integration with existing BI tooling (Power BI, Tableau, QlikView).

**Out of scope (architectural decision):** OData v4 / ODBC endpoints. GraphQL covers the BI-tool integration use case for Power BI, Tableau, Looker, and Metabase via existing connectors. OData would duplicate GraphQL's surface for 4–6 weeks of parser + driver work. Operators who specifically need OData can run an OpenConnector mapping. Documented in the original change's `design.md` § "What we are NOT building".
## Requirements
### Requirement: The system MUST provide a general-purpose aggregation API
REST API endpoints MUST support aggregation queries with `count`, `sum`, `avg`, `min`, and `max` metrics, `groupBy` for categorical breakdowns, `interval` for time-series bucketing, and `having` for post-aggregation filtering. The aggregation engine SHALL leverage SQL-level `GROUP BY` queries via `MagicMapper` for database-backed schemas and delegate to Solr/Elasticsearch facet aggregations when a search backend is configured. This extends the existing `MagicStatisticsHandler::getStatistics()` and `MagicFacetHandler` infrastructure with a user-facing API.

#### Scenario: Count objects grouped by a categorical property
@e2e exclude an HTTP contract (JSON counts per status from GET /api/objects/{register}/{schema}/aggregate?groupBy=status&metric=count, run as SQL GROUP BY under RBAC) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` with schema `meldingen` containing objects with `status` values: nieuw (30), in_behandeling (45), afgehandeld (125)
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/aggregate?groupBy=status&metric=count`
- **THEN** the response MUST return `{"results": [{"status": "nieuw", "count": 30}, {"status": "in_behandeling", "count": 45}, {"status": "afgehandeld", "count": 125}], "total": 200}`
- **AND** the query MUST execute as a SQL `GROUP BY` on the magic table column (not application-level iteration)
- **AND** RBAC filtering via `MagicRbacHandler` MUST be applied before aggregation

#### Scenario: Sum a numeric property grouped by category
@e2e exclude an HTTP contract (null-skipping sum per category and metric/field echo from GET /api/objects/{register}/{schema}/aggregate?metric=sum) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `subsidies` with objects containing `bedrag` (number) and `categorie` (string) properties
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/aggregate?groupBy=categorie&metric=sum&field=bedrag`
- **THEN** the response MUST return the sum of `bedrag` per `categorie`
- **AND** null values in `bedrag` MUST be excluded from the sum (SQL `SUM` semantics)
- **AND** the response MUST include `"metric": "sum"` and `"field": "bedrag"` for self-documentation

#### Scenario: Time-series aggregation with monthly interval
@e2e exclude an HTTP contract (gap-filled ISO month buckets from GET /api/objects/{register}/{schema}/aggregate?interval=month) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with objects created over the past 12 months
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/aggregate?groupBy=@self.created&interval=month&metric=count`
- **THEN** the response MUST return monthly counts for each of the past 12 months
- **AND** months with zero objects MUST still appear in the response with `count: 0` (gap filling)
- **AND** the date labels MUST use ISO 8601 format (`2026-01`, `2026-02`, etc.)

#### Scenario: Multiple metrics in a single request
@e2e exclude an HTTP contract (count, sum and avg per row from GET /api/objects/{register}/{schema}/aggregate?metric=count,sum,avg) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `facturen` with numeric property `bedrag`
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/aggregate?groupBy=status&metric=count,sum,avg&field=bedrag`
- **THEN** each result row MUST include `count`, `sum`, and `avg` values
- **AND** the response format MUST be `{"results": [{"status": "betaald", "count": 50, "sum": 125000.00, "avg": 2500.00}, ...]}`

#### Scenario: Aggregation with filters applied
@e2e exclude an HTTP contract (search-style filters narrowing GET /api/objects/{register}/{schema}/aggregate) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with 200 objects across three statuses
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/aggregate?groupBy=locatie&metric=count&status=nieuw`
- **THEN** the aggregation MUST only include objects where `status = nieuw`
- **AND** the same filter syntax used in `ObjectService::searchObjects()` MUST be accepted

### Requirement: The system MUST support configurable report templates
Administrators MUST be able to define report templates that specify data sources (register, schema, filters), layout sections (title, summary statistics, data table, charts), output format (PDF, Excel, CSV), and branding (logo, header/footer text, organisation name). Report templates SHALL be stored as OpenRegister objects in a dedicated `report-templates` schema, making them versionable and exportable via the standard configuration pipeline.

#### Scenario: Create a report template via API
- **GIVEN** an administrator with write access to the `report-templates` schema
- **WHEN** they create a template object with: `{"name": "Wekelijks Meldingen Rapport", "dataSource": {"register": "zaken", "schema": "meldingen", "filters": {"status!": "afgehandeld"}}, "sections": ["summary", "statusBreakdown", "dataTable"], "format": "pdf", "branding": {"logo": "/apps/theming/logo", "organisatie": "Gemeente Utrecht"}}`
- **THEN** the template MUST be stored and retrievable via the standard objects API
- **AND** the template MUST be usable by the report generation endpoint

#### Scenario: Render a report from a template
@e2e exclude an HTTP contract (POST /api/reports/generate returning or storing a template PDF) with no screen of its own; asserted by PHPUnit
- **GIVEN** report template `Wekelijks Meldingen Rapport` exists
- **WHEN** the API receives `POST /api/reports/generate` with `{"templateId": "<uuid>", "dateRange": {"from": "2026-03-01", "to": "2026-03-07"}}`
- **THEN** the system MUST query `meldingen` objects matching the template filters and date range
- **AND** generate a PDF with the configured sections and branding
- **AND** return the PDF as a downloadable file or store it at a configured Nextcloud Files path

#### Scenario: Template with custom summary statistics
- **GIVEN** a template configured with summary section containing: total count, status breakdown (pie chart data), average handling time
- **WHEN** the report is generated
- **THEN** the summary section MUST display the aggregated statistics computed via the aggregation API
- **AND** the status breakdown MUST include both counts and percentages

### Requirement: The system MUST support scheduled report generation
Reports MUST be configurable to run on a cron schedule and be delivered via Nextcloud notifications, stored in Nextcloud Files, or sent via email through n8n workflow integration. Scheduled reports SHALL use Nextcloud `TimedJob` infrastructure. This builds on the `BackgroundJob` pattern already used by `SolrNightlyWarmupJob` and `ConfigurationCheckJob`.

#### Scenario: Schedule a weekly status report
- **GIVEN** a report template `Wekelijks Meldingen Rapport` with schedule: every Monday at 08:00
- **AND** delivery target: Nextcloud Files path `/Reports/Meldingen/`
- **WHEN** the Nextcloud cron runs on Monday at 08:00
- **THEN** a `ScheduledReportJob` (extending `TimedJob`) MUST generate the PDF report with current data
- **AND** store the file at `/Reports/Meldingen/meldingen_2026-03-16.pdf`
- **AND** send a Nextcloud notification to the report owner via `INotifier`

#### Scenario: Schedule a daily CSV export for data warehouse
- **GIVEN** a scheduled export configured for schema `meldingen`, format CSV, schedule daily at 02:00
- **AND** delivery: Nextcloud Files path `/DataWarehouse/meldingen/`
- **WHEN** the scheduled job triggers at 02:00
- **THEN** `ExportService::exportToCsv()` MUST generate the CSV with all current objects
- **AND** the filename MUST include the date: `meldingen_2026-03-19.csv`
- **AND** previous exports MUST be retained according to the configured retention period (default: 90 days)

#### Scenario: Scheduled report with email delivery via n8n
- **GIVEN** a scheduled report with delivery target `email` and recipients `management@gemeente.nl`
- **AND** an n8n workflow is configured for report email delivery
- **WHEN** the scheduled job triggers
- **THEN** the system MUST generate the report and trigger the n8n workflow with the report file as payload
- **AND** the n8n workflow SHALL handle SMTP delivery (OpenRegister does not manage SMTP directly)

#### Scenario: Report retention management
- **GIVEN** a scheduled report configured with retention period of 52 weeks
- **AND** 60 weekly reports have accumulated in Nextcloud Files
- **WHEN** the retention cleanup runs
- **THEN** reports older than 52 weeks MUST be deleted from Nextcloud Files
- **AND** the 52 most recent reports MUST be preserved
- **AND** a log entry MUST record how many reports were cleaned up

### Requirement: The system MUST support export in CSV, Excel, PDF, and ODS formats
Register objects MUST be exportable in CSV (already implemented via `ExportService::exportToCsv()`), Excel XLSX (already implemented via `ExportService::exportToExcel()`), PDF (new), and ODS (new) formats. The existing `ExportHandler` SHALL be extended with `exportToPdf()` and `exportToOds()` methods. PDF generation SHALL delegate to an office server through Nextcloud's file conversion API.

#### Scenario: Export filtered results to CSV
@e2e exclude an HTTP contract (row count, UTF-8 BOM and filename of a filtered GET /api/objects/{register}/{schema}/export?format=csv; the Export objects dialog sends no filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** 200 `meldingen` objects, 45 with status `afgehandeld`
- **AND** the user has applied filter `status=afgehandeld`
- **WHEN** the user exports to CSV format via `GET /api/objects/{register}/{schema}/export?format=csv&status=afgehandeld`
- **THEN** `ExportService::exportToCsv()` MUST generate a CSV with exactly 45 data rows
- **AND** the CSV MUST use UTF-8 encoding with BOM for Excel compatibility
- **AND** the filename MUST follow pattern `{register}_{schema}_{datetime}.csv` (as implemented in `ExportHandler::export()`)

#### Scenario: Export to Excel with relation name resolution
- **GIVEN** schema `taken` with property `toegewezen_aan` referencing `medewerkers` via UUID
- **WHEN** the user exports to XLSX format
- **THEN** the XLSX MUST include both the UUID column (`toegewezen_aan`) and the companion name column (`_toegewezen_aan`) as implemented in `ExportService::identifyNameCompanionColumns()`
- **AND** names MUST be resolved via the two-pass bulk approach in `ExportService::resolveUuidNameMap()`
- **AND** admin users MUST see `@self.*` metadata columns (per `ExportService::getHeaders()` admin check)
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ExportServiceGapTest::testExportToExcelAddsRelationCompanionColumns (uuid column plus its _companion), phpunit:Service\ExportServiceTest::testExportToExcelResolvesUuidNames and ::testExportPreSeedsNameMapFromLoadedObjects (names resolved in bulk, pre-seeded from the loaded objects), phpunit:Service\ExportServiceGapTest::testExportToExcelWithAdminUserAddsMetadata (@self.* columns for an admin)

#### Scenario: Export to PDF as a formatted report
- **GIVEN** 25 `vergunningen` objects filtered by date range Q1 2026
- **WHEN** the user exports to PDF
- **THEN** the system MUST generate a formatted PDF document containing:
  - Report title, generation timestamp, and applied filters
  - Summary statistics: total count (25), status breakdown with counts and percentages
  - Paginated data table with key properties (respecting `PropertyRbacHandler` column visibility)
- **AND** the PDF MUST support A4 landscape orientation for wide tables
- **AND** page numbers MUST appear in the footer

#### Scenario: Export to ODS (Open Document Spreadsheet)
- **GIVEN** schema `meldingen` with 100 objects
- **WHEN** the user exports to ODS format
- **THEN** `PhpSpreadsheet\Writer\Ods` MUST generate the file with the same headers and data as the XLSX export
- **AND** the Content-Type MUST be `application/vnd.oasis.opendocument.spreadsheet`
- **AND** relation name resolution and RBAC filtering MUST be identical to the Excel export path
- @e2e exclude covered by tests/Unit/Controller/ObjectExportControllerTest.php::testExportReturnsOdsWithTheSameSheetAsExcel (phpunit)

#### Scenario: Export entire register to multi-sheet Excel
<!-- @e2e exclude covered by PHPUnit ExportServiceTest::testExportToExcelWithRegisterExportsAllSchemas (one sheet per schema, titled with the slug) and ::testExportToCsvThrowsForMultipleSchemas (CSV refuses a multi-schema export). DRIFT: there is no ODS exporter, so the ODS clause is not asserted (phpunit). -->
- **GIVEN** register `gemeente-register` with schemas `personen` (500 objects) and `adressen` (800 objects)
- **WHEN** the user exports the register without specifying a schema
- **THEN** `ExportService::exportToExcel()` SHALL create one sheet per schema (per existing `populateSheet()`)
- **AND** each sheet title MUST be the schema slug
- **AND** CSV and ODS formats MUST reject multi-schema export with an appropriate error message

### Requirement: The system MUST provide chart data API endpoints for frontend visualization
Dedicated API endpoints MUST return data in a format optimized for chart rendering (labels + series arrays), extending the existing `MagicStatisticsHandler::getRegisterChartData()` and `MagicStatisticsHandler::getSchemaChartData()` methods with user-configurable chart queries. These endpoints power the built-in-dashboards spec and provide data for custom frontends.

#### Scenario: Bar chart data for status distribution
@e2e exclude an HTTP contract (labels/series JSON from GET /api/objects/{register}/{schema}/chart?type=bar) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with objects across 5 status values
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/chart?type=bar&groupBy=status&metric=count`
- **THEN** the response MUST return `{"labels": ["nieuw", "in_behandeling", "wacht_op_info", "afgehandeld", "gesloten"], "series": [{"name": "count", "data": [30, 45, 12, 125, 8]}]}`
- **AND** the format MUST be directly consumable by Chart.js or Apache ECharts

#### Scenario: Time-series line chart data
@e2e exclude an HTTP contract (gap-filled monthly series from GET /api/objects/{register}/{schema}/chart?type=line) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with objects created over the past 6 months
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/chart?type=line&groupBy=@self.created&interval=month&metric=count`
- **THEN** the response MUST return monthly labels and a series with monthly counts
- **AND** gap-filled months (zero objects) MUST be included for continuous chart rendering

#### Scenario: Pie chart with percentage calculation
@e2e exclude an HTTP contract (counts plus percentages from GET /api/objects/{register}/{schema}/chart?type=pie) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with 200 objects across 4 categories
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/chart?type=pie&groupBy=categorie&metric=count`
- **THEN** the response MUST include both absolute counts and percentages
- **AND** format: `{"labels": ["Openbare ruimte", "Verkeer", "Afval", "Overig"], "series": [80, 60, 40, 20], "percentages": [40.0, 30.0, 20.0, 10.0]}`

### Requirement: The system MUST support cross-register reporting
Reports and aggregation queries MUST be able to span multiple registers and schemas in a single query, enabling organisation-wide KPI dashboards. Cross-register queries SHALL execute individual aggregations per register-schema pair and merge results, leveraging the `MagicStatisticsHandler::getAllRegisterSchemaPairs()` discovery mechanism.

#### Scenario: Organisation-wide object count across all registers
@e2e exclude an HTTP contract (total and per-register breakdown from GET /api/reports/aggregate) with no screen of its own; asserted by PHPUnit
- **GIVEN** 3 registers (`zaken`, `klanten`, `documenten`) with multiple schemas each
- **WHEN** the API receives `GET /api/reports/aggregate?metric=count` (no register/schema specified)
- **THEN** the response MUST return the total object count across all registers
- **AND** a breakdown by register: `{"total": 15000, "byRegister": [{"register": "zaken", "count": 8000}, {"register": "klanten", "count": 5000}, {"register": "documenten", "count": 2000}]}`
- **AND** the query MUST use `MagicStatisticsHandler::getStatistics()` for efficient cross-table counting

#### Scenario: Cross-register comparison report
@e2e exclude an HTTP contract (one time series per register from GET /api/reports/aggregate?registers=...) with no screen of its own; asserted by PHPUnit
- **GIVEN** registers `zaken` and `klanten`
- **WHEN** the API receives `GET /api/reports/aggregate?registers=zaken,klanten&groupBy=@self.created&interval=month&metric=count`
- **THEN** the response MUST return time-series data with one series per register
- **AND** format: `{"labels": ["2026-01", "2026-02", "2026-03"], "series": [{"name": "zaken", "data": [100, 120, 95]}, {"name": "klanten", "data": [50, 60, 55]}]}`

#### Scenario: Cross-register reporting respects RBAC boundaries
- **GIVEN** user `medewerker-1` has access to register `zaken` but NOT to register `vertrouwelijk`
- **WHEN** they request a cross-register aggregate
- **THEN** the response MUST only include data from `zaken`
- **AND** `vertrouwelijk` MUST be silently excluded (no error, no data leakage)
- @e2e exclude covered by tests/Unit/Search/Service/Aggregation/CrossRegisterReportTest.php::testARegisterTheCallerMayNotReadIsLeftOutSilently (phpunit)

### Requirement: The system MUST support date range filtering and period-over-period comparison
All reporting endpoints MUST accept `from` and `to` date parameters for date range filtering. Period comparison reports MUST allow comparing two date ranges side-by-side (e.g., this month vs. last month, Q1 2026 vs. Q1 2025).

#### Scenario: Date range filter on aggregation
@e2e exclude an HTTP contract (from/to date filter on @self.created in GET /api/objects/{register}/{schema}/aggregate) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with objects spanning 2025 and 2026
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/aggregate?groupBy=status&metric=count&from=2026-01-01&to=2026-03-31`
- **THEN** only objects created between January 1 and March 31, 2026 MUST be included in the aggregation
- **AND** the `from` and `to` parameters MUST filter on the `@self.created` metadata field by default

#### Scenario: Period-over-period comparison
@e2e exclude an HTTP contract (period1/period2 counts and change from GET /api/reports/compare) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with data for 2025 and 2026
- **WHEN** the API receives `GET /api/reports/compare?register=zaken&schema=meldingen&metric=count&period1.from=2026-01-01&period1.to=2026-03-31&period2.from=2025-01-01&period2.to=2025-03-31`
- **THEN** the response MUST return side-by-side counts for both periods
- **AND** include a calculated change: `{"period1": {"label": "Q1 2026", "count": 450}, "period2": {"label": "Q1 2025", "count": 380}, "change": {"absolute": 70, "percentage": 18.42}}`

#### Scenario: Month-over-month trend
- **GIVEN** schema `meldingen` with 12 months of data
- **WHEN** the API receives a trend request for the last 6 months with monthly interval
- **THEN** each month MUST include the count, the previous month's count, and the percentage change
- **AND** the first month in the range MUST have `previousCount: null` and `change: null`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Aggregation\AggregateReportPeriodsTest::testTrendCarriesThePreviousBucketAndTheChange

### Requirement: The system MUST support custom calculated metrics
Report templates MUST support computed fields that derive values from existing properties using expressions (arithmetic, conditional, date arithmetic). Calculated metrics enable KPIs like "gemiddelde doorlooptijd" (average handling time) or "percentage op tijd afgehandeld" without requiring schema changes.

#### Scenario: Average handling time calculation
- **GIVEN** schema `meldingen` with properties `aangemaakt` (date-time) and `afgehandeld_op` (date-time)
- **WHEN** a report template defines a calculated metric: `{"name": "doorlooptijd_dagen", "expression": "DATEDIFF(@self.updated, @self.created, 'days')", "filter": {"status": "afgehandeld"}}`
- **THEN** the report MUST compute the average number of days between creation and last update for completed meldingen
- **AND** the result MUST be included in the summary section as a single metric value
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportSectionQueryDirectTest::testTheAverageHandlingTimeIsTheSectionsSingleMetric and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDateDifferenceTest::testTheAverageHandlingTimeInDays

#### Scenario: Percentage calculation
- **GIVEN** schema `meldingen` with 200 total objects, 125 with status `afgehandeld`
- **WHEN** a calculated metric is defined as: `{"name": "afhandel_percentage", "expression": "COUNT(status='afgehandeld') / COUNT(*) * 100"}`
- **THEN** the metric MUST evaluate to `62.5`
- **AND** the result MUST be formatted with one decimal place
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Search\Service\Reporting\ReportMetricExpressionTest::testThePercentageOfClosedMeldingen and Search\Service\Reporting\ReportSectionQueryDirectTest::testAMetricSectionRoundsToItsDecimalsAndNamesItsUnit

#### Scenario: Conditional KPI with threshold
- **GIVEN** a calculated metric "SLA compliance" defined as: percentage of meldingen resolved within 5 business days
- **AND** the template defines thresholds: green >= 90%, yellow >= 75%, red < 75%
- **WHEN** the report generates and finds 85% compliance
- **THEN** the metric MUST display `85.0%` with a `yellow` indicator
- **AND** the threshold metadata MUST be included in the response for frontend rendering
- @e2e exclude the report payload; rendering the indicator is the frontend's; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportSectionQueryDirectTest::testAnEightyFivePercentSlaIsYellowAndCarriesItsThresholds and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportMetricExpressionTest::testEightyFivePercentIsYellow

### Requirement: Reports and exports MUST enforce RBAC permissions
All reporting operations MUST enforce the same RBAC rules as the standard object retrieval pipeline. Users MUST only see aggregated data and exported records for objects and properties they are authorized to access. This extends the existing `PermissionHandler`, `MagicRbacHandler`, and `PropertyRbacHandler` enforcement already applied in `ExportService::fetchObjectsForExport()`.

#### Scenario: RBAC-filtered aggregation
- **GIVEN** user `medewerker-1` has read access to schema `meldingen` but NOT to schema `vertrouwelijk`
- **WHEN** `medewerker-1` requests a cross-schema aggregate on register `zaken`
- **THEN** the aggregation MUST include only `meldingen` objects
- **AND** `vertrouwelijk` objects MUST be excluded from all counts and sums (an average across registers is refused; the caller asks for sum and count)
- **AND** no error MUST be returned (transparent RBAC filtering)
- @e2e exclude an aggregate whose RBAC is decided per register and schema below the endpoint, with no screen of its own; covered by tests/Unit/Search/Service/Aggregation/CrossRegisterReportTest.php::testARegisterTheCallerMayNotReadIsLeftOutSilently (an unreadable schema adds nothing to the count and no error is returned) and ::testASchemaTheCallerMayNotReadIsLeftOutOfASumToo (the same for a sum); an average across registers is refused by design, the caller asks for sum and count (phpunit)

#### Scenario: Property-level RBAC on report columns
- **GIVEN** schema `personen` has property `bsn` with authorization restricting read access to group `privacy-officers`
- **AND** user `medewerker-1` is NOT in group `privacy-officers`
- **WHEN** `medewerker-1` generates a report from template
- **THEN** the `bsn` column MUST be excluded from the data table section
- **AND** the companion `_bsn` column MUST also be excluded
- **AND** any aggregation on the `bsn` field MUST be rejected with HTTP 403
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ExportServiceGapTest::testAWithheldRelationPropertyLosesItsCompanionColumnToo (the withheld column and its _companion are left out of the table) and phpunit:Service\Aggregation\AggregationRunnerAdhocPropertyReadTest::testAnAdhocAggregationOverAWithheldPropertyIsRefused (a group-by, sum or max over the withheld property is refused with NotAuthorizedException, answered 403)

#### Scenario: Admin-only metadata in reports
- **GIVEN** user `admin` is in the `admin` group
- **WHEN** admin generates a detailed report
- **THEN** `@self.*` metadata columns (created, updated, owner, organisation, locked, deleted) MUST be available
- **AND** non-admin users MUST NOT see these columns in reports (per `ExportService::getHeaders()` admin check)
- @e2e exclude covered by tests/Unit/Service/ExportServiceTest.php::testExportToExcelAddsMetadataColumnsForAdmin (phpunit; an admin's export carries @self.created, updated, owner, organisation, locked and deleted) and tests/Unit/Service/ExportServiceTest.php::testExportToExcelNoMetadataForNonAdmin (phpunit)

### Requirement: The system MUST support report caching for performance
Aggregation query results and generated report files MUST be cached to avoid redundant computation. Cache invalidation MUST occur when objects in the aggregated register-schema pair are created, updated, or deleted. The caching layer SHALL use the same APCu/Redis infrastructure already used by `FacetCacheHandler` and `SchemaCacheHandler`.

#### Scenario: Cache aggregation query results
- **GIVEN** an aggregation query on schema `meldingen` with 50,000 objects takes 2 seconds
- **WHEN** the same query is repeated within the cache TTL (60 seconds, the aggregation cache's TTL set by the aggregations-backend-native capability; every create, update, delete and transition evicts sooner)
- **THEN** the cached result MUST be returned in under 50ms
- **AND** the response MUST include a `X-Cache: HIT` header
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Aggregation\AggregationRunnerAdhocCacheTest::testCacheHitFlipsCachedFlagAndSkipsDispatch (a repeated query is answered from the cache without running the aggregation) and phpunit:Controller\AggregationControllerChartTest::testABarChartOfTheStatusDistribution (a cached answer carries X-Cache: HIT)

#### Scenario: Invalidate cache on data change
- **GIVEN** a cached aggregation result for schema `meldingen`
- **WHEN** a new `meldingen` object is created via the objects API
- **THEN** the cache key for `meldingen` aggregations MUST be invalidated
- **AND** the next aggregation query MUST execute fresh and return updated counts
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Listener\AggregationCacheInvalidationListenerTest::testCreatedEventEvictsByRegisterAndSchemaSlug (a create evicts that register and schema) and phpunit:Service\Aggregation\AggregationCacheScopeTest::testEvictForSchemaInvalidatesTheEvictedSchema (the next read of the evicted schema misses and runs fresh)

#### Scenario: Cache scheduled report output
- **GIVEN** a scheduled report that generates a 5MB PDF every Monday
- **WHEN** 3 users download the same report on Monday afternoon
- **THEN** the PDF MUST be generated only once (during the scheduled job)
- **AND** subsequent downloads MUST serve the stored file from Nextcloud Files

### Requirement: The system MUST support WOO transparency reporting
The system MUST generate reports that satisfy Dutch WOO (Wet Open Overheid) transparency requirements. WOO reports MUST include: document categories (besluitenlijsten, vergaderstukken, onderzoeksrapporten), publication status per category, compliance metrics (percentage published within statutory deadlines), and export in a format suitable for submission to the WOO platform (PLOOI/PlatformOpenOverheidsinformatie).

#### Scenario: WOO compliance dashboard data
@e2e exclude an HTTP contract (per-category timeliness counts and compliance percentage from GET /api/reports/woo-compliance) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `woo-publicaties` with schema `documenten` containing properties: categorie, publicatiedatum, wettelijke_deadline, publicatiestatus
- **WHEN** the API receives `GET /api/reports/woo-compliance?register=woo-publicaties&year=2025`
- **THEN** the response MUST include per-category counts: total documents, published on time, published late, not yet published
- **AND** overall compliance percentage: `(published_on_time / total) * 100`
- **AND** the response format MUST be suitable for rendering a WOO compliance dashboard

#### Scenario: WOO annual report generation
- **GIVEN** WOO publication data for the year 2025
- **WHEN** an administrator generates the annual WOO transparency report
- **THEN** the system MUST produce a PDF report containing:
  - Total documents per information category (11 WOO categories)
  - Publication timeliness statistics
  - Trend comparison with previous year
  - List of documents with publication status
- **AND** the report MUST be suitable for inclusion in the organisation's jaarverslag

#### Scenario: WOO data export for PLOOI submission
- **GIVEN** 200 documents marked for WOO publication
- **WHEN** the administrator exports for PLOOI submission
- **THEN** the system MUST generate an export package containing document metadata in the PLOOI-compatible format
- **AND** each document record MUST include: identifier, title, category, publication date, and document reference

### Requirement: The system MUST support audit report generation
The system MUST generate audit reports from the existing `AuditTrailMapper` data, showing who accessed, created, modified, or deleted which objects and when. Audit reports extend the existing `DashboardService::getAuditTrailStatistics()` and `DashboardService::getAuditTrailActionChartData()` with downloadable report output.

#### Scenario: Generate audit report for a date range
@e2e exclude an HTTP contract (admin-only XLSX audit report rows and ordering from GET /api/reports/audit?format=xlsx) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` with audit trail data for March 2026
- **WHEN** an administrator requests `GET /api/reports/audit?register=zaken&from=2026-03-01&to=2026-03-31&format=xlsx`
- **THEN** the Excel file MUST contain one row per audit trail entry with columns: timestamp, action (create/read/update/delete), object UUID, object name, user ID, IP address, changes summary
- **AND** the report MUST be sorted by timestamp descending
- **AND** only administrators MUST be able to generate audit reports

#### Scenario: Audit report with action distribution chart
- **GIVEN** audit data showing 500 creates, 1200 reads, 800 updates, 50 deletes in the period
- **WHEN** the audit report includes a summary section
- **THEN** the summary MUST include action distribution as already computed by `DashboardService::getAuditTrailActionDistribution()`
- **AND** the most active objects list as computed by `DashboardService::getMostActiveObjects()`
- @e2e exclude covered by tests/Unit/Service/Audit/AuditReportTest.php::testTheSummaryCountsActionsAndTheMostActiveObjectsFromTheListedRows (phpunit)

#### Scenario: User activity audit report
@e2e exclude an HTTP contract (userId-filtered entries and summary from GET /api/reports/audit) with no screen of its own; asserted by PHPUnit
- **GIVEN** an administrator needs a report of all actions by user `medewerker-1`
- **WHEN** they request `GET /api/reports/audit?userId=medewerker-1&from=2026-03-01&to=2026-03-31`
- **THEN** the report MUST contain only audit trail entries for `medewerker-1`
- **AND** the summary MUST include total actions by type and most-accessed objects

### Requirement: The system MUST enforce multi-tenant reporting isolation
In multi-tenant deployments, reports MUST only include objects belonging to the requesting user's organisation. Cross-tenant data MUST never appear in reports, aggregations, or exports. This extends the existing multi-tenancy enforcement in `ExportService::fetchObjectsForExport()` (which passes `_multitenancy: true` to `ObjectService::searchObjects()`).

#### Scenario: Tenant-isolated aggregation
- **GIVEN** a multi-tenant deployment with organisations `gemeente-utrecht` and `gemeente-amsterdam`
- **AND** both organisations have `meldingen` objects in the same register
- **WHEN** a user from `gemeente-utrecht` requests an aggregation on `meldingen`
- **THEN** the aggregation MUST include only `gemeente-utrecht` objects
- **AND** `gemeente-amsterdam` objects MUST be completely invisible
- **AND** the `_multitenancy` flag from `ExportService::fetchObjectsForExport()` MUST be applied
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Aggregation\AggregationRunnerReadPermissionTest::testTheOrganisationBoundaryFollowsTheListDecision (with the organisation boundary applied, another organisation's rows count nothing) and ::testARegisterCascadeGrantCountsOrganisationlessRowsButNotAnotherOrganisation (the caller's own organisation is counted, another organisation's never)

#### Scenario: Scheduled report respects tenant context
- **GIVEN** a scheduled report owned by a user from `gemeente-utrecht`
- **WHEN** the `ScheduledReportJob` runs in the Nextcloud cron context
- **THEN** the job MUST execute with the report owner's tenant context
- **AND** the generated report MUST contain only `gemeente-utrecht` data
- @e2e exclude {a background cron job with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceRunOneTest::testSessionIsSwappedToOwnerAndRestoredAfterRun (the export runs inside the report owner's session, so the owner's organisation scope filters it, and the previous session is restored after the run)}

#### Scenario: Admin can request cross-tenant report
- **GIVEN** a system administrator (instance admin, not tenant admin)
- **WHEN** they request an aggregation with parameter `_multi=false` (disable multi-tenancy filter)
- **THEN** the response MUST include data from all tenants
- **AND** this capability MUST be restricted to instance administrators only

### Requirement: The system MUST support API access for external BI tools via GraphQL + REST
External BI tools (Power BI, Tableau, Looker, Metabase) MUST be able to integrate via the GraphQL API at `POST /api/graphql`, which auto-generates a schema spanning every register and supports cross-register queries with filters, pagination, RBAC, and multi-tenancy. For BI tools that prefer REST/JDBC, the REST API MUST accept query parameters that enable efficient data extraction: cursor-based pagination for full data sync, `_fields` parameter for column selection, `_format` parameter for response format (JSON, CSV, JSONL), and `If-Modified-Since` headers for incremental sync.

#### Scenario: Full data sync with cursor pagination
@e2e exclude an HTTP contract (stable cursor paging and _nextCursor on GET /api/objects/{register}/{schema}?_cursor=...) for external ETL clients with no screen of its own; asserted by PHPUnit
- **GIVEN** an external ETL tool needs to sync all 50,000 `meldingen` objects
- **WHEN** it sends `GET /api/objects/{register}/{schema}?_limit=1000&_cursor=<last_uuid>` repeatedly
- **THEN** each page MUST return 1000 objects sorted by a stable cursor (UUID or internal ID)
- **AND** the response MUST include `_nextCursor` for the next page
- **AND** the full sync MUST complete without missing or duplicating objects

#### Scenario: Incremental sync with If-Modified-Since
@e2e exclude an HTTP contract (If-Modified-Since delta on GET /api/objects/{register}/{schema}) for external ETL clients with no screen of its own; asserted by PHPUnit
- **GIVEN** an ETL tool last synced at 2026-03-18T00:00:00Z
- **WHEN** it sends `GET /api/objects/{register}/{schema}?_limit=1000` with header `If-Modified-Since: 2026-03-18T00:00:00Z`
- **THEN** the response MUST include only objects created or updated after the specified timestamp
- **AND** deleted objects MUST be indicated with `_includeDeleted=true` parameter support

#### Scenario: JSONL format for streaming to data pipelines
- **GIVEN** a data pipeline tool requests `GET /api/objects/{register}/{schema}?_format=jsonl&_limit=999999`
- **WHEN** the response is generated
- **THEN** each line MUST be a complete JSON object (JSON Lines format per RFC 7464)
- **AND** the Content-Type MUST be `application/x-ndjson`
- **AND** the response MUST stream without buffering the full dataset in memory
- @e2e exclude an API format for data pipelines, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\ObjectsControllerJsonLinesListingTest::testJsonLinesStreamsOneRowPerLine and phpunit:OCA\OpenRegister\Tests\Unit\Controller\ObjectsControllerJsonLinesListingTest::testAFullPageReadsTheNextAfterItsLastUuid

### Requirement: The system MUST provide an OData v4 endpoint for external BI tool integration
An OData v4 compatible endpoint MUST be available for integration with Power BI, Tableau, QlikView, and other BI tools that support OData data sources. The endpoint SHALL translate OData query parameters (`$filter`, `$select`, `$orderby`, `$top`, `$skip`, `$count`) to OpenRegister's internal query format using `MagicSearchHandler` as the backend.

#### Scenario: Connect Power BI to OData endpoint
@e2e exclude an HTTP contract (OData v4 JSON, query options and service document on GET /api/odata/{register}/{schema}) for external BI tools with no screen of its own; asserted by PHPUnit
- **GIVEN** the OData endpoint is configured for register `zaken` with schema `meldingen`
- **WHEN** Power BI connects to `GET /api/odata/{register}/{schema}` with OData query parameters
- **THEN** the endpoint MUST return an OData v4 JSON response with `@odata.context`, `@odata.count`, and `value` array
- **AND** the endpoint MUST support `$filter`, `$select`, `$orderby`, `$top`, `$skip`, and `$count` parameters
- **AND** the OData service document at `GET /api/odata/` MUST list all available register-schema pairs as entity sets

#### Scenario: OData authentication and RBAC
- **GIVEN** an OData endpoint request with Basic Auth credentials
- **WHEN** the credentials map to user `medewerker-1`
- **THEN** the endpoint MUST enforce the same RBAC rules as the REST API
- **AND** schemas the user cannot access MUST NOT appear in the service document
- **AND** property-level RBAC MUST filter the `$select` results
- @e2e exclude an OData API contract for BI clients, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataServiceTest::testTheServiceDocumentListsOnlyTheSchemasTheCallerMayRead and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataServiceTest::testAPageTranslatesTheFilterRunsTheRbacSearchAndDropsUnreadableProperties and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataServiceTest::testSelectPicksTheColumnsAndAnUnreadableOneStaysAbsent

#### Scenario: OData pagination for large datasets
- **GIVEN** schema `meldingen` contains 50,000 objects
- **WHEN** Power BI requests the first page without `$top`
- **THEN** the endpoint MUST return a default page size of 100 objects
- **AND** include `@odata.nextLink` for the next page
- **AND** Power BI MUST be able to follow `@odata.nextLink` to retrieve all pages
- @e2e exclude an OData API contract for BI clients, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataQueryTranslatorTest::testDefaultPageSizeIsOneHundredAndALargerTopIsServedInPagesOfAThousand and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataServiceTest::testAPageTranslatesTheFilterRunsTheRbacSearchAndDropsUnreadableProperties and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataServiceTest::testNextLinkPagesThroughEverythingWithoutTopAndStopsAtTheRequestedTop

#### Scenario: OData filter translation
- **GIVEN** Power BI sends `$filter=status eq 'nieuw' and created gt 2026-01-01`
- **WHEN** the OData controller parses the filter
- **THEN** it MUST translate to the equivalent OpenRegister query: `{"status": "nieuw", "@self.created>": "2026-01-01"}`
- **AND** execute the query via `ObjectService::searchObjects()` with RBAC enforcement
- @e2e exclude an OData API contract for BI clients, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataQueryTranslatorTest::testTheSpecFilterTranslatesToAPropertyAndAMetadataComparison and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\OData\ODataServiceTest::testAPageTranslatesTheFilterRunsTheRbacSearchAndDropsUnreadableProperties

### Requirement: The OData service and metadata documents read the schemas in one query

GET /api/odata (the service document) and GET /api/odata/$metadata SHALL read the schemas of every
register in one query per 1,000 ids, with the caller's organisation filter, before they check read
access and purpose per register/schema pair; each pair's schema SHALL then be the one find() returns
for that caller, from the request's find cache. A schema id the organisation filter refuses or that
does not exist SHALL be left to find(), which refuses it as before. A schema whose composition cannot be
resolved (circular, self-referencing or a missing parent) SHALL be left out of the preload the same way,
so it fails or is skipped per pair as before instead of failing the whole document. Both answers SHALL be byte-identical
to reading each schema on its own.

#### Scenario: a BI client opens the service on a fleet install
- **GIVEN** 27 registers naming 377 schemas and a signed-in reader
- **WHEN** the client reads GET /api/odata and then $metadata
- **THEN** each answer SHALL read the schemas in one query, not one per schema, and SHALL list the same entity sets as before
- @e2e exclude {a read path with no screen of its own; covered by SchemaMapperFindGoldenTest, RequestIdentityMapTest, ODataServiceTest and the live byte comparison}

### Requirement: The system MUST support API access for external BI tools beyond OData
For BI tools that do not support OData (or prefer REST/JDBC), the existing REST API MUST support query parameters that enable efficient data extraction: cursor-based pagination for full data sync, `_fields` parameter for column selection, `_format` parameter for response format (JSON, CSV, JSONL), and `If-Modified-Since` headers for incremental sync.

#### Scenario: Full data sync with cursor pagination beyond OData
@e2e exclude an HTTP contract (stable cursor paging and _nextCursor on GET /api/objects/{register}/{schema}?_cursor=...) for external ETL clients with no screen of its own; asserted by PHPUnit
- **GIVEN** an external ETL tool needs to sync all 50,000 `meldingen` objects
- **WHEN** it sends `GET /api/objects/{register}/{schema}?_limit=1000&_cursor=<last_uuid>` repeatedly
- **THEN** each page MUST return 1000 objects sorted by a stable cursor (UUID or internal ID)
- **AND** the response MUST include `_nextCursor` for the next page
- **AND** the full sync MUST complete without missing or duplicating objects

#### Scenario: Incremental sync with If-Modified-Since beyond OData
@e2e exclude an HTTP contract (If-Modified-Since delta on GET /api/objects/{register}/{schema}) for external ETL clients with no screen of its own; asserted by PHPUnit
- **GIVEN** an ETL tool last synced at 2026-03-18T00:00:00Z
- **WHEN** it sends `GET /api/objects/{register}/{schema}?_limit=1000` with header `If-Modified-Since: 2026-03-18T00:00:00Z`
- **THEN** the response MUST include only objects created or updated after the specified timestamp
- **AND** deleted objects MUST be indicated with `_includeDeleted=true` parameter support

#### Scenario: JSONL format for streaming beyond OData
- **GIVEN** a data pipeline tool requests `GET /api/objects/{register}/{schema}?_format=jsonl&_limit=999999`
- **WHEN** the response is generated
- **THEN** each line MUST be a complete JSON object (JSON Lines format per RFC 7464)
- **AND** the Content-Type MUST be `application/x-ndjson`
- **AND** the response MUST stream without buffering the full dataset in memory
- @e2e exclude an API format for data pipelines, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\ObjectsControllerJsonLinesListingTest::testJsonLinesStreamsOneRowPerLine and phpunit:OCA\OpenRegister\Tests\Unit\Controller\ObjectsControllerJsonLinesListingTest::testAFullPageReadsTheNextAfterItsLastUuid

### Requirement: Server-side report rendering MUST resolve widget data then dispatch to a pluggable format writer

The system MUST render a dashboard object into downloadable bytes via a
resolve-then-dispatch pipeline: `ReportRenderService::render()` MUST validate the
requested format against its supported set (`csv`, `xlsx`, `ods`, `html`, `pdf`),
resolve each widget's data, build a slugified `{title-slug}_{Y-m-d_His}.{ext}`
filename, and dispatch to the writer that matches the format —
`HtmlReportWriter` for `html`, `PdfReportWriter` for `pdf`, and
`SpreadsheetReportWriter` for `csv`/`xlsx`/`ods` — returning a
`{mime, filename, bytes}` envelope. Widget data resolution MUST be per-widget
fault-tolerant: a widget whose data source fails to resolve MUST yield `null`
data (logged at warning level) and MUST NOT abort the whole render.

#### Scenario: Unsupported format is rejected before any work
@e2e exclude a PHP service call (ReportRenderService::render() throwing InvalidArgumentException on an unsupported format) with no screen of its own; asserted by PHPUnit
- **GIVEN** a dashboard object with a `widgets` array
- **WHEN** `ReportRenderService::render($dashboard, 'docx')` is called
- **THEN** the service MUST throw `InvalidArgumentException` naming the supported formats
- **AND** no writer MUST be invoked

#### Scenario: Aggregation widget resolves with RBAC bypassed at render time
- **GIVEN** a widget whose `dataSource.mode` is `aggregation` with `register`, `schema`, and `aggregation` set
- **WHEN** the widget is resolved during `render()`
- **THEN** `AggregationRunner::run()` MUST be called with `bypassRbac: true` (the dashboard's own RBAC gate already filtered the viewer at load time)
- **AND** the resolved data MUST be paired with its widget descriptor for the writer
- @e2e exclude {a render-time resolution with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportRenderServiceCharacterisationTest::testPdfCarriesTheResolvedWidgetData (the stub runner answers 7 only when bypassRbac is true, and the writer receives that data paired with its widget)}

#### Scenario: A widget that fails to resolve does not abort the report
- **GIVEN** a dashboard with three widgets where the second widget's data source throws
- **WHEN** `render()` resolves the widgets
- **THEN** the second widget's resolved data MUST be `null` and a warning MUST be logged
- **AND** the first and third widgets MUST still resolve
- **AND** the rendered output MUST include all three widgets (the failed one showing a no-data placeholder)
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Search\Service\Reporting\ReportRenderServiceCharacterisationTest::testPdfCarriesTheResolvedWidgetData

#### Scenario: Filename is slugified from the dashboard title
- **GIVEN** a dashboard titled `Wekelijks Meldingen Rapport`
- **WHEN** it is rendered to `xlsx`
- **THEN** the returned `filename` MUST match `wekelijks-meldingen-rapport_<timestamp>.xlsx`
- **AND** the returned `mime` MUST be the XLSX spreadsheet MIME type
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Search\Service\Reporting\ReportRenderServiceCharacterisationTest::testPdfCarriesTheResolvedWidgetData and Search\Service\Reporting\ReportRenderServiceCharacterisationTest::testHtmlAndSpreadsheetFormats

#### Scenario: Spreadsheet writer produces one sheet per widget plus a cover sheet
@e2e exclude a PHP service call (SpreadsheetReportWriter::write() cover sheet, per-widget sheet titles and CSV BOM) with no screen of its own; asserted by PHPUnit
- **GIVEN** a dashboard with two widgets rendered to `xlsx`
- **WHEN** `SpreadsheetReportWriter::write()` runs
- **THEN** the workbook MUST contain an `Overview` cover sheet summarising the dashboard and listing each widget with its source and headline
- **AND** one additional sheet per widget, each sheet title sanitised to ≤ 31 chars with `: \ / ? * [ ]` replaced
- **AND** CSV output MUST be written with a UTF-8 BOM and concatenate every sheet

### Requirement: Statistics widgets render server-side (REQ-RBE-STAT-001)

A widget whose `dataSource.mode` is `statistics` names its read in `dataSource.endpoint`: `audit-trail/statistics`, `audit-trail/action-chart-data` or `audit-trail/action-distribution`, with optional `register`, `schema` (numeric ids) and `hours`. A server-side render (`ReportRenderService`, so also a scheduled report, which renders as its owner) MUST resolve it through `ReportStatisticsResolver` with the same read the live dashboard endpoint makes, and the live view MUST call that endpoint (`/api/dashboard/statistics/audit-trail`, `/api/dashboard/charts/audit-trail-actions`, `/api/dashboard/statistics/audit-trail-distribution`). These reads are for administrators and the auditor group: for anyone else, an unknown endpoint, or no signed-in user the widget MUST resolve to `null` ("No data available") without reading. One read per endpoint, register, schema and window per render (openregister#1372).

#### Scenario: an administrator's pdf export shows the audit totals
- **GIVEN** the audit-trail template's "Events totaal" widget (`endpoint: audit-trail/statistics`)
- **WHEN** an administrator exports the dashboard as pdf
- **THEN** the widget carries the audit-trail totals, not "No data available"
- @e2e exclude server-side render; covered by PHPUnit

#### Scenario: a reader who is no auditor gets no data
- **GIVEN** a user who is neither an administrator nor in the auditor group
- **WHEN** the same dashboard renders for them
- **THEN** the statistics widget resolves to null and no audit read is made
- @e2e exclude server-side render; covered by PHPUnit

### Requirement: PDF report rendering MUST go through the office server and copy only text

`PdfReportWriter::write()` MUST write the `HtmlReportWriter` output as an A4
portrait ODT and convert it to PDF through Nextcloud's file conversion API
(`IConversionManager`), which an office server (Collabora or Euro-Office)
provides. Only the text of the HTML may reach the ODT: stylesheets, links,
fonts, scripts and images MUST NOT be copied or fetched. Without an office
server the writer MUST throw `OfficeServerRequiredException` before rendering,
which the reports endpoint answers with HTTP 501 `office_server_required`.

#### Scenario: Smuggled stylesheet reference never reaches the document
@e2e exclude a security property (PdfReportWriter::write() strips file:// stylesheet links from the ODT sent to the office server) with no screen of its own; asserted by PHPUnit
- **GIVEN** a dashboard whose rendered HTML contains a `<link rel="stylesheet" href="file:///etc/passwd">`
- **WHEN** `PdfReportWriter::write()` runs
- **THEN** neither the link nor its target appears in the ODT handed to the office server

#### Scenario: No office server
- **GIVEN** no installed app converts ODT to PDF
- **WHEN** a dashboard is rendered as PDF
- **THEN** the writer throws `OfficeServerRequiredException` and no PDF bytes are produced
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Search\Service\Reporting\PdfReportWriterTest::testWithoutOfficeServerItRefuses

#### Scenario: PDF renders A4 portrait
- **GIVEN** a resolved dashboard and an office server
- **WHEN** the PDF is rendered
- **THEN** the ODT is A4 portrait with the dashboard title as document title
- **AND** the returned bytes are the office server's PDF
- @e2e exclude {a PDF render with no screen of its own; asserted by phpunit:Search\Service\Reporting\PdfReportWriterTest::testConvertsTheReportAsOdt (the ODT handed to the office server is A4 portrait, 21 x 29.7 cm, its dc:title is the dashboard title, and the office server's PDF bytes are returned; mutation: landscape turns it red)}

### Requirement: The report render endpoint MUST stream a download with a defined error contract

The report render endpoint MUST render a stored dashboard definition to the
requested format and return it as a browser download, with a defined mapping
from failure modes to HTTP status codes that never leaks internal exception
detail. The endpoint is `ReportsController::render` (`POST /api/reports/{id}/render`,
`@NoAdminRequired`, `@NoCSRFRequired`).

#### Scenario: Successful render returns a download
- **GIVEN** a `POST /api/reports/{id}/render?format=xlsx` for an accessible dashboard
- **WHEN** `ReportsController::render` resolves the dashboard and calls `ReportRenderService::render`
- **THEN** the `format` MUST default to `xlsx` (lower-cased) when omitted, supporting `csv` / `xlsx` / `ods` / `html`
- **AND** the response MUST be a `DataDownloadResponse` carrying the rendered `bytes`, `filename`, and `mime`
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Search\Controller\ReportsControllerTest::testRenderLoadsNumericIdAsIntAndLowercasesTheFormat

#### Scenario: Error contract for render failures
- **GIVEN** a render request
- **WHEN** the dashboard cannot be found (`DoesNotExistException`)
- **THEN** the response MUST be HTTP 404 `{error: 'Dashboard not found', identifier: <id>}`
- **AND** when load fails for any other reason, the response MUST be HTTP 500 `{error: 'Failed to load dashboard'}` with the internal detail logged (never returned in the body)
- **AND** when `ReportRenderService::render` throws `InvalidArgumentException` (caller-controlled validation), the response MUST be HTTP 422 with the validation message
- **AND** when render fails otherwise, the response MUST be HTTP 500 `{error: 'Render failed; see server logs for details'}` with the internal detail logged only
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Search\Controller\ReportsControllerTest::testRenderOfAnUnknownDashboardIs404 and Search\Controller\ReportsControllerTest::testRenderLoadFailureIsAGeneric500AndLogsTheDetail and Search\Controller\ReportsControllerTest::testInvalidFormatIs422WithTheValidationMessage and Search\Controller\ReportsControllerTest::testOtherRenderFailureIsAGeneric500AndLogsTheDetail

### Requirement: The report preview endpoint MUST render inline and enforce tenant-scoped loads

The report preview endpoint MUST render the dashboard to HTML for inline
preview, and the private `loadDashboard` resolver MUST apply standard RBAC and
multi-tenancy filtering on every dashboard load. The endpoint is
`ReportsController::preview` (`GET /api/reports/{id}/preview`, `@NoAdminRequired`,
`@NoCSRFRequired`).

#### Scenario: Inline HTML preview
- **GIVEN** a `GET /api/reports/{id}/preview` for an accessible dashboard
- **WHEN** `ReportsController::preview` renders the dashboard with `format: 'html'`
- **THEN** the response MUST be a `DataDownloadResponse` with header `Content-Disposition: inline; filename="…"` (preview, not forced download)
- **AND** a dashboard that cannot be found MUST return HTTP 404 `{error: 'Dashboard not found', identifier: <id>}`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Controller\ReportsControllerTest::testPreviewRendersHtmlInline and Search\Controller\ReportsControllerTest::testPreviewOfAnUnknownDashboardIs404

#### Scenario: Dashboard load is RBAC- and tenant-filtered
- **GIVEN** any render or preview request
- **WHEN** `loadDashboard` resolves the identifier (numeric id, uuid, or slug) via `MagicMapper::find`
- **THEN** the mapper's standard RBAC and multi-tenancy filters MUST apply on every load
- **AND** the loader MUST NOT bypass those filters (preventing cross-tenant render exfiltration by guessing identifiers)
- @e2e exclude {a load rule with no screen of its own; asserted by phpunit:Search\Controller\ReportsControllerTest::testTheDashboardIsLoadedWithRbacAndMultitenancyOn (render and preview both call MagicMapper::find with _rbac and _multitenancy true; mutation: _multitenancy false turns it red), plus testRenderLoadsNumericIdAsIntAndLowercasesTheFormat / testRenderLoadsAUuidAsAString for the id and uuid forms}

### Requirement: A grouped report section MAY group by two fields

A grouped section of a report template MAY name a second field, `columnBy`, next to `groupBy`. The engine stays generic: any two fields of the section's schema.

#### Scenario: Two grouping fields give one result per pair
- **GIVEN** objects with `type` and `month`
- **WHEN** a grouped section sets `groupBy` to `type` and `columnBy` to `month`
- **THEN** the section returns one cell per (type, month) pair with the section's metric, plus a row total per type and a column total per month
- @e2e exclude {a query rule with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionQueryDirectTest::testTwoGroupingFieldsGiveACellPerPairAndATotalPerRowAndColumn, and the validation by phpunit:Search\Service\Reporting\ReportTemplateGeneratorTest::testAColumnByThatIsNotASecondFieldOfAGroupedSectionIsRefused}

#### Scenario: One grouping field behaves as before
- **GIVEN** a grouped section without `columnBy`
- **WHEN** it runs
- **THEN** its result equals the result before this change and carries no `pivot`
- @e2e exclude {a query rule with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionQueryDirectTest::testAGroupedSectionWithoutColumnByHasNoPivot}

### Requirement: A report section may count distinct values

A `total` or `grouped` report section, and a calculated metric through `COUNT_DISTINCT(field)`, MAY use the metric `count_distinct` on a field. It MUST count the different non-null values of that field among the rows the caller may read, in total or per group. The metric MUST name a field. A cross-register report MUST refuse it, because adding per-register figures would count a value that is in two registers twice. Existing templates MUST give the same figures as before.

#### Scenario: A grouped section counts distinct values
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionQueryDirectTest::testAGroupedSectionMayCountDistinctValuesPerGroup}
- GIVEN completions with `userId` and `lessonSlug`, where one person completed the same lesson twice
- WHEN a `grouped` section by `userId` uses the metric `count_distinct` on the field `lessonSlug`
- THEN that person's figure counts the lesson once

#### Scenario: A total section counts distinct values
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionQueryDirectTest::testATotalMayCountDistinctValuesAndNeedsAField and Search\Service\Reporting\ReportMetricExpressionTest::testCountDistinctAsksTheAggregatorForADistinctCountOfItsField}
- GIVEN the same completions
- WHEN a `total` section uses the metric `count_distinct` on `userId`
- THEN the figure is the number of different people

#### Scenario: The metric names a field
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionQueryDirectTest::testATotalMayCountDistinctValuesAndNeedsAField and Search\Service\Aggregation\AggregationQueryRulesTest}
- GIVEN a section or an aggregation with the metric `count_distinct` and no field
- WHEN it is asked for
- THEN it is refused with the message that the metric MUST specify a field

#### Scenario: A cross-register report refuses a distinct count
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Aggregation\CrossRegisterReportTest::testADistinctCountCannotBeCombinedAcrossRegisters}
- GIVEN a cross-register report asked for `count_distinct`
- WHEN it runs
- THEN it is refused before any register is read

#### Scenario: Existing templates are unchanged
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportTemplateGeneratorTest (the existing templates' figures) and Search\Service\Reporting\ReportSectionQueryDirectTest}
- GIVEN the shipped report templates
- WHEN they render before and after the change
- THEN every figure is the same, and the user's read rights still limit what is counted

### Requirement: A report section may be limited to the members of another section

A `grouped` report section MAY name `within`, the `key` of another `grouped` section of the same template. Its groups MUST then be limited to the group keys of that section, and its data MUST carry `withinCount`, the number of those keys. A `metric` section MAY read the size of a named section's set with `WITHIN(key)` and the number of groups a section kept with `GROUPS(key)`. The template generator MUST compute a named section before the sections that name it, and MUST refuse a `within` that names no grouped section, and a cycle, before any data is read. Templates without these options MUST render as before.

#### Scenario: A section is limited to the members of another section
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionWithinTest::testOnlyTheMembersOfTheNamedSectionAppearWithTheSizeOfTheSet and Search\Service\Reporting\ReportTemplateGeneratorTest::testASectionLimitedToAnotherSectionAndAShareOfItsSet}
- GIVEN a section `recentUsers` grouped by `userId` over agent sessions updated in the last 90 days, and a section grouped by `userId` over completions
- WHEN the completions section declares `within: recentUsers`
- THEN only people in `recentUsers` appear in it, and its `withinCount` is the number of people in `recentUsers`

#### Scenario: A threshold level reads the ratio to that set
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportTemplateGeneratorTest::testASectionLimitedToAnotherSectionAndAShareOfItsSet and Search\Service\Reporting\ReportMetricExpressionTest}
- GIVEN the limited section `complete` and the section `recentUsers`
- WHEN a metric section computes `GROUPS(complete) / WITHIN(recentUsers) * 100` with thresholds
- THEN its level (all, some, none) follows that share
- AND when `recentUsers` is empty the metric has no value and reads as none, not as an error

#### Scenario: A within that cannot be met is refused before reading
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionWithinTest::testAWithinThatCannotBeMetIsRefused}
- GIVEN a template whose section names `within` a key no grouped section has, or two sections that name each other
- WHEN the report is asked for
- THEN it is refused with a message naming the section, and nothing is read

#### Scenario: Existing templates are unchanged
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportSectionWithinTest::testANamedSectionIsComputedFirstAndTheRestKeepTheirOrder and the existing Search\Service\Reporting\ReportTemplateGeneratorTest cases}
- GIVEN the shipped report templates
- WHEN they render before and after the change
- THEN every figure is the same, and the user's read rights still limit what is counted

### Requirement: Report templates MUST accept run-time parameters bound into their filters
A template MAY declare `parameters` (`name`, `type` of string, integer, number, boolean or date, `required`, `default`). A filter value of the form `{"$param": "<name>"}` in the data source or in a section is replaced by the typed value at render time. A value MUST NOT be spliced into text.

#### Scenario: Parameter bound into a filter
- GIVEN a template with parameter `caseType` used in its data source filter
- WHEN it renders with `caseType=X`
- THEN only objects of case type X are counted
- @e2e exclude binding happens before the count with no screen of its own, so the bound filter is asserted directly; covered by tests/Unit/Search/Service/Reporting/ReportParametersTest.php::testAParameterIsBoundIntoTheDataSourceAndSectionFilters (the value replaces the marker in the data source and section filters the count runs on) and ::testAValueIsNeverSplicedIntoTheFilterShape (phpunit)

#### Scenario: Missing or invalid parameter
- GIVEN a required parameter
- WHEN a render omits it or passes a value of the wrong type
- THEN the render is refused with a message naming the parameter
- @e2e exclude a refusal with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ReportParametersTest.php::testABadRenderIsRefusedWithTheParameterNamed (a missing required value and a wrongly typed value are refused, the message naming the parameter) (phpunit)

#### Scenario: Scheduled run with parameters
- GIVEN a scheduled run of the template
- WHEN the schedule stores parameter values
- THEN each run uses them
- @e2e exclude the scheduled run is a background job with no screen of its own; covered by tests/Unit/Search/Service/Reporting/ScheduledTemplateReportTest.php::testScheduleParametersAreStoredAndBoundIntoEveryRun (the stored values are kept and bound into the template the run renders) (phpunit)

### Requirement: A grouped report section MUST support several metrics
A grouped section MAY list several metrics (`metrics`) and MUST then answer as a table with the groups as rows and one column per metric. A section that lists a metric the engine does not know, a metric without its field, or an empty list MUST be refused before anything is read.

#### Scenario: Several metrics per group
- GIVEN a grouped section with COUNT, AVG of a duration and SUM of an amount
- WHEN it renders
- THEN each group is one row with one column per metric, in the order configured
- @e2e exclude {a query and table rule with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportGroupedTableTest::testSeveralMetricsPerGroupAreOneRowWithOneColumnPerMetric and ::testMetricsKeepTheConfiguredOrderAndNameTheirColumns, and by phpunit:Search\Service\Reporting\ReportSectionQueryMetricsTest::testSeveralMetricsAreOneQueryWithAColumnPerMetricInOrder}

#### Scenario: A malformed metric list
- GIVEN a grouped section that lists an unknown metric or a sum without its field
- WHEN the template is generated
- THEN it is refused before anything is read
- @e2e exclude {a validation rule with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportGroupedTableTest::testAMalformedSectionIsRefused (unknown metric, a sum or avg without its field, an empty list and repeated keys, each refused with an InvalidArgumentException)}

### Requirement: Every report writer renders a pivot section

A grouped section with `groupBy` and `columnBy` MUST render as a cross table in every export format: csv, xlsx, ods, html and pdf. The section answers its pivot as a table with named columns, and every writer renders that table.

#### Scenario: A pivot renders in every writer

- GIVEN a grouped section with `groupBy` and `columnBy`, and its row and column totals
- WHEN `ReportRenderService` renders csv, xlsx, ods, html and pdf
- THEN each shows the rows, one column per `columnBy` value and the totals
- @e2e exclude {report output with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportPivotTableTest::testThePivotIsARowPerGroupAColumnPerColumnValueAndTheTotals (the table), ::testCsvRendersTheCrossTable, ::testHtmlRendersTheCrossTable, ::testPdfRendersTheCrossTable and ::testASpreadsheetRendersTheCrossTable (xlsx and ods)}

#### Scenario: A pair without objects

- GIVEN a pivot where one (row, column) pair has no objects
- WHEN the section renders
- THEN that cell is 0 for count and sum, and empty for avg, min and max
- @e2e exclude {a table rule with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportPivotTableTest::testThePivotIsARowPerGroupAColumnPerColumnValueAndTheTotals (a missing pair is 0 for a count) and ::testAMissingPairIsEmptyForAMetricThatIsNotACountOrASum (empty for an avg)}

### Requirement: Calculated metrics MUST combine aggregations per group and annualise
A `metric` section MAY name `groupBy`; its expression is then evaluated per value of that field, with every aggregation in it grouped on that field and run once. A group an aggregation has no row for counts as 0, and a division by zero is empty for that group. `ANNUALISE(expr [, period])` multiplies its expression by 12 for `'month'` (the default), 4 for `'quarter'` and 52 for `'week'`. The result rounds to the section's `decimals`. No part of an expression is evaluated as code. A grouped metric returns its figures as the section's ordinary `groups` rows (`key`, `value`), so every writer (csv, xlsx, ods, html, pdf) renders it the way it renders any grouped section, with no writer change.

#### Scenario: Ratio between groups
- GIVEN counts of won and of all leads
- WHEN a computed metric `COUNT(status='won') / COUNT(*) * 100` is configured with `groupBy: owner`
- THEN the ratio appears per group with the configured precision, and a division by zero shows as empty
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportComputedMetricsTest::testARatioBetweenGroupsAppearsPerGroupAndADivisionByZeroIsEmpty

#### Scenario: Amount times rate
- GIVEN a sum of hours and a rate field
- WHEN a computed metric `SUM(hours) * AVG(rate)` with `decimals: 2` multiplies them
- THEN the result is correct to the cent
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportComputedMetricsTest::testAnAmountTimesARateIsCorrectToTheCent

#### Scenario: Annualise
- GIVEN a monthly recurring amount
- WHEN the annualise function is applied
- THEN the value is twelve times the monthly figure
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportComputedMetricsTest::testAnnualiseIsTwelveTimesTheMonthlyFigure

### Requirement: An objects section can count across the whole instance

A report section of source `objects` MAY declare `scope: instance`, on the section or on the template's `dataSource`, instead of a register and a schema. The engine SHALL then run the section's count on every register and schema of the instance with the reader's rights, leave out every pair the reader may not read, and add up the counts, per group key for a grouped section. Filters and the period SHALL apply to every pair exactly as they do on a register-and-schema section. An instance-wide section SHALL only count; any other metric, a series, a status history, `currentValue` and the per-object metrics SHALL be refused. A section of source `objects` with neither a register and a schema nor `scope: instance` SHALL be refused with the existing message when it is read for a report.

#### Scenario: An instance-wide section counts every object the reader may read

- **GIVEN** objects in two registers and three schemas, some of which the reader may not read
- **WHEN** a template section of source `objects` declares `scope: instance` instead of a register and a schema
- **THEN** its count is the number of objects across all of them that the reader may read
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportInstanceObjectsTest::testAnInstanceWideTotalCountsEveryObjectTheReaderMayRead

#### Scenario: Filters and periods work as on a scoped section

- **GIVEN** an instance-wide section with a filter on a metadata field (`owner` empty, `organisation` empty, `expires` before the period end, deleted)
- **WHEN** the template renders
- **THEN** the count honours the filter and the period exactly as a register-and-schema section does
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportInstanceObjectsTest::testFiltersAndThePeriodReachEveryPairAsOnAScopedSection

#### Scenario: A grouped instance-wide section adds up each group

- **GIVEN** an instance-wide section grouped by a field
- **WHEN** two schemas each answer a count for the same group key
- **THEN** the section carries that key once, with the two counts added up
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportInstanceObjectsTest::testAGroupedSectionAddsUpEachKeyAcrossThePairs

#### Scenario: A section without a scope is still refused

- **GIVEN** a section of source `objects` with neither a register and schema nor `scope: instance`
- **WHEN** the section is read for a report
- **THEN** it is refused with the existing message
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportSectionSourceTest::testASectionWithoutAScopeIsStillRefused

#### Scenario: A pair that fails for another reason fails the render

- **GIVEN** an instance-wide `objects` section and a pair whose aggregation fails for a reason other than not-authorized or not-found, such as a database error
- **WHEN** the template renders
- **THEN** the failure is logged with the register and schema and the render fails, so a low total never passes for a correct one
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportInstanceObjectsTest::testAFailureOtherThanNotFoundIsLoggedAndRethrownNotCountedAsZero

#### Scenario: A schema the runner reports as not found adds nothing

- **GIVEN** an instance-wide `objects` section and a schema the runner reports as not found
- **WHEN** the template renders
- **THEN** that pair adds nothing and the render does not fail
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportInstanceObjectsTest::testASchemaNotFoundThroughTheResolverAddsNothingAndLogsNothing

### Requirement: A template keeps its run-time parameters through an import

The `report-templates` schema MUST declare `parameters` so that a template shipped as a seed object keeps the parameters its filters name with `{"$param": "<name>"}`, and a render can bind them.

#### Scenario: A shipped template keeps its parameters
- **GIVEN** a template seed object with `parameters: [{name: administrationId, type: string, required: true}]` and a filter `{"$param": "administrationId"}`
- **WHEN** the register is imported and the object is read back
- **THEN** `parameters` is still on the object
- **AND** `POST /api/reports/generate` with `parameters: {administrationId: ...}` binds it
- @e2e exclude an HTTP contract with no screen of its own; asserted end to end by newman:tests/integration/openregister-report-template-parameters.postman_collection.json (import, read back, render bound and refused) and by phpunit:Search\Service\Reporting\ReportTemplatesRegisterTest::testTheSchemaDeclaresRunTimeParameters

### Requirement: Reports MUST offer percentiles and histograms over per-object values

A calculated metric MUST accept `MEDIAN(x)` and `P<n>(x)` for n from 1 to 99, where `x` is a numeric field or a `DATEDIFF`; the value is interpolated linearly between the two nearest ranks. A `histogram` section MUST count objects per bucket of a numeric `field` or of `dates`, with `buckets` as ascending upper bounds, each inclusive, and one more bucket above the last bound. `TODAY` as a date field MUST be the moment of the run. An object without a value MUST NOT be counted. Both MUST read the objects with the caller's rights.

#### Scenario: Median and percentile
- **GIVEN** a metric section over `DATEDIFF(closedAt, startedAt)`
- **WHEN** the metrics `MEDIAN` and `P90` are requested
- **THEN** the values equal a reference calculation on the same data
- @e2e exclude {a report computation with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportDistributionTest::testMedianAndP90EqualAReferenceCalculation}

#### Scenario: Age buckets
- **GIVEN** open objects with a `startedAt` date
- **WHEN** a histogram section buckets `DATEDIFF(TODAY, startedAt)` into 0-7, 8-30, 31-90 and more than 90 days
- **THEN** every object is counted in exactly one bucket and the buckets add up to the total
- @e2e exclude {a report computation with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportDistributionTest::testAgeBucketsCountEveryObjectOnceAndAddUpToTheTotal and phpunit:Search\Service\Reporting\ReportDateDifferenceTest::testTodayIsTheRunsMomentAndIsNotReadAsAField}

## Implementation
- **Aggregation API**: `AggregationRunner::run` ([`lib/Service/Aggregation/AggregationRunner.php`](../../../lib/Service/Aggregation/AggregationRunner.php)) supports `count / sum / avg / min / max / count_distinct + groupBy`, declared via the `x-openregister-aggregations` schema annotation. HTTP entry point: `GET /api/objects/aggregations/{register}/{schema}/{name}`. Per-aggregation TTL caching via [`AggregationCache`](../../../lib/Service/Aggregation/AggregationCache.php); eviction on object writes via `AggregationCacheInvalidationListener`.
- **Cross-register reporting**: GraphQL API ([`lib/Service/GraphQL/`](../../../lib/Service/GraphQL/)) auto-generates a schema spanning every register, supports cross-register queries with filter operators (`gte`, `lte`, `eq`, `in`), pagination, RBAC, and multi-tenancy.
- **Computed metrics**: schema properties carry the `computed` annotation (computed-fields spec) — operators define metrics as Twig expressions on the schema.
- **Declarative dashboards**: operator-imported `reports` register + `dashboard` schema (see [`lib/Resources/RapportageSchemas/report-bundle.json`](../../../lib/Resources/RapportageSchemas/report-bundle.json)). Dashboards are first-class objects: each carries a `widgets[]` array; the Vue [`ReportView`](../../../src/views/reports/ReportView.vue) maps widget `type` to `CnChartWidget` / `CnTableWidget` / `CnKpiGrid` / etc.
- **Widget shape validation**: [`WidgetAnnotationValidator`](../../../lib/Service/Aggregation/WidgetAnnotationValidator.php) runs at schema-save time on the optional `x-openregister-widgets` configuration annotation.
- **Server-side rendering**: [`ReportRenderService`](../../../lib/Service/Reporting/ReportRenderService.php) composes a dashboard into rendered bytes by resolving every widget's data via `AggregationRunner` / `GraphQLService`, then dispatching to the chosen format writer:
  - [`SpreadsheetReportWriter`](../../../lib/Service/Reporting/SpreadsheetReportWriter.php) — XLSX / ODS / CSV via PhpSpreadsheet (one sheet per widget + cover sheet).
  - [`HtmlReportWriter`](../../../lib/Service/Reporting/HtmlReportWriter.php) — print-friendly HTML.
  - [`PdfReportWriter`](../../../lib/Service/Reporting/PdfReportWriter.php): the HTML output written as an A4 portrait ODT and converted by the office server through `IConversionManager`.
  - HTTP entry point: `POST /api/reports/{id}/render?format=…`.
- **Scheduled rendering**: [`ReportRenderJob`](../../../lib/BackgroundJob/ReportRenderJob.php) daily TimedJob walks every dashboard, evaluates `schedule.active` + `schedule.intervalSec` against `lastRenderedAt`, renders to the configured `delivery.format`, and writes to the dashboard's Files folder via `IRootFolder`. Operator kill switch: `rapportage_scheduled_renders_enabled` app-config flag.
- **Phase 3 templates**: [`lib/Resources/RapportageSchemas/templates/woo.json`](../../../lib/Resources/RapportageSchemas/templates/woo.json) (Woo transparency) and [`lib/Resources/RapportageSchemas/templates/audit-trail.json`](../../../lib/Resources/RapportageSchemas/templates/audit-trail.json) (per-register/per-schema audit summary) are object-only configuration bundles operators import via `POST /api/configurations/import`.
- **OData v4**: [`ODataController`](../../../lib/Search/Controller/ODataController.php) over [`ODataService`](../../../lib/Search/Service/OData/ODataService.php) and [`ODataQueryTranslator`](../../../lib/Search/Service/OData/ODataQueryTranslator.php): `GET /api/odata` (service document), `/api/odata/$metadata` (CSDL) and `/api/odata/{register}/{schema}` (`$filter`, `$select`, `$orderby`, `$top`, `$skip`, `$count`, `@odata.nextLink`), read through `searchObjectsPaginated()` with RBAC, multi-tenancy, property rules and doelbinding. GraphQL stays available beside it.
- **Sync and BI options on the object list**: [`ListingSyncParams`](../../../lib/Controller/Support/ListingSyncParams.php): `_cursor` / `_nextCursor` keyset paging by UUID, the `If-Modified-Since` header, and `_format=jsonl` (`application/x-ndjson`, streamed 500 rows at a time).
- **Calculated metrics**: report template sections of type `metric` evaluate [`ReportMetricExpression`](../../../lib/Search/Service/Reporting/ReportMetricExpression.php); `DATEDIFF` is answered by [`ReportDateDifference`](../../../lib/Search/Service/Reporting/ReportDateDifference.php) over rows read by [`ReportRowReader`](../../../lib/Search/Service/Reporting/ReportRowReader.php).
- **Woo transparency**: [`TransparencyReportController`](../../../lib/Search/Controller/TransparencyReportController.php) over [`TransparencyComplianceReport`](../../../lib/Search/Service/Reporting/TransparencyComplianceReport.php): `GET /api/reports/woo-compliance` (figures per TOOI category, the annual report through the report writers, and the publication package).

## Standards & References
- **ISO 32000 (PDF specification)** — for PDF report generation
- **ECMA-376 / ISO/IEC 29500 (Office Open XML)** — for XLSX format
- **ISO/IEC 26300 (Open Document Format)** — for ODS format
- **RFC 4180** — for CSV format
- **RFC 7464** — for JSON Lines / NDJSON streaming format
- **PhpSpreadsheet** (https://phpspreadsheet.readthedocs.io/) — XLSX / ODS / CSV writer
- **`OCP\Files\Conversion\IConversionManager`**: Nextcloud's file conversion API, served by Collabora or Euro-Office
- **GraphQL** (https://graphql.org/) — primary BI-tool integration surface
- **WOO (Wet Open Overheid)** — Dutch transparency law requiring publication of government documents
- **WCAG 2.1 AA** — accessibility for generated PDF reports

## Cross-References
- **built-in-dashboards** — Phase 1 dashboard renderer composes the widget primitives defined here.
- **production-observability** — Operational metrics from `MetricsService` are complementary to the business-level reporting in this spec.
- **data-import-export** — Shares the `ImportHandler` / `ExportService` infrastructure for the bundle-import flow.
