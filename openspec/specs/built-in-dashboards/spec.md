---
status: redirect
---
# Built-in Dashboards

## Purpose

This spec is a redirect stub. The canonical specification for built-in dashboards lives in the root openspec (cross-app pattern). This stub exists to preserve the spec slug locally and MUST NOT be treated as authoritative.

## Requirements

### Requirement: Consult the canonical built-in-dashboards spec
Implementers MUST consult the canonical `built-in-dashboards` specification owned by the root openspec instead of treating this stub as authoritative.

#### Scenario: Locating the canonical spec
- **WHEN** a developer needs the requirements for built-in dashboards
- **THEN** they MUST refer to the canonical spec in the root openspec
- **AND** they MUST NOT derive normative behavior from this stub
- @e2e exclude a pointer for developers reading the spec tree; nothing in the app shows or drives it

### Requirement: DashboardService MUST assemble OR-canned statistics and chart payloads with fail-soft semantics

`DashboardService` MUST provide the read-side aggregation that powers OpenRegister's
built-in dashboards. It MUST produce per-register and per-schema statistics rollups, detect
orphaned items (objects and audit entries referencing register/schema combinations that no
longer exist), expose a size-recalculation pass, and assemble chart-ready
`{labels, series}` payloads by delegating to the underlying mappers. Every aggregation
method MUST be fail-soft: an underlying error MUST be logged and a well-formed
zero/empty envelope returned, except the register-listing and size-recalculation entry
points which MUST surface a wrapped exception to the caller.

#### Scenario: Registers-with-schemas rollup includes synthetic totals and orphaned rows
- **WHEN** `getRegistersWithSchemas()` is called
- **THEN** the result MUST begin with a synthetic `totals` register carrying system-wide statistics
- **AND** each real register MUST carry register-level stats and its schemas each carry schema-level stats
- **AND** the result MUST end with a synthetic `orphaned` register carrying statistics for items referencing non-existent register/schema combinations
- @e2e exclude {no screen: the shape of DashboardService::getRegistersWithSchemas, a PHP return value; the page that draws it is covered by without-the-parameter-the-answer-is-unchanged; asserted by DashboardServiceTest::testGetRegistersWithSchemasReturnsStructuredData}

#### Scenario: Statistics envelope is fail-soft
- **GIVEN** an underlying mapper throws while computing statistics
- **WHEN** `getStats()` (or `getOrphanedStats`, `getAuditTrailStatistics`, `getAuditTrailActionDistribution`, `getMostActiveObjects`) runs
- **THEN** the error MUST be logged
- **AND** a structurally-complete envelope with zero/empty values MUST be returned rather than propagating the exception
- @e2e exclude {no screen: a mapper that throws inside the service cannot be caused from a browser; asserted by DashboardServiceTest::testGetStatsErrorBranchReturnsZeroStructure and DashboardServiceTest::testGetAuditTrailStatisticsReturnsZeroOnError}

#### Scenario: Size recalculation re-saves entities and tallies outcomes
- **WHEN** `recalculateSizes()` / `recalculateLogSizes()` runs over the filtered entity set
- **THEN** each entity MUST be re-saved to trigger recomputation of its stored size
- **AND** the result MUST report `processed` and `failed` counts, a per-entity failure being logged and counted rather than aborting the run
- **AND** `recalculateAllSizes()` MUST combine object and log tallies into a `total` block
- @e2e exclude {no screen: no page calls the size recalculation, it is an API and service call; asserted by DashboardServiceTest::testRecalculateSizesCountsFailures and DashboardServiceTest::testRecalculateAllSizesCombinesResults}

#### Scenario: Calculate endpoint validates scope and reports a success rate
- **WHEN** `calculate($registerId, $schemaId)` runs
- **THEN** an unknown register or schema, or a schema not belonging to the given register, MUST raise a wrapped exception
- **AND** on success the response MUST include `status`, `timestamp`, `scope`, `results`, and a `summary` carrying `total_processed`, `total_failed`, and a computed `success_rate` percentage
- @e2e exclude {no screen: no page calls the calculate endpoint, its answer belongs in Newman; asserted by DashboardServiceTest::testCalculateWithSchemaNotBelongingToRegisterThrows and DashboardServiceTest::testCalculateSuccessRateWithProcessed}

