# Tasks: Rapportage en BI Export

- [x] Implement: The system MUST provide a general-purpose aggregation API
      DONE: the API exists as `GET /api/objects/aggregations/{register}/{schema}/value|grouped|timeseries` (count, sum, avg,
      min, max, groupBy, filters, `metrics[...]` lists), with the spec's short spelling `metric=count,sum,avg&field=bedrag`
      (count takes no field); pinned in `AggregationControllerValueGroupedTest`. The spec's own path
      `GET /api/objects/{register}/{schema}/aggregate` (`AggregationController::report()`) answers
      `{results: [{<groupField>: ..., <metric>: ...}], total, metric, field}`, reads `groupBy=@self.created`, fills every
      bucket of an `interval` series (0 for count and sum, labelled `2026-01`; the last twelve buckets without `from`/`to`)
      and filters rows with `having[<metric>][gt|gte|lt|lte|eq|ne]=<n>` after aggregating; RBAC stays in the runner.
      Pinned in `AggregationControllerReportTest`, `AggregateReportEnvelopeTest` and `AggregateReportPeriodsTest`.
- [x] Implement: The system MUST support configurable report templates
      DONE: templates are objects of the `report-templates` schema in the `report-templates` register
      (`lib/Settings/report_templates_register.json`, imported by the `ImportReportTemplatesRegister` repair step).
      A template names `dataSource` (register, schema, filters), `dateField` (the date property a period narrows,
      `_created` when empty), `sections`, `formats` and `branding.organisation`. A section is `total` (one number),
      `grouped` (count, sum, avg, min or max per value of `groupBy`, every key in `rows` present with 0) or `series`
      (a count per `interval` bucket, every bucket present); a section may name its own register, schema, filters and
      date property, and `compareWithPreviousYear` adds it again one year earlier. `POST /api/reports/generate`
      (`{templateId, dateRange: {from, to}}` or `{templateId, year}`, `format` pdf by default, also ods, xlsx, csv,
      html) loads the template with the caller's rights, counts every section with them (a section the caller may
      not read is a 403 for the whole report, never a report with a section left out) and renders it through the
      existing report writers. Pinned in `ReportTemplateGeneratorTest`, `ReportTemplateControllerTest` and
      `ImportReportTemplatesRegisterTest`. Not in this slice: a Nextcloud Files target path, logo branding and
      the summary section types of custom calculated metrics (median, share within a term).
