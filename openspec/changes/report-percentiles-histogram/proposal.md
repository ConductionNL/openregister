# Report percentiles and histograms

## Why
Throughput times and age distributions are skewed: an average hides the long tail that a median and a P90 show, and an age report needs buckets. Today apps compute both in their own code. Engine extension E3 of the report inventory (story 17168).

## What changes
- A calculated metric's expression accepts `MEDIAN(x)` and `P1(x)` to `P99(x)`, where `x` is a numeric field or a `DATEDIFF(...)`. The value is interpolated linearly between the two nearest ranks (the spreadsheet PERCENTILE.INC rule).
- A new section type `histogram` counts the objects per bucket of a numeric `field` or of `dates` (`{later, earlier, unit}`), with `buckets` as ascending upper bounds, each inclusive. Bounds `[7, 30, 90]` make `≤ 7`, `8-30`, `31-90` and `> 90`.
- `TODAY` as a date field is the moment of the run, so `DATEDIFF(TODAY, startedAt)` is an age.
- Both read the objects with the caller's rights through the existing row reader, the same path DATEDIFF already takes.
- A histogram's data is `{groups: [{key, value}]}` like a grouped section, so every writer (csv, xlsx, ods, html, pdf) renders it as a grouped table without a change.

## Out of scope
Percentiles and histograms per group, and a histogram's own chart type in the frontend.