#### Scenario: Chart-data assemblers return a labels-and-series envelope
- **WHEN** `getObjectsByRegisterChartData`, `getObjectsBySchemaChartData`, `getObjectsBySizeChartData`, or `getAuditTrailActionChartData` is called
- **THEN** the mapper-produced `{labels, series}` envelope MUST be returned
- **AND** on an underlying error an empty `{labels: [], series: []}` envelope MUST be returned after logging
- @e2e exclude {no screen: four PHP service methods whose return value the panels read; the drawn chart is covered by the-user-changes-the-date-range; asserted by DashboardServiceTest::testGetObjectsByRegisterChartDataReturnsData and DashboardServiceTest::testGetAuditTrailActionChartDataReturnsEmptyOnError}

### Requirement: The dashboard answer reads its audit totals in one grouped query

`GET /api/dashboard` SHALL read the audit trail totals of every stored
register/schema pair in one grouped query and answer from it the instance
totals, each register's and each pair's totals, and the orphaned totals. A row
SHALL count as orphaned unless both its stored register and schema equal the ids
of a register/schema combination that exists. When that read fails the answer
SHALL fall back to counting per register and per scope. The answer SHALL be the
same as before.

#### Scenario: a fleet install with orphaned audit rows
- **GIVEN** audit rows for valid pairs, for a schema outside its register, for an unknown register and without a register or schema
- **WHEN** an administrator reads `GET /api/dashboard`
- **THEN** the audit trail SHALL be read with one grouped query and no per-scope count
- **AND** the totals, register, pair and orphaned audit figures SHALL equal those of the per-scope counts
- @e2e exclude {query count has no screen of its own; covered by DashboardServiceAuditPairTotalsTest and the live byte comparison}

#### Scenario: the grouped read is not available
- **GIVEN** the every-pair read fails
- **WHEN** an administrator reads `GET /api/dashboard`
- **THEN** each register's totals SHALL come from the grouped read per register, and the instance totals and orphans from their own counts
- @e2e exclude the totals of GET /api/dashboard, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\DashboardServiceAuditPairTotalsTest::testRegisterAndPairTotalsComeFromOneGroupedRead

### Requirement: The object charts read their schemas in one query and count each table once per panels read

The objects-by-register and objects-by-schema charts SHALL load the schemas of
all register/schema pairs they walk in one query. Within one
`GET /api/dashboard/panels` request each pair's table SHALL be counted at most
once for both charts. A pair whose count fails SHALL stay out of both charts.
The chart answers SHALL be the same as before.

#### Scenario: both object charts in one panels read
- **GIVEN** 32 register/schema tables
- **WHEN** an administrator reads `GET /api/dashboard/panels`
- **THEN** each table SHALL be counted once, not twice
- **AND** the objects-by-register and objects-by-schema panels SHALL equal their own endpoints' answers
- @e2e exclude {count statements have no screen of their own; covered by MagicStatisticsHandlerPairWalkTest and the live comparison}

#### Scenario: a table that cannot be counted
- **GIVEN** a pair whose count fails
- **WHEN** both object charts are read in one window
- **THEN** that pair SHALL be in neither chart
- @e2e exclude query building has no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicStatisticsHandlerPairWalkTest::testAPairWhoseCountFailsStaysOutOfBothChartsInsideAWindow

### Requirement: The dashboard walks count their tables in a few statements

The totals walk and the object chart walk SHALL count the register/schema tables
they walk with one statement per 100 tables, each table's count being the same
query as its own count (filters, RBAC and multi-tenancy included). A table whose
count cannot be combined, or whose statement fails, SHALL be counted on its own
with the failure handling of before. The answers SHALL be the same as before.

#### Scenario: A fleet install counts its tables in a few statements
- **GIVEN** 573 register/schema tables
- **WHEN** an administrator reads `GET /api/dashboard` or `GET /api/dashboard/panels`
- **THEN** the tables SHALL be counted in 6 statements, not 573
- **AND** every total, register, schema and chart figure SHALL equal the per-table counts
- @e2e exclude {statement count has no screen; covered by UnionCountsTest, MagicStatisticsHandlerBatchedCountsTest and the live byte comparison}

