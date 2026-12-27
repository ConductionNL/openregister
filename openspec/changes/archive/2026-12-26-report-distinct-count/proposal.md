# A report section may count distinct values

## Why

A report section could count rows, or sum, average or take the extreme of a field, but not count the different values of a field. hermiq's AI literacy report counts per person the lessons they completed, where a lesson completed twice counts once (ConductionNL/hermiq#2657). Without a distinct count that report has to stay app code.

The aggregation runner already computes `count_distinct` over rows in PHP, and the annotation validators already accept it. But `AggregationQuery` refused the metric, so a report section, a calculated metric and an ad-hoc aggregation could not ask for it. The DBAL source for external tables turned an unknown metric into `COUNT(*)`, which would have given a wrong figure without an error.

## What changes

- `AggregationQuery` accepts the metric `count_distinct` (constant `METRIC_COUNT_DISTINCT`). Like `sum`, it needs a field.
- A `total` or `grouped` report section with `metric: count_distinct` and a `field` counts the different non-null values of that field. OpenRegister's own objects run it through the runner's PHP path, because the native SQL does not translate it. The DBAL source runs `COUNT(DISTINCT <column>)`.
- A calculated metric may use `COUNT_DISTINCT(field)`.
- The cross-register report refuses `count_distinct`, as it refuses `avg`: adding the figures of two registers would count a value that is in both registers twice.
- The refusal messages that list the known metrics now name `count_distinct`.

The story proposed the name `distinct`. This change uses `count_distinct`, the name the runner and the annotation validators already use, so the platform has one name for one metric.

## Impact

No figure of an existing template changes: they use `count`, `sum`, `avg`, `min` and `max`, whose handling is untouched. The user's read rights limit what is counted as before, because the metric runs through the same runner calls.

Story: ConductionNL/openregister#17261 (split from #17210), epic ConductionNL/.github#1208.
