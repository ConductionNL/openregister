## ADDED Requirements

### Requirement: A grouped section may carry a figure from period to period and compare two figures as a flag

A grouped section that declares `years` MAY declare `carry` with `into` (the metric that opens a period), `from` (the
metric that closes it) and an optional `start` (a metric over a field of the group). In every period after the first, a group's
`into` value MUST equal its `from` value in the period before. In the first period it MUST be the group's `start`
field, or zero when `start` is absent or the group holds no value there. A grouped section MAY declare `flags`, each
`{name, left, op, right}` where `left` and `right` name a metric of the row (a field of the group enters as a metric over that field, such as `max` of `floor`) and `op` is one of
`<`, `<=`, `>`, `>=`, `=`, `!=`; every row MUST carry each flag's `name` as true or false, and false when an operand
is absent. A `carry` on a section without `years`, a `carry` or flag naming a metric the section does not count, a malformed flag, an unknown `op`, and `carry` or `flags` on a section without its own `metrics`, with `columnBy` or with `missingFromPeriod` MUST
be refused before anything is read. Templates without these options MUST render as before.

#### Scenario: A balance opens on the previous period's closing balance
- GIVEN a grouped section over reserves with `years: 5` and `carry: {into: opening, from: closing, start: openingBalance}`
- WHEN the report renders
- THEN each period's `opening` equals the previous period's `closing` for the same reserve
- AND the first period opens on the reserve's `openingBalance`, or on zero when the reserve has none

#### Scenario: Two figures compare as a flag
- GIVEN a section with the flag `{name: underFloor, left: closing, op: "<", right: floor}` where `floor` is a field of the reserve
- WHEN the report renders
- THEN each row carries `underFloor` as true or false
- AND a reserve without a `floor` carries false

#### Scenario: A carry without periods is refused
- GIVEN a grouped section with `carry` and no `years`
- WHEN the template is checked
- THEN it is refused before anything is read, with a message naming `carry`

#### Scenario: A flag naming a figure the section does not count is refused
- GIVEN a section with the flag `{name: underFloor, left: closng, op: "<", right: floor}` and no metric `closng`
- WHEN the template is checked
- THEN it is refused before anything is read, with a message naming the flag and `closng`
