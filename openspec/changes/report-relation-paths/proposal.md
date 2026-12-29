# Report relation paths

## Why

Report templates can compare fields of one object and group by a field of
that object. They cannot reach a field of a related object. So a norm held per
case type, or a grouping by the department of a related person, still needs
app code. With dotted relation paths in conditions, metrics and grouping,
these reports become template configuration.

Story: ConductionNL/openregister#17167 (engine extension E2 of the report
inventory).

## What changes

- A **relation path** `<relation>.<field>` may appear wherever a report section
  names a field: in a condition, as an operand of a `DATEDIFF` metric
  expression, and as the `groupBy` of a grouped section. The first
  segment is a relation property of the source schema; the rest is a field of
  the related object. One level of relation is supported.
- The related objects of a render are read in **batches**: per relation, one
  read for the distinct related ids of the objects in the section, through the
  existing row reader. A render does not query per object.
- A related object is read with the reading user's rights. An empty relation,
  a relation to a missing object, or a relation to an object the user may not
  read gives an empty value: in a comparison that side is empty (so the
  comparison is false), and in grouping the object counts under the group
  `unknown`. No field of an unreadable related object appears in any output.

## Impact

- Engine code under `lib/Search/Service/Reporting/` (path resolution next to
  `ReportConditionSubject` and `ReportSectionQuery`); no app, procedure or
  domain name appears in it or in its configuration keys.
- Every writer (csv, xlsx, ods, html, pdf) renders the resulting values and the
  `unknown` group as it renders any other group; no writer needs its own code.
- Existing templates render unchanged: a field name without a dot keeps its
  current meaning.

## Out of scope

Classify rules that read a relation path (a norm per case type) follow in
openregister#20268: the classify section arrives with openregister#17163, and
its rows get their relation paths filled once it is on main.
