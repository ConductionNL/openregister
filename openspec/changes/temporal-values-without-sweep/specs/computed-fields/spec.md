# Computed Fields: temporal values without a sweep

## ADDED Requirements

### Requirement: A calculation that reads the clock is temporal, a stamp is not
OpenRegister SHALL classify every `x-openregister-calculations` entry as a stamp, temporal, or plain. A stamp is a calculation whose expression returns its own stored value once that value is set (`coalesce` with its own property first, possibly inside `if`). A calculation is temporal when its expression contains the `now` operator or the `"now"` argument of `dateDiff`, or reads a temporal calculation of the same schema, and it is not a stamp. A calculation that reads only stamps and plain properties is plain. A temporal calculation is step-shaped when its declared property is a boolean or an enumerated string, and continuous otherwise. One classifier SHALL serve the render, the query and the moment timers.

#### Scenario: a countdown is temporal and continuous
@e2e exclude classification has no screen of its own; asserted by PHPUnit TemporalCalculationsTest
- **GIVEN** a schema declaring `daysRemaining` as `{"diffDays": [{"prop": "dueAt"}, {"now": []}]}` on a `number` property
- **WHEN** the schema's calculations are classified
- **THEN** `daysRemaining` is temporal and continuous

#### Scenario: a flag that reads a countdown is temporal and step-shaped
@e2e exclude classification has no screen of its own; asserted by PHPUnit TemporalCalculationsTest
- **GIVEN** `isOverdue` declared as `{"lt": [{"prop": "daysRemaining"}, 0]}` on a `boolean` property, and `daysRemaining` as above
- **WHEN** the schema's calculations are classified
- **THEN** `isOverdue` is temporal and step-shaped

#### Scenario: a close date is a stamp, and what reads it is plain
@e2e exclude classification has no screen of its own; asserted by PHPUnit TemporalCalculationsTest
- **GIVEN** `closedAt` declared as `{"coalesce": [{"prop": "closedAt"}, {"now": []}]}` inside an `if` on the status, and `retainUntil` as `closedAt` plus a number of months
- **WHEN** the schema's calculations are classified
- **THEN** `closedAt` is a stamp and `retainUntil` is plain

