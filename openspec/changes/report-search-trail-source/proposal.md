# The search trail as a report data source

## Why

Two platform reports count the search trail with their own code: the settings statistics overview (#17194) and the search trail statistics (#17187). Both are to move onto the report engine. The engine reads objects and, since `report-audit-trail-source`, the audit trail, but not the search trail.

## What changes

- A report template may set `dataSource.type` to `searchTrail`.
- `total` and `grouped` sections count the search trail entries of the period. A grouped section groups by `register`, `schema` or `user`. Filters may name `register`, `schema`, `user` and `expires`, where `expires: IS NULL` gives the trails without an expiry and `expired: true` the trails whose expiry has passed. For that, the search trail mapper takes a `before` bound on a column.
- Only administrators read the search trail, as its own API allows.
- A grouped section reads at most 50,000 entries and refuses a longer trail instead of cutting it short.
- The search trail is a platform table, not a register. It is read where it is, through the search trail mapper (decision in `settings-statistics-engine-template`).
- The generator hands every trail section to `ReportTrailSources`, which picks the counter by the source type. This keeps the generator from growing one branch per trail.

## Impact

- `lib/Db/SearchTrailMapper.php`: a `['before' => moment]` filter value is a less-than check.
- `lib/Search/Service/Reporting/`: `ReportSearchTrailCounts`, `ReportTrailSources`, `ReportSectionSource::TYPES`, `ReportTemplateGenerator::sectionData()`.
- Tracking story: ConductionNL/openregister#21179.
