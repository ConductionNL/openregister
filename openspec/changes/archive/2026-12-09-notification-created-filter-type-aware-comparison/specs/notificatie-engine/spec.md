## ADDED Requirements

### Requirement: A created filter's comparison is pinned by a fleet census

Every `created` `trigger.filter` declared in the fleet's register files SHALL
be kept in a census fixture with the declared type of each filtered field. A
replay test SHALL run the census through today's matcher and through any
comparison proposed to replace it, and SHALL name each rule whose selection
would change. No comparison change SHALL land while a rule it changes is not
named and fixed in its own app.

#### Scenario: a strict comparison is proposed
- **GIVEN** the census of 9 Dec 2026 (20 `created` filters in 8 apps)
- **WHEN** the replay compares today's matcher with a strict (`===`) comparison
- **THEN** it SHALL name dossiq `caseHandoffIntake` and `termResumedAfterPause`, shillinq `handoffReceived` (Contract, ARInvoice) and filinq `signingRequested`
- **AND** each SHALL differ only on an object whose filtered field is missing or null
- @e2e exclude {comparison semantics have no screen; covered by CreatedFilterCensusReplayTest}

#### Scenario: a type-aware comparison is proposed
- **GIVEN** the same census
- **WHEN** each side is read as the field's declared type, else as the filter value's type, and a string field reads a missing or null value as the empty string
- **THEN** the replay SHALL report no rule whose selection changes
- @e2e exclude {comparison semantics have no screen; covered by CreatedFilterCensusReplayTest}

## MODIFIED Requirements

### Requirement: Scheduled trigger filters MUST support relative-date and inequality operators

A `scheduled` trigger's `filter` MUST be supported as a flat map of object-data field names to conditions, ANDed together.
Each condition MUST be accepted in four forms:

- **Scalar (v1):** `{"status": "open"}` — equality against the object's
  field value, with the comparison below.
- **Bare list (v1.2):** `{"status": ["open","pending"]}` — shorthand,
  exactly equivalent to `{"status": {"operator": "in", "values":
  ["open","pending"]}}`.
- **Operator object (v1.1, extended in v1.2):** `{"<field>": {"operator":
  "<op>", "value": <value>}}` — or `"values": [<value>, …]` for the
  membership operators — with the operators:
  - `equals` — field value equals `value` (same comparison semantics as
    the scalar form).
  - `notEquals` — field value does not equal `value`. A missing/null
    field value satisfies `notEquals` for any non-empty `value`.
  - `withinNext` — the field value, parsed as a date or date-time, lies
    in the half-open window `(now, now + value]`, where `value` is an
    ISO-8601 duration (e.g. `PT24H`, `P7D`) and `now` is the evaluating
    scan's clock.
  - `olderThan` — the field value, parsed as a date or date-time, lies
    before `now - value`, `value` an ISO-8601 duration.
  - `in` — the field value is a member of the `values` list.
  - `notIn` — the field value is not a member of the `values` list. A
    missing/null field value satisfies `notIn` for any non-empty list.
  - `before` — the field value, parsed as a date or date-time, is
    strictly earlier than the condition's reference instant.
  - `after` — the field value, parsed as a date or date-time, is
    strictly later than the condition's reference instant.
- **Combinator (v1.2):** the reserved top-level keys `all` and `any`,
  each taking a non-empty list of clause objects of the shape
  `{"field": "<name>", "operator": "<op>", "value"|"values": …}`. `all`
  matches when every clause matches; `any` matches when at least one
  clause matches. A clause MAY itself be `{"all": […]}` or `{"any":
  […]}`; nesting MUST be bounded and a filter nested deeper than the
  bound MUST be reported as invalid rather than evaluated.

Comparison semantics for `equals`, `notEquals`, `in` and `notIn` MUST be
the type-aware comparison `created`-trigger filters use (#12241): both
sides are read as the field's declared JSON Schema type on the rule's
schema, else as the filter value's own type. A string reads a missing,
null or empty value as one empty value, a number compares numerically,
a boolean as a boolean (`true`, `"true"`, `"1"`), and a value that cannot
be read as the type is compared as text. A list on either side of
`equals`/`notEquals` is compared strictly.

Membership over an array-valued field MUST be defined: when the object's
field value is itself a list, `in` matches when the intersection with
`values` is non-empty, and `notIn` matches when it is empty.

The reference instant for `before` and `after` MUST be accepted in three
spellings, resolved against the scan's `now`:

- the literal string `now`;
- an ISO-8601 date or date-time (e.g. `2026-01-01`,
  `2026-01-01T00:00:00Z`), taken absolutely;
- a signed ISO-8601 duration relative to `now` — `P7D` means `now + 7
  days`, `-P7D` means `now - 7 days`.

Relative-date operators MUST fail closed: when the field value is
missing, null, or not parseable as a date/date-time, the condition does
NOT match (and the engine logs at debug level, not warning — unfilled
date fields are normal data). A reference instant that cannot be
resolved MUST likewise fail closed. An unknown operator MUST fail
closed. All top-level filter entries MUST hold for the object to match
(AND semantics, unchanged); an empty filter map MUST match.

An empty `all` list MUST match (vacuously true, consistent with the
empty filter map). An empty `any` list MUST NOT match.

`all` and `any` are RESERVED top-level keys. A schema field named `all`
or `any` MUST be filtered through a combinator clause
(`{"all":[{"field":"all", …}]}`) rather than a top-level entry.

#### Scenario: Deadline window matched with `withinNext`
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "withinNext", "value": "PT24H"}}`
- AND an object whose `dueDate` is 6 hours after the scan's `now`
- WHEN the scheduled job evaluates the filter
- THEN the object matches and the rule dispatches for it

#### Scenario: Object outside the `withinNext` window does not match
- GIVEN the same rule
- AND an object whose `dueDate` is 3 days after `now`, and another whose `dueDate` is 1 hour before `now`
- WHEN the scheduled job evaluates the filter
- THEN neither object matches (the window is future-only and bounded by the duration)

#### Scenario: `olderThan` selects stale objects
- GIVEN a `scheduled` rule with filter `{"lastSyncedAt": {"operator": "olderThan", "value": "P7D"}}`
- AND an object whose `lastSyncedAt` is 10 days before `now`
- WHEN the scheduled job evaluates the filter
- THEN the object matches

#### Scenario: `notEquals` excludes terminal states and combines with AND semantics
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "withinNext", "value": "PT24H"}, "status": {"operator": "notEquals", "value": "done"}}`
- AND object A with `dueDate` in 6 hours and `status: "open"`, and object B with `dueDate` in 6 hours and `status: "done"`
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

