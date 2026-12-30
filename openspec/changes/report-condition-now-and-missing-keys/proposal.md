# Report conditions compare against the render moment in hours, and a grouped section lists keys missing from the period

## Why

The connection health report moves onto the report engine (#17189). Two of its four attention rules cannot be written as a template today. `ReportCondition` compares calendar days only (`TODAY`, `PERIOD_START`, `PERIOD_END`) within one object, so it can express neither "a run still running after 6 hours" nor "a synchronization that ran in the previous window and not in this one". Tracking story: ConductionNL/openregister#21802.

## What changes

- **`NOW` operand.** A condition may name `NOW`, the render moment, optionally with an offset in whole hours: `NOW - 6h`, `NOW + 2h`. A comparison with `NOW` compares timestamps, not calendar days. A field value that is a date without a time counts as midnight in the instance's default time zone (UTC on Nextcloud), as the engine already reads such values. `TODAY`, `PERIOD_START` and `PERIOD_END` keep comparing calendar days, so existing templates render the same.
- **Keys missing from the period.** A grouped section with `compareWithPreviousPeriod: true` may set `missingFromPeriod: true`. It then lists the group keys that have at least one object in the previous period and none in the period, with their count in the previous period, and nothing else.

## Impact

- `lib/Search/Service/Reporting/ReportCondition.php` (tokenizer and operand), `ReportConditionSubject.php` (the render moment), `ReportConditionValues.php` (timestamp comparison).
- `lib/Search/Service/Reporting/ReportSectionPeriods.php` / `ReportGroupedSection.php`: the `missingFromPeriod` option.
- `lib/Settings/report_templates_register.json`: the section schema documents `missingFromPeriod`.
- No change to any shipped template's output.
