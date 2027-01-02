# Tasks

- [x] OpenSpec change: proposal, spec delta with these scenarios, tasks
- [x] Accept an `expression` (with `decimals`) per entry of a grouped section's `metrics`, evaluated per group
- [x] Evaluate `SUMPRODUCT` and `COUNT_DISTINCT` per group, with the caller's rights
- [x] Order by one or more metric columns with a key tiebreak, cut at `limit`, report the uncut group count
- [x] Unit tests for the four scenarios
- [x] Parse a condition on SUM, AVG, MIN and MAX (ReportMetricExpression); the grouped path already merges an aggregation's own filter
- [x] Unit tests, docs/Features/report-computed-metrics.md names the form
- [x] Refuse a SUM, AVG, MIN or MAX condition on a field the section's schema lacks, before any object is read (ReportSectionQuery)