#### Scenario: a statement that fails
- **GIVEN** a chunk whose combined statement fails
- **WHEN** the walk counts it
- **THEN** each table of that chunk SHALL be counted on its own
- @e2e exclude query building has no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicStatisticsHandlerBatchedCountsTest::testAFailedBatchLeavesEveryPairToItsOwnCount

### Requirement: The dashboard reads its chart and statistics panels in one request

`GET /api/dashboard/panels` SHALL answer the audit-trail action chart, the
objects-by-register, objects-by-schema and objects-by-size charts, the audit
trail statistics, the action distribution and the most active objects in one
response, keyed by panel, each with the HTTP status and body that panel's own
endpoint answers for the same parameters. A failing panel SHALL answer its own
error status and SHALL NOT fail the other panels. A non-admin caller SHALL be
refused with 403 and nothing SHALL be computed. On load, the OR Dashboard SHALL
read its panels through this one request.

#### Scenario: an administrator opens the OR Dashboard
- **GIVEN** an administrator opens the OR Dashboard
- **WHEN** the page loads its charts and statistics
- **THEN** it SHALL send one `GET /api/dashboard/panels` and no per-panel chart or statistics read
- **AND** every chart and statistics widget SHALL show the same data as from its own endpoint
- @e2e exclude {request count has no screen of its own; covered by dashboard.preload.spec.js, dashboard.watchers.spec.js and the live request timeline}

#### Scenario: one panel fails
- **GIVEN** the objects-by-schema chart fails on the server
- **WHEN** the dashboard reads its panels
- **THEN** that panel SHALL answer 500 with its error
- **AND** the other six panels SHALL answer 200 with their data
- @e2e exclude an HTTP contract of the panels read; the dashboard page draws what it is given; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Controller\DashboardControllerTest::testGetPanelsKeepsAFailingPanelToItself

#### Scenario: a non-admin asks for the panels
- **GIVEN** a signed-in user who is not an administrator
- **WHEN** they request `GET /api/dashboard/panels`
- **THEN** the answer SHALL be 403 and no panel SHALL be computed
- @e2e exclude an HTTP contract (403) with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Controller\DashboardControllerTest::testAnalyticsEndpointsRejectNonAdmin

### Requirement: The dashboard's search-trail reads go out together

The OR Dashboard SHALL request the search-trail statistics and the popular search
terms at the same time, not one after the other. When either read fails, the
search-trail widgets SHALL show the empty defaults, set only after both reads have
settled.

#### Scenario: a full load of the OR Dashboard
- **GIVEN** a user opens the OR Dashboard
- **WHEN** the page loads its search-trail widgets
- **THEN** `GET /api/search-trails/popular-terms` SHALL be sent before `GET /api/search-trails/statistics` has answered
- @e2e exclude {request order has no screen of its own; covered by DashboardIndex.methods.spec.js and the live request timeline}

#### Scenario: the statistics read fails
- **GIVEN** the statistics read fails and the popular-terms read is still running
- **WHEN** the popular-terms read answers
- **THEN** the widgets SHALL show the empty search-trail defaults
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/dashboard/DashboardIndex.methods.spec.js 'falls back to empty search data only after both reads settled' (a rejected statistics read sets nothing while the popular terms still run, then the empty defaults)}

### Requirement: A view that shows only the dashboard totals reads only the totals

`GET /api/dashboard` SHALL accept `_totals=1` and then answer only the System
Totals and the Orphaned Items entries, with the same statistics as the full
answer, building no register entry. A view that shows only those totals (the
Registers sidebar) SHALL read that answer instead of the full one, and SHALL
take register and schema counts from the register list it already holds.

#### Scenario: The Registers sidebar reads the totals only

- **GIVEN** an install with many registers and schemas
- **WHEN** a user opens the Registers page
- **THEN** the page reads `GET /api/dashboard?_totals=1`
- **AND** the answer holds exactly the System Totals and Orphaned Items entries
- **AND** the sidebar shows the same totals, register count and schema count as before
- @e2e exclude {the read and its answer are below the screen; asserted by phpunit:Search\Controller\DashboardControllerTest::testIndexHandsTheTotalsOnlyFlagToTheService (the page sends `_totals=1`), phpunit:Service\DashboardServiceAuditPairTotalsTest::testATotalsOnlyAnswerHoldsTheTotalsAndOrphansAndNoRegisterEntry (exactly the System Totals and Orphaned Items, the same totals as the full answer) and jest:src/store/modules/dashboard.preload.spec.js 'the sidebar loads only the totals' (the sidebar keeps the totals and the orphaned items from that one read)}

