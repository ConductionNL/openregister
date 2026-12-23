## ADDED Requirements

### Requirement: An aggregate step groups items and reduces each group to one item (G-OR7)

The flow engine SHALL offer a step `openregister.aggregate` with the config
`groupBy` (a list of dotted field paths, possibly empty) and `reducers` (an
object of output field => reducer). It SHALL emit one item per distinct
combination of `groupBy` values, in the order the groups are first seen. The
item SHALL carry each `groupBy` value at its own path, and each reducer's
result under its output field.

A reducer SHALL name an `op`:

- `sum` over `path`: the sum of the numeric values, optionally rounded to `round` decimals;
- `min` and `max` over `path`: numbers compare as numbers, anything else as strings, so ISO dates compare by time;
- `count`: the number of items, or with a `path` the number of items where that path holds a value;
- `collect`: the values at `path` (the whole record when no path is given) as a list, without repeats when `unique` is true;
- `ranges` over `dateField`: the dated items merged into ranges `{start, end, count}`, plus `sum` of the optional `valueField`. An item joins the open range when its day lies at most `gapDays` days after the range's last day.

Absent and null values SHALL be skipped by every reducer. The step SHALL be
side-effect free, so a dry run executes it.

The step SHALL refuse, when saved and when run, a `groupBy` that is not a list
of paths, an empty or list-shaped `reducers`, an unknown `op`, a reducer
missing the path its op needs, and a negative or non-integer `gapDays`.

#### Scenario: Day bookings become leave periods that bridge a weekend

- **GIVEN** bookings of person `p-1` of type `holiday` on 2026-01-09 (8 h), 2026-01-12 (8 h) and 2026-01-20 (4 h), and of type `sick` on 2026-01-13 (8 h)
- **WHEN** an aggregate step groups by `person` and `type` with reducer `periods: {op: ranges, dateField: day, valueField: hours, gapDays: 3}`
- **THEN** the `holiday` item carries the periods 2026-01-09 to 2026-01-12 (2 bookings, 16 h) and 2026-01-20 (1 booking, 4 h)
- **AND** the `sick` item carries one period on 2026-01-13
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)

#### Scenario: A gap longer than the bridge splits the range

- **WHEN** days 2026-03-02, 2026-03-05 and 2026-03-09 are reduced with `gapDays: 3`
- **THEN** the ranges are 2026-03-02 to 2026-03-05 and 2026-03-09 to 2026-03-09
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)

#### Scenario: Prepaid bundles become a balance per card

- **GIVEN** bundles of card `CARD-OPEN` of 25.5, 40 and -2.5 hours and a bundle of card `CARD-CLOSED` of 10 hours
- **WHEN** an aggregate step groups by `card` with `purchased: {op: sum, path: hours, round: 2}`, `bundles: {op: count}`, `firstDate: {op: min, path: date}` and `references: {op: collect, path: issue}`
- **THEN** `CARD-OPEN` has 63 purchased hours over 3 bundles from its earliest date, with its references in item order
- **AND** `CARD-CLOSED` has 10 purchased hours over 1 bundle
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)

#### Scenario: A reducer the step cannot compute is refused

- **WHEN** an aggregate step names a reducer with `op: median`
- **THEN** saving the flow fails with a message naming the reducer and the ops it may use
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)

### Requirement: An anti-join step emits the items of one side that the other side lacks (G-OR8)

The flow engine SHALL offer a step `openregister.anti-join`. Its items arrive
as one list (a merge of two branches concatenates them); `sideField` names the
field that tells the sides apart and `rightValue` the value that marks a right
item. Every other item is a left item.

The step SHALL match a left item's `leftKey` against the set of right items'
`rightKey` (default: `leftKey`). With `emit: unmatched` (the default) it SHALL
emit the left items without a match; with `emit: matched` the left items with
one; with `emit: all` every left item, with `matchedField` (default `matched`)
set to true or false. Right items SHALL NOT be emitted. A left item without a
key value SHALL never match. The step SHALL be side-effect free.

#### Scenario: Records the source no longer has are found

- **GIVEN** left items (register) with keys `A-1`, `A-2`, `A-3` and right items (source) with keys `A-1`, `A-3`
- **WHEN** the anti-join runs with `emit: unmatched`
- **THEN** it emits only the left item `A-2`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)

#### Scenario: All left items, marked

- **WHEN** the same items run with `emit: all`
- **THEN** it emits the three left items, `A-2` with `matched: false` and the others with `matched: true`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)

#### Scenario: A step that cannot tell the sides apart is refused

- **WHEN** an anti-join step names no `sideField`
- **THEN** saving the flow fails
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (AggregateNodeTest, AntiJoinNodeTest)
