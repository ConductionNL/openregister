# Proposal: report-relation-path-sums

## Why

A grouped section can group by a field of a related object (`report-relation-paths`, PR #20270), but it can only count objects there. Reports that book amounts on one object and classify them on another need a sum. The Iv3 statement in shillinq (shillinq#4289) sums ledger line amounts per task field of the line's account, and per side. Other statements that classify lines through their account need the same. Tracking story: openregister#21638.

## What changes

- A grouped section whose `groupBy` is a relation path accepts the metrics `sum`, `avg`, `min` and `max` over a plain `field` of its own objects, besides `count`. Values that are not a number are left out. A group without a number has `0` for `sum` and no value (`null`) for `avg`, `min` and `max`.
- Such a section with any other metric, without a `field`, or with a `field` that is itself a relation path, is refused before anything is read.
- The relation is read as before: in one batched read per relation, with the reader's rights; an object whose related value is empty, missing or unreadable is summed under `unknown`.
- With `columnBy` such a section returns a pivot (cells, row totals, column totals and the table) like any section with `columnBy`; the column may be a plain field or a relation path.

## Impact

- `lib/Search/Service/Reporting/ReportRelationGroups.php`, `ReportSectionQuery.php`
- `docs/Features/report-relation-paths.md`
- No change for existing templates: a count behaves as before.
