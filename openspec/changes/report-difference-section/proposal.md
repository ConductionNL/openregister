# A report section counts what one data source has and another lacks

## Why

An acknowledgements report shows, per announcement version, how many readers
were expected and have not yet confirmed ("pending"), and how many of those are
past the deadline ("overdue"). The expected readers are an audience list on a
request object; each confirmation is a receipt object. Today an app would have
to store those counts itself. Decided on 1 Jan 2027 (ConductionNL/launchpad#4748):
the report engine subtracts one data source from another instead.
Story: ConductionNL/openregister#24387.

## What changes

- A `metric` or `grouped` section may declare
  `difference: { from, subtract, on }`. `from` and `subtract` name a schema (or
  `{schema, register}`; the register defaults to the section's). `on` lists the
  key fields: a field name both sources share, or `{from, subtract}` naming a
  field of each.
- `from.expand` names one key field of `from` that holds a list (an audience of
  user ids); every distinct value is one member.
- The section reads `from` as its own source (its filters and period apply to
  `from`) and counts, per value of `groupBy` (or in total for a metric), the
  members for which no object of `subtract` has the same key values. A member
  with an empty key counts as missing. `subtract` is read in full, whatever the
  period: a confirmation counts whenever it was made.
- A `condition` limits the counted `from` objects, for example
  `deadline < TODAY` for "overdue".
- Both sources come through the row reader, which applies the reading user's
  rights, so objects the user may not read are neither counted nor used to
  subtract.
- The option is refused before anything is read on a section that is not
  `metric` or `grouped`, that sets a `metric` other than `count` or sets
  `conditionalShare`, or whose declaration is malformed.

The output is the ordinary metric or grouped data, so every writer (csv, xlsx,
ods, html, pdf, json) renders it as it renders any count section.

## Out of scope

- Comparing on a list field of `subtract` other than by expanding it: every
  value of a list field of `subtract` covers a key.
