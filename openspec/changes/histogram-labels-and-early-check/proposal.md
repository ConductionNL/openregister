# Histogram labels name the range they count; a bad histogram is refused early

## Why
A histogram section counted each value up to and including its bucket's upper bound, and labelled
whole-number bounds as if every value were whole: with buckets `[7, 30, 90]` an age of 7.2 days
was counted under `8-30`, a label that excludes it. A histogram with descending buckets, or one
that named neither a field nor dates, was only refused once the report had started to read
objects. Follow-up from the reviews of #17321.

## What changes
- Buckets count from their lower bound (included) to their upper bound (not included). The first
  bucket is `under <first bound>`, the last `<last bound>+`.
- A histogram over `dates` rounds each date difference down to whole units before bucketing, and
  labels its middle buckets as the whole values they hold (`7-29`). A histogram over a numeric
  `field` keeps fractions and labels them `7 to under 30`.
- `ReportTemplateGenerator` refuses a histogram section with buckets that are not ascending
  numbers, or that names neither a `field` nor `dates` with `later` and `earlier`, before any
  object is read.
- `TODAY` is taken once per read, so every object's age is measured from the same moment.

## Impact
`ReportDistribution`, `ReportDateDifference`, `ReportTemplateGenerator`. Histogram labels in
generated reports change; no stored data changes.
