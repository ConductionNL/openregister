# A report metric sums the objects of another schema that share a key

## Why

A report template can multiply two fields of one object (`SUMPRODUCT`) and follow a to-one relation, but it cannot sum the objects of another schema that are linked to the counted object by a key value. An allocation of ledger amounts over programmes needs exactly that: each mapping names an account by number and carries an allocation percentage, and the ledger lines carry the account number and the amount. Without this metric, such a report needs app code instead of configuration (ConductionNL/shillinq#4298).

## What changes

- A grouped section can declare a lookup under `lookups`, read by a calculated column as `LOOKUP(name)`: the other schema, the key field on the counted object, the key field on the other schema's objects, the number field that is summed, and optionally a weight field on the counted object, a divisor and the lookup's own filters.
- The other schema's objects are read once per section, inside the lookup's filters and with the reader's rights. An object the reader may not read adds nothing; a property the reader may not read refuses the metric, as every other aggregation does.
- A counted object whose key matches nothing adds 0, and the render does not fail.
- Every writer renders the metric as a number column, like the other calculated metrics.

## Impact

- New engine class `ReportKeyedSum` in `lib/Search/Service/Reporting/`, wired into the grouped section's calculated columns through `ReportMetricExpression`, `ReportMetricGroups`, `ReportGroupedSection`, `ReportSectionQuery` and `ReportObjectMetrics`; `ReportParameters` binds parameters into a lookup's `filters`.
- No change to existing templates. The engine stays generic: no app, procedure or domain name appears in its code or configuration keys.

Story: ConductionNL/openregister#24421