#### Scenario: Unparsable date fails closed
- GIVEN a `scheduled` rule with a `withinNext` condition on `dueDate`
- AND an object whose `dueDate` value is the string `"soon"`
- WHEN the scheduled job evaluates the filter
- THEN the object does NOT match
- AND no warning-level log entry is produced for it

#### Scenario: Scalar filters keep v1 equality semantics
- GIVEN a `scheduled` rule with filter `{"status": "open"}` (scalar form)
- WHEN the scheduled job evaluates the filter
- THEN no operator parsing is applied and the value is compared with the type-aware comparison
- AND an object whose `status` is `"open"` matches, one whose `status` is `"done"` does not

#### Scenario: A scheduled equality reads the declared type
- GIVEN a `scheduled` rule on a schema declaring `agendaItem` as a string, with filter `{"agendaItem": {"operator": "equals", "value": null}}`
- AND object A without `agendaItem`, object B with `agendaItem: ""`, object C with `agendaItem: "ai-1"`
- WHEN the scheduled job evaluates the filter
- THEN A and B match and C does not
- @e2e exclude {comparison semantics have no screen; covered by ScheduledFilterEvaluatorTest}

#### Scenario: Bare list means set membership
- GIVEN a `scheduled` rule with filter `{"lifecycle": ["open","in-uitvoering"]}`
- AND object A with `lifecycle: "open"`, object B with `lifecycle: "afgerond"`, and object C with no `lifecycle` value
- WHEN the scheduled job evaluates the filter
- THEN object A matches and objects B and C do not

#### Scenario: `notIn` excludes a terminal set and admits missing values
- GIVEN a `scheduled` rule with filter `{"state": {"operator": "notIn", "values": ["paid","written-off","voided"]}}`
- AND object A with `state: "received"`, object B with `state: "paid"`, and object C with no `state` value
- WHEN the scheduled job evaluates the filter
- THEN objects A and C match and object B does not

#### Scenario: Membership over an array-valued field uses intersection
- GIVEN a `scheduled` rule with filter `{"tags": ["urgent","escalated"]}`
- AND object A with `tags: ["routine","urgent"]` and object B with `tags: ["routine"]`
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

#### Scenario: `before "now"` selects past-due objects
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "before", "value": "now"}}`
- AND object A whose `dueDate` is 2 days before the scan's `now` and object B whose `dueDate` is 2 days after it
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

#### Scenario: `after` with a signed duration reference instant
- GIVEN a `scheduled` rule with filter `{"reviewDate": {"operator": "after", "value": "-P30D"}}`
- AND object A whose `reviewDate` is 10 days before `now` and object B whose `reviewDate` is 60 days before `now`
- WHEN the scheduled job evaluates the filter
- THEN object A matches (it is later than `now - 30 days`) and object B does not

#### Scenario: Unresolvable reference instant fails closed
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "before", "value": "soon"}}`
- WHEN the scheduled job evaluates the filter against any object
- THEN no object matches
- AND the rule dispatches for nobody

#### Scenario: `all` combinator ANDs its clauses
- GIVEN a `scheduled` rule with filter `{"all": [{"field": "state", "operator": "notIn", "values": ["paid","voided"]}, {"field": "dueDate", "operator": "before", "value": "now"}]}`
- AND object A with `state: "received"` and a past `dueDate`, object B with `state: "paid"` and a past `dueDate`, and object C with `state: "received"` and a future `dueDate`
- WHEN the scheduled job evaluates the filter
- THEN only object A matches

#### Scenario: `any` combinator ORs its clauses
- GIVEN a `scheduled` rule with filter `{"any": [{"field": "status", "operator": "equals", "value": "escalated"}, {"field": "dueDate", "operator": "before", "value": "now"}]}`
- AND object A with `status: "escalated"` and a future `dueDate`, object B with `status: "open"` and a past `dueDate`, and object C with `status: "open"` and a future `dueDate`
- WHEN the scheduled job evaluates the filter
- THEN objects A and B match and object C does not

#### Scenario: Empty combinator lists resolve in opposite directions
- GIVEN a `scheduled` rule with filter `{"all": []}` and another with filter `{"any": []}`
- WHEN the scheduled job evaluates each filter against any object
- THEN every object matches the `all` rule
- AND no object matches the `any` rule

#### Scenario: A combinator entry ANDs with its sibling top-level entries
- GIVEN a `scheduled` rule with filter `{"register": "contracts", "any": [{"field": "status", "operator": "equals", "value": "expired"}, {"field": "renewalDecisionDate", "operator": "before", "value": "now"}]}`
- AND object A with `register: "contracts"` and `status: "expired"`, and object B with `register: "invoices"` and `status: "expired"`
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not
