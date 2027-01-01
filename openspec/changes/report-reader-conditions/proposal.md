# Proposal: report-reader-conditions

## Why
A dashboard card built as a report template cannot count "my" objects: a condition compares fields, `TODAY`, `NOW` and the period, but none of them is the person reading the report.

## What changes
`ReportCondition` accepts `ME` beside `TODAY` and `NOW`. It is the Nextcloud user id of whoever renders the report. Without a signed-in reader, such as a scheduled export, `ME` is empty and a comparison with it matches nothing.

## Out of scope
A negated relation operand. Story: ConductionNL/openregister#23587, split from ConductionNL/openregister#22077.
