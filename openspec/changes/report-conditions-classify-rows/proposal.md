# Report conditions, classify and rows

## Why

Report templates can count, sum and group objects, and compute a metric from
aggregates, but they cannot count objects that meet a condition across two
fields or against the render date, label each object by the first rule it
matches, or list objects as rows. Reports such as on-time publication, overdue
cases and document lists therefore live as app code. With these three
additions they become template configuration.

Story: ConductionNL/openregister#17163 (engine extensions E1 and E4 of the
report inventory, 25 Dec 2026).

## What changes

- A **condition** language for report sections: comparisons (`<`, `<=`, `>`,
  `>=`, `=`, `!=`) between fields, numbers, quoted text and `TODAY`, the tests
  `IS NULL` and `IS NOT NULL`, and `AND` and `OR` with brackets. `TODAY` is the
  render date's calendar day, resolved once per render in the instance time
  zone. A comparison with an empty side is false.
- A `condition` option on `metric` and `grouped` sections: only objects that
  meet it are counted.
- A `classify` section: ordered rules (`label`, `condition`) and an `otherwise`
  label; every object counts under the first rule it matches. It can be grouped
  by a field, giving the label counts and a percentage per label per group.
- A `rows` section: chosen columns (fields, or the label of a `classify`
  section), a sort and a row limit; every writer (csv, xlsx, ods, html, pdf)
  renders it, and a cut list names its limit.
- Conditions, classification and rows read objects through the existing row
  reader, which applies the reading user's rights, so objects a user may not
  read are neither counted nor listed.

## Impact

- New engine code under `lib/Search/Service/Reporting/`; no app, procedure or
  domain name appears in it or in its configuration keys.
- Existing templates render unchanged: every new key is optional.
