# Tasks: report-relation-path-filters

- [x] 1. Write the OpenSpec change against `rapportage-bi-export` with these scenarios
- [x] 2. Accept relation paths as filter keys and as `dateField`, reusing the batched relation read of `ReportRelationPaths`
- [ ] 3. Apply them in grouped, series and metric sections, alone and with a relation-path `groupBy` (done: series, total and grouped sections, on a plain field or a relation path, with or without `columnBy`; and ungrouped metric sections with COUNT, SUM, AVG, MIN and MAX; still to do: a metric section with `groupBy`)
- [ ] 4. Unit tests for every scenario
- [x] 5. Update the documentation