#### Scenario: Without the parameter the answer is unchanged

- **GIVEN** the OpenRegister dashboard page
- **WHEN** it reads `GET /api/dashboard`
- **THEN** the answer holds the System Totals, every register entry and the Orphaned Items
- @e2e exclude {no screen: no page sends the read without a parameter any more (the dashboard and Registers pages read `_totals=1`, the register list reads `_schemas=stats`), so this is an API compatibility promise and belongs in Newman; asserted by DashboardControllerTest::testIndexWithoutTheFlagAsksForTheFullAnswer}

### Requirement: The app opens on a dashboard of registers, counts and activity (REQ-ADS-002)

Opening OpenRegister SHALL show a dashboard at the app's root route. It SHALL show the number of objects with the number of registers they span, the number of registers, the number of schemas and the number of searches with their success rate, and a chart of object events (create, update, delete) over a date range the user can change. The counts SHALL cover only what the user may read. A refresh action SHALL reload the figures, and a failed figure SHALL show as unavailable without blanking the rest.

#### Scenario: A user opens the app
- **GIVEN** a user who may read two registers holding 120 objects
- **WHEN** the user opens `/apps/openregister/`
- **THEN** the dashboard shows 120 objects across 2 registers, the register and schema counts and the activity chart

#### Scenario: A count not read yet is not shown as zero
- **GIVEN** the System Totals read is still running and the charts already answered
- **WHEN** the dashboard renders
- **THEN** the Objects and Events cards show a loading icon, not `0`, until the totals arrive (openregister#10010)
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/dashboard/DashboardIndex.mount.spec.js 'keeps the Objects and Events cards loading until the totals arrive, also when the charts answered first' and jest:src/views/dashboard/DashboardKpiCard.spec.js 'shows a loading icon instead of a value and no sub line while loading'}

#### Scenario: The user changes the date range
- **GIVEN** the dashboard open
- **WHEN** the user picks the last 30 days
- **THEN** the activity chart shows events of the last 30 days

### Requirement: The orphaned-items walk reads the registers' schemas in one query

Before the Orphaned Items walk finds each register's linked schemas, the
dashboard SHALL load all of them (each numeric id once) in one query, whatever
register or schema the answer is scoped to. When that read fails each schema
SHALL be read on its own, as before. The answers SHALL be the same as before.

#### Scenario: a register-scoped totals read on a fleet install
- **GIVEN** 31 registers linking 386 schemas
- **WHEN** an administrator reads `GET /api/dashboard?_totals=1&registerId=28`
- **THEN** the linked schemas SHALL be read in one query, not one per schema
- @e2e exclude {query count has no screen; covered by DashboardServiceOrphanWalkPreloadTest and the live comparison}

<!-- Added by change dashboard-counts-skip-empty-tables (archived 2026-12-05). -->

### Requirement: A dashboard table without rows is counted without its filters

Before counting the tables of a totals or chart walk with their filters, the
dashboard SHALL count the rows of the tables the database catalogue estimates at
no rows (all of them when there is no estimate) without filters, in one statement
per 100 tables. A table without any row SHALL count 0 without a filtered count. Every other table SHALL be counted
as before. When that statement fails, every table SHALL be counted as before.
The answers SHALL be the same as before.

#### Scenario: a fleet install with many empty tables
- **GIVEN** 383 register/schema tables of which 310 hold no row
- **WHEN** an administrator reads `GET /api/dashboard?_totals=1` or `GET /api/dashboard/panels`
- **THEN** filtered count queries SHALL be built only for the 73 tables with rows
- **AND** every total and chart figure SHALL equal the per-table filtered counts
- @e2e exclude {query building has no screen; covered by MagicStatisticsHandlerEmptyTablesTest and the live byte comparison}

#### Scenario: the probe fails
- **GIVEN** the unfiltered count statement fails
- **WHEN** the walk counts its tables
- **THEN** every table SHALL be counted with its filters, as before
- @e2e exclude query building has no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicStatisticsHandlerEmptyTablesTest::testAFailedProbeCountsEveryTableAsBefore

