# An objects section counts across the whole instance

## Why

A report section of source `objects` counts in one register and one schema. A platform overview, such as the settings statistics (objects in total, objects without an owner), counts every object of the instance. Today that overview runs its own SQL in `SettingsService::getStats()`. To move it onto the report engine (ConductionNL/openregister#17194), a section must be able to count across every register and schema.

Story: ConductionNL/openregister#21178.

## What changes

- A section, or the template's `dataSource`, may declare `scope: instance` instead of a register and a schema.
- Such a section runs its query on every register and schema pair, with the reader's rights. A pair the reader may not aggregate adds nothing. The counts are added up, and a grouped section adds up each group key.
- Filters and the period reach every pair exactly as they reach a register-and-schema section.
- Only counting adds up across pairs. A metric other than COUNT, a series, a status history, `currentValue` and the per-object metrics (DATEDIFF, SUMPRODUCT, SUMEXPR) are refused on an instance-wide section.
- A section of source `objects` with neither a register and schema nor `scope: instance` is refused with the existing message.

## Impact

- `lib/Search/Service/Reporting/ReportSectionSource.php`: reads and checks `scope`.
- `lib/Search/Service/Reporting/ReportInstanceObjects.php` (new): runs one query on every pair and adds up the answers.
- `lib/Search/Service/Reporting/ReportSectionQuery.php`: hands an instance-wide section's query to it, and refuses what it cannot add up.
- `lib/Settings/report_templates_register.json`: documents `scope` (schema version 1.3.0).
- No migration: templates without `scope` behave as before.
