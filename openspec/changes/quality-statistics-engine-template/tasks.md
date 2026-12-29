# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [x] Engine: a field `@self.<column>.<key>` reads one key in a metadata column
- [ ] Engine: a section's `field` may be a list; the first field with a value counts
- [x] Engine: a condition operand `$<name>` reads a declared template parameter (classify rules)
- [ ] Engine: `AVG` and `COUNT` of `@self.quality.score`. Grouped and total sections aggregate in SQL over columns (`AggregationQuery`), which cannot read a key inside the `quality` json column; read the values per row as `MEDIAN` and `P<n>` already do, or teach the aggregation a json key of a metadata column
- [ ] Engine: check that the histogram's and classify's row reads ask for the `quality` column when a field names `@self.quality.<key>`, and that the read guard treats it as metadata
- [ ] Define the template `quality-statistics` in openregister's register configuration
- [ ] Parity test: old quality statistics code against the template on a fixture
- [ ] Point the screen, route, exports and schedules at the engine
- [ ] Remove the old classes, routes and tests
