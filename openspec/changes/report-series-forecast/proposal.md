# A series section may project the next periods

## Why

A report `series` section counts rows per day, week, month, quarter or year over the report period. Apps that report occupancy or cash flow also want the next few periods, projected from that history. Without a forecast option each of them computes it in app code, and pipelinq and shillinq both ask for it.

## What changes

- A `series` section MAY carry `forecast: {method, periods, window}`.
  - `method` is `linear` (the default) or `movingAverage`.
  - `periods` is how many periods to project, 1 to 24. It is required.
  - `window` is how many of the last buckets a moving average reads, 2 to 24, default 3.
- `linear` follows the least-squares line through the counted buckets. `movingAverage` repeats the mean of the last `window` buckets. Values are rounded to two decimals and never fall below zero, because a count cannot.
- The projected buckets follow the series, keyed by the labels of the next periods (`2027-01` after December 2026), and carry `forecast: true`.
- When the series has fewer buckets than the method needs (two for `linear`, `window` for `movingAverage`), no bucket is added and the section's `forecast` block carries a note that says why.
- The section's data carries `forecast: {method, periods, note?}`.
- Writers: csv, xlsx and ods show a projected row as `<label> (forecast)` and the note as a last `Forecast` row; html and pdf (which renders the html) show the same label and the note under the table; json keeps the groups with their `forecast: true` and adds the `forecast` block.
- A malformed forecast (not on a series section, an unknown method, `periods` or `window` out of range) is refused before anything is read.

## Impact

Sections without `forecast` are unchanged. The forecast reads only the buckets the section already counted with the caller's rights, so it reads nothing more. The engine stays generic: the option names no app or domain.

Story: ConductionNL/openregister#17181, epic ConductionNL/.github#1208.
