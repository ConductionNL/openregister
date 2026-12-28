# Design

## Where it lives

- `ReportTemplateGenerator::sections()` already validates every section before anything is read. It also resolves the render order: a section with `within` comes after the section it names. A missing name, a non-grouped target or a cycle is an `InvalidArgumentException`, which the controller answers with 400.
- `ReportTemplateGenerator` keeps the data of each rendered section by `key` for the length of one render. `resolvedSection()` hands the named section's group keys to `ReportSectionWithin::limited`, which drops the groups whose key is not among them and adds `withinCount`.
- The output order of the sections stays the template's order; only the computing order changes.

## Calculated metrics

`ReportMetricExpression` gets two calls without a field: `WITHIN(key)` and `GROUPS(key)`. They do not aggregate; they read the already rendered sections, which `ReportSectionQuery::metricData()` receives as a lookup. A metric section that names a section through them is ordered after it, as with `within`.

## Decisions

- Key-set limiting is done on the grouped output, not pushed into the aggregation filter. The named section's keys can come from another schema, and an `in` filter with thousands of user ids would be a large query on every backend. A group-key filter on rendered groups is exact and cheap at the group counts reports have.
- `within` only joins on group keys. Matching on another field is out of scope.