- [x] Implement: The system MUST support scheduled report generation
      DONE: scheduled reports (`ScheduledReportService`, `ScheduledReportJob`, `/api/scheduled-reports`) already wrote
      exports into the owner's Files on a daily, weekly or monthly schedule, notified the owner, mailed recipients
      (`deliveryMode` email|both, directly through Nextcloud's mailer rather than n8n) and recorded every run with a
      retention its sweep enforces (`ExportRunRecorder`, 7 days by default or the export profile's). This slice adds
      the template report: `kind: report-template` with `options: {templateId, period, format}` renders a report
      template (`ScheduledTemplateReport`) as the owner over the period that just ended (`previous-day`,
      `previous-week` Monday to Sunday, `previous-month`, `previous-quarter`, `previous-year`; previous month by
      default), in pdf (default), xlsx, ods, csv or html, and hands the file to the same Files/e-mail legs and run
      record as `<name>_<date>.<format>`. It needs no register or schema; a section the owner may not read fails the
      run. Pinned in `ScheduledTemplateReportTest` and `ScheduledReportTemplateRunTest`; live on Nextcloud 34 +
      PostgreSQL 16 (5 Dec): a weekly report created through the API and run through cron wrote
      `wekelijks-sjablonen-rapport_2026-12-05.ods` covering 2026-11-23/2026-11-29 into `Reports/Sjablonen/`; pdf
      needs an office server, which the sandbox lacks, and says so in the run's error.
- [x] Implement: The system MUST support export in CSV, Excel, PDF, and ODS formats
      ODS DONE: `format=ods` on `GET /api/objects/{register}/{schema}/export` writes the Excel export's
      spreadsheet with PhpSpreadsheet's Ods writer (`application/vnd.oasis.opendocument.spreadsheet`), pinned in
      `ObjectsControllerTest::testExportReturnsOdsWithTheSameSheetAsExcel`. CSV, Excel and a PDF table existed;
      PDF DONE: the report section carries the title, generation time, object count, the applied filters and a
      status breakdown with counts and percentages (only for a readable, unmasked status column), on A4 landscape with
      "Page n / N" in the footer; pinned in `ExportServicePdfTest::testBuildPdfSectionSummarisesTheStatusAndTheFilters`.
- [x] Implement: The system MUST provide chart data API endpoints for frontend visualization
      DONE: `GET /api/objects/{register}/{schema}/chart?type=bar|line|area|pie|doughnut` takes every parameter of
      `/aggregate` (groupBy, metric/field, metrics[...], interval with from/to, having, filters), runs that report
      (so RBAC, multi-tenancy and the gap-filled buckets come with it) and answers `{type, labels, series: [{name,
      data}]}`, or for pie/doughnut `{type, labels, series: [values], percentages}` (one decimal). `type` defaults
      to bar; an unknown type is a 400 before anything is read; a refused report is answered as it is. The reshaping
      is `AggregateChartData`; pinned in `AggregateChartDataTest` and `AggregationControllerChartTest`.
- [x] Implement: The system MUST support cross-register reporting
      DONE: `GET /api/reports/aggregate` (`CrossRegisterReportController`, `CrossRegisterReport`) discovers the
      register/schema pairs through `getAllRegisterSchemaPairs()` and runs each one through the aggregation runner,
      so RBAC and multi-tenancy apply per pair and a pair the caller may not read is left out without an error or a
      name. Without `interval` it answers `{total, byRegister: [{register, count}], metric, field}` (count, sum, min,
      max; avg is a 400 because an average of averages is not one); with `groupBy=@self.created&interval=month` a
      count series `{labels, series: [{name: <register>, data}]}`, every bucket filled. `registers=a,b` narrows by
      slug or id. Counted through the runner rather than `MagicStatisticsHandler::getStatistics()`, which reads
      every table without the caller's RBAC. Pinned in `CrossRegisterReportTest` and
      `CrossRegisterReportControllerTest`.
- [x] Implement: The system MUST support date range filtering and period-over-period comparison
      DONE: `from`/`to` on `/api/objects/{register}/{schema}/aggregate` narrow a categorical report to `_created` in
      that range (a date-only `to` covers the whole day); `trend=true` on an `interval` series gives each bucket
      `previous<Metric>` and its percentage `change` (null for the first). `GET /api/reports/compare` runs one metric
      over `period1.from/to` and `period2.from/to` and returns both with their labels (`Q1 2026`) and
      `change: {absolute, percentage}`. Pinned in `AggregationControllerReportTest` and `AggregateReportPeriodsTest`.
- [x] Implement: The system MUST support custom calculated metrics
      PARTLY DONE (5 Dec, or-06): a template section `type: metric` with an `expression` over aggregations of its
      source: numbers, `+ - * /`, brackets, `COUNT(*)`, `COUNT(field='value')`, `COUNT(field!='value')`, and
      `SUM`, `AVG`, `MIN`, `MAX` of a field (`ReportMetricExpression`, a parser for exactly that grammar, nothing
      else is evaluated). Every call is one aggregation with the caller's rights over the section's source and
      period. The value is rounded to `decimals` (1 by default), carries its `unit`, and `thresholds`
      (`[{min, level}]`, the floor without `min`) give its `level`, returned with the thresholds as `metric` beside
      the section's `groups`; a division by zero has no value and no level. A bad expression or threshold is a 400
      before anything is read. `COUNT(status='afgehandeld') / COUNT(*) * 100` over 125 of 200 is 62.5; 85 with
      green >= 90, yellow >= 75 is yellow (`ReportMetricExpressionTest`, `ReportTemplateGeneratorTest`). The
      report-templates schema accepts the section (descriptor 1.1.0). Live on Nextcloud 34 + PostgreSQL 16: a
      template with a metric section generated as html. `DATEDIFF(<later>, <earlier>[, 'days'|'weeks'|'hours'|
      'minutes'|'seconds'])` (5 Dec, or-06) is the average over the section's objects of the first date minus the
      second (`ReportDateDifference`): the runner aggregates one column at a time and cannot subtract two per
      object, so the objects are read through the object search with RBAC and multi-tenancy on, 500 at a time in
      UUID order, filtered by the section's filters and period; an object missing either date does not count, a
      date property the caller may not read refuses the metric (403), and above 50,000 objects it is a 400 rather
      than a figure over part of them. Pinned in `ReportDateDifferenceTest` and `ReportMetricExpressionTest`. Live
      on Nextcloud 34 + PostgreSQL 16: `DATEDIFF(@self.updated, @self.created, 'minutes')` over the three meldingen
      `in behandeling` rendered 5.39, the average computed by hand from their timestamps.
- [x] Implement: Reports and exports MUST enforce RBAC permissions
      DONE (verified 5 Dec, no new code): a cross-register report leaves out every register/schema pair the caller
      may not read, without an error or a name (`CrossRegisterReportTest`); an aggregation over a property the caller
      may not read is refused with a 403 rather than computed or zeroed (`AggregationRunner::assertFieldsAreReadable()`,
      `AggregationRunnerAdhocPropertyReadTest`); a template report refuses the whole report when a section is not
      readable (`ReportTemplateGeneratorTest`); exports drop a property the caller may not read together with its
      companion column, and add the `@self` metadata columns for administrators only
      (`ExportServiceTest::testExportToExcelSkipsRbacRestrictedProperties`, `testExportToCsvWithRbacRestrictions`,
      `testExportToExcelAddsMetadataColumnsForAdmin`, `testExportToExcelNoMetadataForNonAdmin`).
- [x] Implement: The system MUST support report caching for performance
      PARTLY DONE: the report, chart and ad-hoc aggregation responses now carry `X-Cache: HIT|MISS` beside the
      existing `X-OR-Cache`; results were already cached per caller and organisation by `AggregationCache` and evicted
      on every object create, update, delete and transition by `AggregationCacheInvalidationListener`. TTL: the delta
      now says 60 s, the TTL the aggregations-backend-native capability requires (it said 5 minutes; with eviction
      on every write the TTL only bounds staleness, and the capability spec is the one in force; DECISION or-06,
      5 Dec). Scheduled report output: the scheduled job renders the file once and writes it into the owner's
      Files (`ScheduledReportService`, verified live in run 2: `Reports/Sjablonen/...ods`), so every later download
      is that stored file. Verified live 5 Dec on Nextcloud 34 + PostgreSQL 16 behind nginx + php-fpm with opcache
      and APCu (sandbox reference stack): `/aggregate?groupBy=status` answered MISS then `X-Cache: HIT`, a HIT in
      43.8 ms median end to end with an app password (a bare Nextcloud capabilities request: 41.8 ms), and a
      create in between evicted it (MISS, the new count). Without a memory cache configured
      (`memcache.local`) every request is a MISS, as the capability spec says.
- [x] Implement: The system MUST support WOO transparency reporting
      DONE (5 Dec, or-06): `GET /api/reports/woo-compliance?register=<r>[&schema=<s>]&year=<YYYY>` (`WooReportController`,
      `WooComplianceReport`) reads the documents with the caller's rights (`ReportRowReader`: object search with RBAC and
      multi-tenancy, a property the report reads but the caller may not is a 403, above 50,000 documents a 400) and
      judges each against its deadline: on time (published on or before the deadline day), late, not yet published
      (of which overdue), or published without a deadline. A document belongs to the year of its deadline, else its
      publication date, else its creation; a publication date in the future is not published. Per category and in
      total: `total, onTime, late, notPublished, overdue, publishedWithoutDeadline, compliance` with compliance
      `onTime / total * 100`, one decimal. Field names are configuration (`categoryField`, `publishedField`,
      `deadlineField`, `titleField`; defaults `categorie`, `publicatiedatum`, `wettelijke_deadline`, `titel`).
      Categories match the TOOI Woo information categories (the 17 of `tooi-informatiecategorieen`, where the spec
      names 11) by URI or label. `format=pdf|html|xlsx|ods|csv` writes the annual report through the report writers
      (which now render a table with named columns): every category with its counts, timeliness, the previous year
      beside this one, and the documents with their status. `format=plooi` downloads the publication package: every
      document of the year with a publication date, with identifier, title, category, publication date and document
      reference, and its metadata under the DiWoo element names (`identifiers`, `titelcollectie.officieleTitel`,
      `classificatiecollectie.informatiecategorieen` with the TOOI resource); it is not a full DiWoo XML document
      (that also needs the publisher and an MDTO block). Pinned in `WooComplianceReportTest`,
      `ReportColumnTableTest` and `ReportDateDifferenceTest`. Live on Nextcloud 34 + PostgreSQL 16 (5 Dec): 6
      documents of 2025 in three categories (by label, by TOOI URI, by lower-case label) gave 3 on time, 1 late, 1
      overdue, 1 without deadline, compliance 50.0; html and xlsx annual reports with all 17 categories and the 2024
      comparison; the package listed the 5 published documents; a user who may not read `wettelijke_deadline` got a
      403. PDF needs an office server, which the sandbox lacks (501, as for every PDF report here).
- [x] Implement: The system MUST support audit report generation
      DONE: `GET /api/reports/audit` (`AuditReportController`, administrators only through the in-body administrator check:
      401 without a user, 403 for anyone else, before anything is read) takes `register` (slug or id; unknown is a
      404), `userId`, `from`, `to` (a date-only `to` covers the whole day; a bad date is a 400) and `format` (xlsx by
      default, ods, csv; anything else is a 400). `AuditReport` reads the trail through the audit page query's
      `collect()` (the audit page's own filters and period, up to 50,000 entries, and says when it was cut) and lists
      one row per entry, newest first: timestamp, action, object UUID, object name, user ID, IP address and the names
      of the changed fields (never their values). The summary (total, entries per action, the ten most active
      objects) is counted from the same rows, so it always agrees with the list and honours the user filter, which
      `DashboardService`'s statistics do not take. `AuditReportFile` writes an "Audit trail" and a "Summary" sheet
      (CSV carries the entries only), and keeps a value that starts like a formula as text. Pinned in
      `AuditReportTest`, `AuditReportFileTest` and `AuditReportControllerTest`.
- [x] Implement: The system MUST enforce multi-tenant reporting isolation
      DONE (verified live 5 Dec, or-06, no new code): reports, charts, template sections and cross-register reports
      all count through the aggregation runner, which applies the same organisation scope as the list
      (`AggregationRunner::nativeOrganisationScope()` over `MagicOrganizationHandler`). On Nextcloud 34 +
      PostgreSQL 16 with three organisations (Default, Utrecht, Amsterdam), each with one person in the same
      schema: `/aggregate?groupBy=naam` answered Utrecht's user Utrecht's row plus the Default Organisation's
      (shipped configuration, REQ-OTS-004), Amsterdam's user Amsterdam's plus Default's, a Default-only user only
      Default's, and an instance administrator all three. `_multi=false` widened nothing for the non-administrators;
      administrators read across tenants (here through `adminOverride`, on by default). A scheduled report runs as
      its owner (`ScheduledReportService::runOne()` puts the owner in the session), so it counts in the owner's
      organisation; exports pass `_multitenancy` as before.
- [x] Implement: The system MUST provide an OData v4 endpoint for external BI tool integration
      DONE (5 Dec, or-06): `GET /api/odata` is the service document (one entity set per register/schema pair the
      caller may read, named `<register>_<schema>`, url `<register>/<schema>`), `GET /api/odata/$metadata` the CSDL
      (one open entity type per set, keyed on `id`, scalar properties typed from the schema, `created`, `updated`,
      `owner`, `organisation`), and `GET /api/odata/{register}/{schema}` a page: `{@odata.context, @odata.count,
      value, @odata.nextLink}`, 100 rows without `$top`, at most 1000 per page, a larger `$top` served in pages.
      `$filter` takes `eq ne gt ge lt le`, `and` and brackets over quoted text, numbers, booleans and dates;
      `status eq 'nieuw' and created gt 2026-01-01` becomes `{status: nieuw, @self: {created: {gt: 2026-01-01}}}`.
      `or`, `not`, functions and `null` are a 400 naming what is not supported, never a page that ignored part of
      the filter. `$select`, `$orderby` (metadata as `@self.<column>`), `$skip` and `$count` as OData defines them.
      Read through `ObjectService::searchObjectsPaginated()` with RBAC and multi-tenancy on; property rules and the
      explicit-reveal mask apply before `$select`; a schema whose purpose (doelbinding) is not accepted is left out
      of the documents and refused on its set as the REST list refuses it; an unreadable or unknown set is a 404.
      `ODataQueryTranslator`, `ODataService`, `ODataController`; pinned in `ODataQueryTranslatorTest` and
      `ODataServiceTest`. Live on Nextcloud 34 + PostgreSQL 16 (5 Dec) with Basic auth: 228 meldingen, 100 per
      page with nextLink, the spec's filter plus `bedrag ge 100` gave 43, `$select`/`$orderby`/`$top` honoured;
      a `medewerkers` user saw `zaken/meldingen` but not `zaken/geheim` (404, absent from `$metadata`) and no `bsn`
      (admin-only property), with the same 228 total as the REST list.
- [x] Implement: The system MUST support API access for external BI tools beyond OData
      DONE (5 Dec, or-06): on `GET /api/objects/{register}/{schema}` (`ListingSyncParams`, wired in
      `ObjectsController::index()`): `_cursor` pages by UUID (empty for the first page, then the response's
      `_nextCursor`, null on the last page); it orders by `@self.uuid` and starts after the cursor, so a full sync
      neither skips nor repeats an object, and is a 400 with `_order`, `_page` or `_offset` or a malformed cursor.
      `If-Modified-Since` narrows to objects updated after it (a create sets `updated`), keeping any `@self[updated]`
      bound the caller sent; an unreadable date is ignored (RFC 9110); with `_includeDeleted=true` soft-deleted
      objects come along. `_format=jsonl` answers `application/x-ndjson`, one object per line, read and written 500
      rows at a time through the same cursor, so the set is never held in memory; `_limit` caps the lines. Every
      option runs through the ordinary listing, so RBAC, multi-tenancy, property rules and doelbinding are unchanged.
      `_fields` existed. Pinned in `ListingSyncParamsTest`; the ObjectsController unit tests (1067) stay green. Live
      on Nextcloud 34 + PostgreSQL 16 (5 Dec): 228 objects synced in 5 cursor pages of 50, every UUID once and in
      order; `If-Modified-Since` after updating 3 and creating 1 returned exactly those 4, after a delete it returned
      the deleted one only with `_includeDeleted=true`; `_format=jsonl` streamed 228 lines, and a user without
      the admin-only `bsn` property got none of it.
