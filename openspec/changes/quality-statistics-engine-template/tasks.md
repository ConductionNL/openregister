# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [x] Engine: a field `@self.<column>.<key>` reads one key in a metadata column
- [ ] Engine: a section's `field` may be a list; the first field with a value counts
- [x] Engine: a condition operand `$<name>` reads a declared template parameter (classify rules)
- [x] Engine: `AVG`, `SUM`, `MIN` and `MAX` of `@self.quality.score` (the total is the histogram's sum, since `COUNT` takes a condition, not a field). Grouped and total sections aggregate in SQL over columns (`AggregationQuery`), which cannot read a key inside the `quality` json column; read the values per row as `MEDIAN` and `P<n>` already do, or teach the aggregation a json key of a metadata column
- [x] Engine: check that the histogram's and classify's row reads ask for the `quality` column when a field names `@self.quality.<key>`, and that the read guard treats it as metadata (checked: the row reader reads whole objects, and `metadataColumn()` marks `@self.quality.score` as metadata, so the property guard skips it)
- [x] Engine: a data source's `register` and `schema` may be `{"$param": ...}` markers. `ReportParameters::bind()` replaces markers only inside `filters`, and the stats route renders one template for any register and schema
- [x] Register: add `histogram` to the section `type` enum of the `report-templates` schema in `report_templates_register.json` (the engine renders it; the schema refuses a stored template with it), and its `field`, `buckets` and `dates` properties
- [x] Define the template `quality-statistics` in openregister's register configuration
- [ ] Parity test: old quality statistics code against the template on a fixture
- [ ] Point the screen, route, exports and schedules at the engine
- [ ] Remove the old classes, routes and tests
