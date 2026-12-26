## Tasks

- [x] 1. Write the OpenSpec change `report-status-history` (engine extension E7b) against `rapportage-bi-export` with these scenarios.
- [x] 2. Add `statusHistory` as a data source over the audit trail of a chosen field: `ReportSectionSource::$statusField`, `ReportStatusHistory`, the hook in `ReportSectionQuery::data()`, and the `AuditTrailPagesInterface` binding in `DbRegistrar`.
- [x] 3. Index what the query needs: each object's history is read through the existing `object_uuid` index on the audit trail, so no new index is added.
- [x] 4. Unit tests for every scenario: `ReportStatusHistoryTest` (time in status against a reference calculation, transitions counted once per occurrence, grouping by `from` and `to`, totals, refusals before reading, read rights, filter, ordering).
- [x] 5. Update the template documentation with an example.
