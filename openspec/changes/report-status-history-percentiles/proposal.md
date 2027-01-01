# The status history gives median and P90 per status

## Why

A status history section can count visits and give the average, sum, minimum or maximum time per status. Dossiq's process mining screen also shows the typical and the slow time per status (median and P90). Until the engine gives those, the screen cannot move onto a report template (ConductionNL/dossiq#10441, story ConductionNL/openregister#23596, epic ConductionNL/openregister#17162).

## What changes

- A status history section accepts `metric: median` and `metric: p90`, grouped or as a total, in any `durationUnit`.
- Both use `ReportDistribution::percentile`, the PERCENTILE.INC rule the engine already uses for the throughput percentiles, so the two agree.
- Any other percentile name (for example `p75`) is still refused before anything is read.

## Impact

No schema, route or stored data changes. Templates that use the existing metrics render as before.