### Requirement: A temporal value is derived when the object is read
Every render of an object (a single read, a list page, an export, a report, a flow's object read) SHALL evaluate the object's temporal calculations against the object's own data and the current time, in dependency order, and SHALL return that value in place of any stored value, whether the calculation is declared `materialise: true` or not and without `_extend=calculations`. A temporal calculation that reads `@ref` or `@aggregate` SHALL NOT be evaluated on read; its stored value is returned, kept current by its moment timer.

#### Scenario: an untouched case shows today's countdown
@e2e exclude render-path contract with no screen of its own; asserted by PHPUnit RenderObject temporal overlay test
- **GIVEN** a case saved on 1 March with `dueAt` 31 March and a materialised `daysRemaining` stored as 30
- **WHEN** the case is read on 11 March
- **THEN** the response carries `daysRemaining` 20
- **AND** the stored row still holds 30

#### Scenario: a list page carries the same value as the detail read
@e2e exclude render-path contract with no screen of its own; asserted by PHPUnit RenderObject temporal overlay test
- **GIVEN** 50 cases with a temporal `daysRemaining`
- **WHEN** they are listed and one of them is read on its own
- **THEN** that case carries the same `daysRemaining` in both responses

#### Scenario: a temporal calculation that reads a reference keeps its stored value
@e2e exclude render-path contract with no screen of its own; asserted by PHPUnit RenderObject temporal overlay test
- **GIVEN** a temporal `escalationTier` that reads `@ref.pack.escalationTiers` and is stored as `reminder`
- **WHEN** the object is read
- **THEN** the response carries the stored `reminder` and no reference is resolved for the read

### Requirement: Filtering and sorting on a temporal value happen in the query
A list filter or sort on a temporal calculation SHALL be rewritten into a predicate or ordering on the date property the calculation compares with the current time, with the current time bound once per request, so that no stored column is needed. The rewrite SHALL cover comparisons of a date property with `now`, `dateDiff` and `diffDays` between a date property and `now` compared with a literal, `coalesce` of date properties, and conjunctions of these with equality on plain properties. A temporal calculation the rewrite cannot express SHALL be filtered on its stored value when it is materialised, and SHALL be refused with HTTP 400 naming the calculation when it is not. Facet counts SHALL use the same predicates.

#### Scenario: overdue cases are selected by their deadline
@e2e exclude query translation with no screen of its own; asserted by PHPUnit
- **GIVEN** `isOverdue` declared as `{"lt": [{"prop": "dueDate"}, {"now": []}]}` and three cases, one with `dueDate` yesterday
- **WHEN** a client lists `?isOverdue=true`
- **THEN** the query compares `dueDate` with the request's current time and returns the one case

#### Scenario: sorting on days remaining sorts on the due date
@e2e exclude query translation with no screen of its own; asserted by PHPUnit
- **GIVEN** `daysRemaining` declared as `{"dateDiff": {"from": "now", "to": {"prop": "dueDate"}, "unit": "days"}}`
- **WHEN** a client lists with `_order[daysRemaining]=asc`
- **THEN** the cases come back ordered by `dueDate` ascending

#### Scenario: an untranslatable filter on a virtual value is refused
@e2e exclude query translation with no screen of its own; asserted by PHPUnit
- **GIVEN** a non-materialised temporal calculation whose expression the rewrite cannot express
- **WHEN** a client filters on it
- **THEN** the response is 400 and names the calculation

### Requirement: A moment timer fires when a temporal value crosses, not an hourly scan
When an object is saved, OpenRegister SHALL compute, without any read beyond the payload of the save, the next instant within 400 days at which each materialised step-shaped temporal calculation changes value and at which each `calculatedChange` notification rule on a temporal field starts to hold, and SHALL store one moment per object and calculation or rule (replacing the previous one). With no change inside the horizon it SHALL store a re-check at the horizon. An object in a terminal lifecycle state SHALL have no moments, and deleting an object SHALL delete its moments. A worker SHALL fire moments whose instant has passed, each exactly once, reading them through an index on the instant: a calculation's moment re-saves the object as the system, which stores the new value, fires the schema's `calculatedChange` rules through the normal update events and arms the next moment; a rule's moment on a field that is not stored dispatches that rule with the field's value just before and at the instant. No job SHALL page through objects to find temporal changes.

#### Scenario: an overdue flag flips at the deadline
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **GIVEN** a case saved at 10:00 with a materialised `isOverdue` and `dueDate` the next day at 17:00
- **WHEN** the save completes
- **THEN** one moment is stored for `calc:isOverdue` at the next day 17:00
- **AND** when the worker runs after that instant the case is re-saved with `isOverdue` true and the moment for its next change is armed

#### Scenario: a due-soon notification fires once at its crossing
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **GIVEN** a sick-leave case whose `probleemanalyseDaysLeft` is a temporal value and a `calculatedChange` rule firing when it goes from above 14 to 14 or less
- **WHEN** the case is saved 20 days before `probleemanalyseDue`
- **THEN** a moment is armed 14 days before `probleemanalyseDue`
- **AND** when it fires the rule is dispatched once, and saving the case again later does not dispatch it a second time

#### Scenario: a closed case has no moments
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **GIVEN** a case with armed moments
- **WHEN** it moves to a terminal lifecycle state
- **THEN** its moments are deleted and none is armed

### Requirement: A value meant to be frozen is stored once at its transition
A stamp SHALL be written by the save that makes its transition and SHALL keep that value on every later save, rematerialisation and moment firing. A stamp SHALL NOT be overridden at read time. A stamp whose transition is driven by the clock SHALL be written by the re-save that the moment timer of the calculation it reads makes.

#### Scenario: a breach is stamped by the moment that crosses it
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **GIVEN** an open DSAR case whose `escalationTier` becomes `breached` at its deadline, and `breachedAt` stamped from it
- **WHEN** the moment at the deadline fires
- **THEN** `breachedAt` is set to the firing time
- **AND** later saves keep that value
