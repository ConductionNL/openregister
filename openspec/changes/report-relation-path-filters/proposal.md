# Proposal: report-relation-path-filters

## Why
Figures are often booked on lines while their status and date live on the parent: sales lines of a settled transaction, ledger lines of a posted journal transaction, hours of an approved timesheet. A report template can group by a field of a related object (`groupBy: "person.department"`), but it cannot filter or date its rows that way, so apps keep that report in code. Found while moving pipelinq's revenue per product category (ConductionNL/pipelinq#5659) and shillinq's financial dashboard (ConductionNL/shillinq#4303) onto the engine.

## What changes
- A filter key of the data source or the section may be a relation path (`"transaction.status": "settled"`). It accepts a value (equal), a list (one of) or the operators `eq`, `ne`, `gt`, `gte`, `lt`, `lte` and `in`; any other operator is refused, naming the path.
- `dateField` may be a relation path (`"transaction.settledAt"`): a row counts in the period by its related object's date.
- Relation-path keys never reach the database filter. The rows are read with the plain filter, their relation paths filled once per relation with the reader's rights, and rows whose related value does not match, or whose relation is empty, missing or unreadable, are left out.
- This change applies the filter and date in series, total and grouped sections, grouped on a plain field or a relation path, with or without `columnBy`. An ungrouped metric section answers COUNT, SUM, AVG, MIN and MAX from the kept rows. A grouped metric section, or another call, that uses a relation-path filter or date is refused with a message saying where it is supported, until the next part of the story adds it.

## Impact
`ReportRelationRowFilter` (new), `ReportSectionQuery::data()`, `ReportRelationGroups`. No change for templates without relation-path filters or dates. Builds on `report-relation-path-sums` (ConductionNL/openregister#21638).