<!-- Added by change dashboard-read-schema-stats-only (archived 2026-12-06). -->

### Requirement: The dashboard read can carry schema ids with their statistics only

`GET /api/dashboard` with `_schemas=stats` SHALL answer the same entries as without
it, except that each schema in a register entry's `schemas` SHALL be only its `id`
and its `stats`, in the same order. Without the parameter the answer SHALL be
unchanged. The dashboard store SHALL read `_schemas=stats` and put back each schema
from the schema list with its `stats`; when a register lists a schema the list does
not hold, or a read fails, it SHALL read the full answer.

#### Scenario: A fleet install carries schema ids with their statistics
- **GIVEN** 32 registers listing 405 schema entries
- **WHEN** the dashboard store loads its registers
- **THEN** the answer SHALL carry each schema as `{ id, stats }`
- **AND** the store SHALL hold the same registers and schemas as the full answer gave
- @e2e exclude {the store state has no screen of its own; covered by dashboardSchemaJoin.spec.js and the live comparison}

#### Scenario: a schema the reader's list does not show
- **GIVEN** a register lists a schema id that the schema list does not hold
- **WHEN** the dashboard store loads its registers
- **THEN** it SHALL read the full answer and hold it as before
- @e2e exclude {the store state has no screen of its own; asserted by jest:src/store/modules/dashboard.watchers.spec.js 'reads the full answer and holds it as before when a register lists a schema the schema list does not hold' (the _schemas=stats read, then a second read without it, and the store holds the full registers) and src/store/modules/dashboardSchemaJoin.spec.js 'answers null when an entry names a schema the list does not hold'}

<!-- Added by change or-dashboard-schema-rows-in-batches (archived 2026-12-06). -->

### Requirement: The dashboard's Objects by Schema table gets its rows in batches

The OpenRegister dashboard SHALL give its Objects by Schema table the first 24 rows when
the chart data arrives and the remaining rows in batches of 24 when the browser is idle,
until the table holds every row in the chart data's order. When the chart data changes,
the table SHALL keep at least the rows it showed. Leaving the page SHALL stop the batches.

#### Scenario: a fleet install with 378 schemas in the chart
- **GIVEN** the objects-by-schema chart data holds 378 entries
- **WHEN** an administrator opens the dashboard
- **THEN** the table SHALL show 24 rows with the answer
- **AND** it SHALL hold all 378 rows after the idle-time batches

<!-- Added by change register-detail-schema-cards-in-batches (archived 2026-12-06). -->

### Requirement: The register page mounts its schema cards in batches

The register detail page SHALL mount the first 24 schema cards at once and the remaining
cards in batches of 24 when the browser is idle, until every card is mounted. When the
schema list changes, the page SHALL keep at least the cards it showed. Leaving the page
SHALL stop the batches.

#### Scenario: a register with 198 schemas
- **GIVEN** a register that lists 198 schemas
- **WHEN** an administrator opens its page
- **THEN** 24 cards SHALL mount with the page
- **AND** the other cards SHALL mount in idle-time batches of 24 until all 198 show
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/register/RegisterDetail.logic.spec.js 'mounts 24 cards of a register with 198 schemas and the rest in idle-time batches of 24 until all show'}

#### Scenario: the schema list refreshes
- **GIVEN** the page shows 60 cards
- **WHEN** the schema list is read again
- **THEN** the page SHALL keep showing at least those 60 cards
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/register/RegisterDetail.logic.spec.js 'keeps the cards it had when the schema list is refreshed'}

### Requirement: The dashboard MUST expose a registers-with-schemas data feed

`DashboardController::index` (`@NoAdminRequired`, `@NoCSRFRequired`) MUST return
every register together with its schemas and per-schema statistics, optionally
filtered by register or schema.

#### Scenario: List registers with schemas and stats
- **GIVEN** a request to the dashboard index feed
- **WHEN** `DashboardController::index` calls `DashboardService::getRegistersWithSchemas` (passing optional `registerId` / `schemaId`)
- **THEN** the response MUST be `{registers: [...]}` where each register carries its `schemas[]` and a `stats` block (objects / logs / files / webhookLogs totals and sizes)
- **AND** pagination and routing params (`id`, `_route`, `limit`, `offset`, `page`) MUST be stripped before the service call
- **AND** on failure the response MUST be `{error: <message>}` with HTTP status 500
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Search\Controller\DashboardControllerTest::testIndexSuccess (the answer is `{registers}`), Search\Service\DashboardServiceTest::testGetRegistersWithSchemasReturnsStructuredData (each register carries its schemas and a stats block), Search\Controller\DashboardControllerTest::testIndexPassesOnlyTheScopeAndNotThePagingParameters (id, _route, limit, offset and page never reach the service) and Search\Controller\DashboardControllerTest::testIndexException (500 with `{error}`)

