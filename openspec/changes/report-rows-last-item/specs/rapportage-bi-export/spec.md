## ADDED Requirements

### Requirement: A rows column may show a field of the last entry of a list

A `rows` column MAY declare `last` naming a field of the entries of the list in its `field`. The column MUST then show that field of the list's final entry. When the list is missing, empty or not a list, or its final entry is not a record, the column MUST show its `otherwise` value, or an empty cell when it declares none. A field the final entry lacks MUST show an empty cell. A `last` that is not a field name and an `otherwise` that is not a single value MUST be refused before anything is read. The section MUST still come back as `{columns, rows}` under `table`, so every writer renders it unchanged.

#### Scenario: A column reads the last item of a list
- GIVEN objects whose list field `retentionDecisionLog` holds entries with `decision`, `by`, `at` and `note`, in time order, and one object with an empty list
- WHEN a `rows` section has columns `{field: "retentionDecisionLog", last: "decision", title: "Action"}` and the same for `by`, `at` and `note`
- THEN each object is one row showing the values of its last entry
- AND the object with an empty list shows the column's `otherwise` value (`pending` when the template says so) and empty cells for the others

#### Scenario: Every writer renders it
- GIVEN the section above
- WHEN it renders as csv, xlsx, ods, html and pdf
- THEN each writer shows the same values
