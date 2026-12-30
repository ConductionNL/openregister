# A scheduled report template can run over the last N hours

## Why
Scheduled template reports run over a calendar period that just ended (previous day, week, month, quarter or year). The connection health report reads a rolling window instead: the `lookbackHours` (1 to 168, default 24) before the run. A morning report about "yesterday" as a calendar day misses the night's runs, so the connection report cannot move onto the engine (ConductionNL/openregister#17189) without this period.

## What changes
- `ScheduledTemplateReport` accepts the period `last-hours` with an option `hours` (a whole number from 1 to 168). The other periods are unchanged.
- `ReportPeriod::lastHours()` gives a period bounded by moments: the days it touches stay in `from` and `to`, and the date filter (`narrow`) uses the exact start and the exclusive end. A period of whole days filters as before.
- The comparison period of a period of hours is the same number of hours just before it.
- The JSON render cache keys on the moments too, so two runs on one day do not share a render.
- `NOW` in a condition stays the run's moment.

## Out of scope
- Moving the connection health schedule onto the template (ConductionNL/openregister#17189).
- A picker for the new period in the scheduled report dialog.

Tracking story: ConductionNL/openregister#21896.