### Requirement: The dashboard MUST expose an on-demand size-calculation trigger

`DashboardController::calculate` (`@NoAdminRequired`, `@NoCSRFRequired`) MUST
recompute object and log storage sizes, optionally scoped to a register or
schema.

#### Scenario: Trigger size calculation
- **GIVEN** a request with optional `registerId` / `schemaId`
- **WHEN** `DashboardController::calculate` calls `DashboardService::calculate`
- **THEN** the response MUST contain the calculation result (status, scope, results, summary) with HTTP status 200
- **AND** on failure the response MUST be `{status: 'error', message: <message>, timestamp: <ISO-8601>}` with HTTP status 500
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Search\Controller\DashboardControllerTest::testCalculateSuccess (200 with the calculation result as the body) and Search\Controller\DashboardControllerTest::testCalculateException (500 with exactly status error, the message and an ISO-8601 timestamp)

### Requirement: The dashboard MUST expose audit and object chart & statistics feeds

`DashboardController` MUST expose the fixed widget data feeds that drive the
dashboard charts and sidebar statistics. Each feed (`@NoAdminRequired`,
`@NoCSRFRequired`) accepts optional `registerId` / `schemaId` filters and maps
any exception to `{error: <message>}` with HTTP status 500.

#### Scenario: Audit-trail action chart over a date range
- **GIVEN** a request with optional `from` / `till` (`Y-m-d`) and scope filters
- **WHEN** `getAuditTrailActionChart` calls `DashboardService::getAuditTrailActionChartData`
- **THEN** the response MUST be a chart shape `{labels: [...], series: [{name, data: [...]}]}`
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Search\Controller\DashboardControllerTest::testAuditReadsHandTheirFiltersToTheService (from/till and the scope reach the service as one period) and Search\Service\DashboardServiceTest::testGetAuditTrailActionChartDataWithDateFilters (the chart comes back as labels and series)

#### Scenario: Object distribution charts
- **GIVEN** a request with optional scope filters
- **WHEN** `getObjectsByRegisterChart`, `getObjectsBySchemaChart`, or `getObjectsBySizeChart` is called
- **THEN** each MUST return `{labels: [...], series: [...]}`
- **AND** `getObjectsBySizeChart` labels MUST be the fixed size buckets (`0-1 KB`, `1-10 KB`, `10-100 KB`, `100 KB-1 MB`, `> 1 MB`)
- @e2e exclude a PHP service call with no screen of its own; asserted by phpunit:Search\Service\DashboardServiceTest::testGetObjectsByRegisterChartDataReturnsData, testGetObjectsBySchemaChartDataReturnsData and testGetObjectsBySizeChartDataReturnsData

#### Scenario: Audit statistics and most-active objects over a look-back window
- **GIVEN** a request with optional scope filters and a `hours` look-back (default 24)
- **WHEN** `getAuditTrailStatistics`, `getAuditTrailActionDistribution`, or `getMostActiveObjects` is called
- **THEN** `getAuditTrailStatistics` MUST return action totals `{total, creates, updates, deletes, reads}`
- **AND** `getAuditTrailActionDistribution` MUST return `{actions: [{name, count}]}`
- **AND** `getMostActiveObjects` MUST return `{objects: [{id, name, count}]}` limited by the optional `limit` (default 10), logging the error context on failure before returning HTTP 500
- @e2e exclude a PHP service call with no screen of its own; asserted by phpunit:Search\Service\DashboardServiceTest::testGetAuditTrailStatisticsReturnsData, testGetAuditTrailActionDistributionReturnsData and testGetMostActiveObjectsReturnsData, and Search\Controller\DashboardControllerTest::testAuditReadsDefaultWithoutQueryParameters and testAFailedMostActiveReadLogsItsContextBeforeTheFiveHundred
