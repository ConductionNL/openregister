## Tasks

- [x] 1. `AggregationQuery` accepts `count_distinct` (`METRIC_COUNT_DISTINCT`, `AggregationQueryRules::METRICS`); it needs a field.
- [x] 2. The DBAL source runs `COUNT(DISTINCT <column>)` instead of falling back to `COUNT(*)`.
- [x] 3. `ReportMetricExpression` accepts `COUNT_DISTINCT(field)`.
- [x] 4. `CrossRegisterReport` refuses `count_distinct`.
- [x] 5. Tests: a total and a grouped report section pass it to the runner, `COUNT_DISTINCT(field)` reaches the aggregator, the rules accept and refuse it, the DBAL source counts distinct values in total and per group (SQLite), the cross-register report refuses it, and the golden refusal messages name the new metric.
- [ ] 6. A report-render test on OpenRegister's own objects (PHP path), on a stack with a database.
