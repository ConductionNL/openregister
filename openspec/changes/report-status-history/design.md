# Design: status history as a report data source

## Where it plugs in

`ReportSectionSource` reads `statusHistory` from the section, else from the template's `dataSource`, as `statusField`. `ReportSectionQuery::data()` hands a section with a `statusField` to `ReportStatusHistory` after the period has narrowed the filter, before the type-specific paths. `ReportStatusHistory` is optional in `ReportSectionQuery`'s constructor, as `ReportDateDifference` is; without it such a section is refused.

## Reading

1. `ReportRowReader::pair()` and `rows()` read the section's objects page by page with the caller's rights; `rows()` checks the status field is readable.
2. For each object, `findChangesForObject()` (the `ObjectChangesReaderInterface` role of `AuditReaderInterface`) gives its changes, oldest first, purged rows left out. They are sorted again by moment, so the order does not depend on the reader's.
3. `changesOf()` keeps the entries whose `changed` has the field with a scalar `new` value. `transitions()` turns consecutive changes into transitions, skipping a change to the same value.

Search reaches the audit trail through `AuditReaderInterface`, the Kernel contract it already uses for the dashboards, so no file is newly exposed to another area.

## Why the current status adds no duration

An open spell has no end, and taking "now" as its end would make the figure change with the moment the report is rendered. A report that wants the age of open objects uses DATEDIFF on the objects.

## Writers

The section's data is the usual `{groups: [{key, value}]}`, so every writer (csv, xlsx, ods, html, pdf, json) renders it as it renders any grouped or total section.
