# A report metric can sum a per-object expression over the report period

## Why

humaniq's WPM report (ConductionNL/humaniq#1779) moved onto the report engine, but two of its figures still live in app code: the commuting kilometres (distance x days per week x months active in the year x 214 / 60) and the headcount of people employed during the year. Both need a value computed per object from its own fields and from how much of the report period the object's own date range covers, and a condition that names the period's first and last day. The engine has neither, so `WpmReportService` keeps them until it does.

## What changes

- `PERIOD_START` and `PERIOD_END` in a report condition: the first and last day of the report period, compared as calendar days like `TODAY`. Without a period a comparison with them is false.
- `MONTHS_IN_PERIOD(start, end)` in a per-object expression: the months of the period that the object's range overlaps. A month counts when the range touches any day of it; an empty start or end is open; a bound that is filled but not a date makes the value empty.
- `SUMEXPR(expression)` in a calculated metric: the sum, over the section's objects, of an arithmetic expression (`+ - * /`, brackets, numbers, fields, `MONTHS_IN_PERIOD`) over each object's own fields.
- `metric: "sumexpr"` with an `expression` on a total, grouped or pivot (`columnBy`) section: each group or cell is the sum of the expression over its objects, in the same shapes as any other metric.
- The objects are read with the caller's rights through `ReportRowReader`, as SUMPRODUCT is: an object the caller may not read adds nothing, a field the caller may not read refuses the section. An object whose value is empty (a field missing or not a number, a division by zero) adds nothing.

## Out of scope

Wiring conditions into metric sections (`condition` on a section): that comes with the conditions, classify and rows work in ConductionNL/openregister#17163, which this change extends with the period bounds.

## Impact

- New `ReportPeriodMonths`, `ReportObjectExpression`, `ReportExpressionSum` and `ReportExpressionSection` in `lib/Search/Service/Reporting/`.
- `ReportMetricExpression` (grammar), `ReportObjectMetrics` (SUMEXPR reader, an optional argument after the status history reader), `ReportSectionQuery` (hands the period through), `ReportCondition`, `ReportConditionSubject` and `ReportConditionValues` (period bounds).
- Docs: `docs/Features/report-template-expressions.md`.
- Story: ConductionNL/openregister#17767.
