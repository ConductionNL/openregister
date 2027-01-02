# flow-business-timers Specification

## Purpose
How the flow engine's working calendar and SLA calculator measure time in working hours: when the working day opens, and how much working time elapsed between two moments, so a deadline or a dwell time counts the hours an organisation actually worked rather than wall-clock hours.

## Requirements

### Requirement: The calendar knows when the working day opens, and the calculator can measure elapsed working time

A working calendar SHALL carry an OPTIONAL `dayStartsAt`, the time of day the
organisation opens, written `HH:MM` in 24-hour form and defaulting to `09:00`.
A malformed value SHALL be refused by name rather than coerced. The working
day SHALL close `hoursPerWorkingDay` after it opens, and SHALL NOT extend
past the end of its own calendar day.

The calculator SHALL offer `elapsedBusinessHours(from, to, calendar)`: the
part of the interval that falls inside a working day's window, in hours,
negative when `to` precedes `from`.

No lifecycle, deadline, timer or escalation rule SHALL read `dayStartsAt`. A
calendar that declares none SHALL behave exactly as it does today.

#### Scenario: A weekend is not working time

- **GIVEN** a Monday-to-Friday calendar of eight hours opening at 09:00
- **WHEN** elapsed working hours are measured from Friday 16:00 to Monday 09:00
- **THEN** the answer SHALL be 1
- **AND** the same interval measured in hours SHALL still be 65
- @e2e exclude {calendar arithmetic over a Friday-to-Monday interval inside the SLA calculator, with no screen that measures elapsed working hours; PHPUnit ElapsedBusinessHoursTest::testAWeekendIsNotWorkingTime}

#### Scenario: Time outside the window is not counted

- **GIVEN** the same calendar
- **WHEN** elapsed working hours are measured from midnight to 09:00 on a working day
- **THEN** the answer SHALL be 0
- @e2e exclude {calendar arithmetic over an interval before the opening time, measured inside the SLA calculator with no screen that shows elapsed working hours; PHPUnit ElapsedBusinessHoursTest::testAnIntervalOutsideTheWindowIsZero}

#### Scenario: A malformed opening time is refused

- **GIVEN** a calendar declaring `dayStartsAt` as `9am`
- **WHEN** it is built
- **THEN** the build SHALL be refused with a message naming `dayStartsAt`
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/ElapsedBusinessHoursTest.php::testAMalformedOpeningTimeIsRefused (phpunit)

### Requirement: A working calendar says which zone its days are counted in

A working calendar SHALL carry an OPTIONAL `timezone`, an IANA zone name,
defaulting to `UTC`. A value that is not an IANA zone name SHALL be refused
with a message naming the field, and SHALL NOT be coerced.

The default SHALL NOT be the process's own default zone: the same calendar
must answer the same days on every instance.

The zone SHALL be the organisation's, and no rule SHALL read a viewer's
display zone in its place.

#### Scenario: The seeded Dutch calendar counts Dutch days

- **GIVEN** the `nl-national` calendar
- **WHEN** it is built
- **THEN** its zone SHALL be `Europe/Amsterdam`
- @e2e exclude {the zone the engine builds a calendar in is internal to the timer engine, and the settings dialog only echoes the stored field rather than the built calendar; PHPUnit WorkingCalendarZoneTest::testTheSeededDutchCalendarCountsDutchDays}

#### Scenario: A calendar with no zone counts UTC days

- **GIVEN** a calendar declaring no zone, on a server set to another zone
- **WHEN** it is built
- **THEN** its zone SHALL be `UTC`
- @e2e exclude {a calendar with no zone on a server set to another zone needs a server default zone a browser cannot set, and the dialog always submits a zone; PHPUnit WorkingCalendarZoneTest::testTheDefaultIsUtcAndNotTheServers}

#### Scenario: A zone that does not resolve is refused

- **GIVEN** a calendar declaring `CET+1`
- **WHEN** it is built
- **THEN** the build SHALL be refused with a message naming `timezone`
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/WorkingCalendarZoneTest.php::testAZoneThatDoesNotResolveIsRefused (phpunit)

### Requirement: A budget may roll its end date to a working day

The SLA shape SHALL accept an optional `rollToWorkingDay` of `none`, `next`
or `previous`, defaulting to `none`, and SHALL reject any other value. When
the computed fire moment falls on a day the resolved calendar does not count
as working, `next` SHALL move it to the first following working day and
`previous` to the last preceding working day, keeping the time of day.
`businessDays` budgets SHALL accept the option and SHALL NOT need it.

#### Scenario: a six-week term ending on Easter Monday ends on Tuesday

- **GIVEN** a `42 calendarDays` budget with `rollToWorkingDay: next` anchored so that the 42nd day is Tweede Paasdag on the `nl-national` calendar
- **WHEN** the timer is armed
- **THEN** `fire_at` is the Tuesday after Easter at the anchor's time of day
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testASixWeekTermEndingOnEasterMondayEndsOnTuesday (phpunit)

#### Scenario: a term without the option keeps its Sunday

- **GIVEN** the same budget with `rollToWorkingDay` absent
- **WHEN** the timer is armed
- **THEN** `fire_at` is Tweede Paasdag
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testTheSameTermWithoutTheRollKeepsEasterMonday (phpunit)

### Requirement: A rolled deadline says where it came from

`describe()` SHALL report `unrolledAt` and `rolledBy` (the name of the
non-working rule or `weekend`) whenever the roll changed the moment, and the
timer event ledger SHALL carry the same two values on the `armed`,
`extended` and `superseded` events.

#### Scenario: the handler reads why the term moved

- **GIVEN** a timer whose end date rolled from a Saturday to a Monday
- **WHEN** the timer is described
- **THEN** `unrolledAt` is the Saturday and `rolledBy` is `weekend`
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testTheHandlerReadsWhyASaturdayTermMoved (phpunit)

### Requirement: Extension and supersession re-apply the roll

`extend()` and `supersede()` SHALL compute the new moment and then apply the
timer's `rollToWorkingDay` against the same calendar, and the escalation
constraint SHALL be evaluated against the rolled moment.

#### Scenario: an extension that lands on Koningsdag rolls

- **GIVEN** an armed timer with `rollToWorkingDay: next` extended by two calendar days onto 27 April
- **WHEN** the extension is granted
- **THEN** the new `fire_at` is 28 April and the `extended` event carries `unrolledAt` 27 April
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testAnExtensionThatLandsOnKoningsdagRolls (phpunit)

### Requirement: A business timer is durable, subject-bound and cancelled by completion

The system SHALL persist every business timer as a durable record, keyed by the
subject it measures (subject type and subject uuid), with the originating run
and node recorded as OPTIONAL provenance rather than as identity. A timer whose
subject has no run SHALL be first-class.

A timer SHALL fire correctly across process restarts, deployments and arbitrary
gaps in cron execution: firing SHALL be decided from persisted state, never from
a scheduled callback, an in-memory handle, or a sleep. A timer due while the
instance was down SHALL fire on the first sweep after it comes back, and SHALL
fire exactly once.

A subject MAY carry several timers at once. Timers are not columns on the
subject; the subject's own advisory and enforcing dates are a PROJECTION of the
timers that bear on it.

When the subject reaches a terminal state, every non-fired timer bound to it
SHALL be cancelled with a recorded reason, in the same operation that made the
subject terminal. A cancelled timer SHALL never fire afterwards. An orphaned
timer that outlives its subject SHALL be treated as a defect, not as a
tolerable condition.

#### Scenario: A timer set weeks out survives a restart

- **GIVEN** an armed timer due in six weeks
- **WHEN** the instance is restarted and the sweep runs after the due moment
- **THEN** the timer MUST fire
- **AND** it MUST fire exactly once across all subsequent sweeps
- @e2e exclude covered by timer-store integration tests over a seeded clock

#### Scenario: Completing the work cancels the deadline

- **GIVEN** a task carrying an armed escalation timer and an armed expiry timer
- **WHEN** the task is completed before either is due
- **THEN** both timers MUST be recorded as cancelled with a reason
- **AND** no escalation MUST be raised and no expiry outcome MUST be applied
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testCompletingTheWorkCancelsBothTimersAndRaisesNothing (phpunit)

#### Scenario: A run is not required

- **GIVEN** a standalone subject with no run and no node
- **WHEN** a timer is armed against it
- **THEN** the timer MUST be accepted and behave identically to a run-bound one
- @e2e exclude a backend timer with no screen of its own; asserted by phpunit:Service\Flow\Timer\FlowTimerServiceTest::testATimerWithoutARunOrNodeIsArmedLikeARunBoundOne (a timer armed with no run and no node is armed, keeps both empty, and gets the same deadline, next rung and ledger row as a run-bound timer on the same subject)

### Requirement: An advisory due date notifies; an enforcing expiry transitions

The system SHALL distinguish two timer purposes with different consequences,
and SHALL NOT collapse them into one field:

- **`due` — advisory.** Reaching it SHALL raise the configured escalation and
  SHALL NOT change the subject's state. The work stays open, assigned and
  answerable after its due date passes.
- **`expiry` — enforcing.** Reaching it SHALL apply the timer's configured
  outcome, which transitions the subject away from the performer.

The enforcing outcome vocabulary SHALL be `error`, `skip`, `dead_letter` and
`transition:<action>`, and each value SHALL produce a DISTINCT, observable
result. In particular `skip` SHALL mean "the work is abandoned and the process
continues", which is not what `error` means; an implementation in which the two
produce the same subject state SHALL be treated as not meeting this requirement.

A subject MAY carry both a `due` timer and an `expiry` timer with different
moments. Neither SHALL be derived from the other.

#### Scenario: Passing the due date does not close the work

- **GIVEN** a task with a due timer and no expiry timer
- **WHEN** the due moment passes and the sweep runs
- **THEN** the escalation MUST be raised
- **AND** the task MUST remain in its current state, still assignable and still
  completable by its performer
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testADueTimerPastItsMomentStaysArmedAndIsOverdueOnRead (phpunit)

#### Scenario: skip and error are different outcomes

- **GIVEN** two expiry timers on comparable subjects, one `onExpiry: skip` and
  one `onExpiry: error`
- **WHEN** both expire
- **THEN** the resulting subject states MUST differ
- **AND** the `skip` subject's process MUST be able to continue while the
  `error` subject's MUST be marked failed
- @e2e exclude no screen: the expiry outcome is applied by the timer sweep and the task service; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Task\TaskServiceTimerOutcomeTest::testTheFourOutcomesLeaveFourDistinguishableStates and OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\FlowTimerServiceTest::testTheFourExpiryOutcomesAreAppliedAsDistinctNamedTaskActions

### Requirement: Business time is measured against ONE resolvable working calendar

The system SHALL accept a service level expressed as `{value, unit}` where
`value` is an integer from 1 to 10000 inclusive and `unit` is one of `hours`,
`businessDays` or `calendarDays`, and SHALL reject any other shape.

`businessDays` SHALL be resolved against a NAMED working calendar, not against a
hard-coded rule. A working calendar SHALL define which weekdays are working
days, which dates are non-working, and how many working hours a working day
contains. The working-hours figure is REQUIRED because without it `hours` and
`businessDays` are not commensurable, and the escalation constraint below
requires comparing them.

Calendar resolution SHALL be: the calendar named on the timer, else the calendar
configured for the subject's organisation, else the seeded national default.
Resolution SHALL be deterministic and SHALL NOT silently fall back to
"weekdays only" when a named calendar cannot be resolved — an unresolvable
calendar name SHALL be an error at arm time, not a quiet downgrade at fire time.

Non-working dates SHALL be COMPUTED for the rules that are computable rather
than enumerated as a fixed list of dates, so that the calendar does not expire.
A calendar whose correctness ends on a known date SHALL be rejected.

#### Scenario: A business-day deadline skips non-working days

- **GIVEN** a 3-businessDays SLA armed on a Thursday, against a calendar whose
  Saturday and Sunday are non-working
- **WHEN** the fire moment is computed
- **THEN** it MUST fall on the following Tuesday, not the following Sunday
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/SlaCalculatorTest.php::testThreeBusinessDaysFromThursdayLandOnTuesday (phpunit)

#### Scenario: The calendar does not expire

- **GIVEN** the seeded national default calendar
- **WHEN** a deadline is computed for a date more than five years in the future
- **THEN** the non-working dates for that year MUST still be correct
- **AND** no year MUST resolve to weekends-only through an exhausted table
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/WorkingCalendarTest.php::testNationalCalendarIsCorrectMoreThanFiveYearsOut (phpunit)

#### Scenario: An unknown calendar is refused, not downgraded

- **GIVEN** a timer configuration naming a calendar that does not exist
- **WHEN** the timer is armed
- **THEN** arming MUST fail with an error naming the missing calendar
- **AND** no timer MUST be created with a substituted calendar
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testAnUnknownCalendarIsRefusedNotDowngraded (phpunit)

### Requirement: A suspended deadline holds elapsed time, not a moment

The system SHALL support suspending a running timer (opschorting) and resuming
it, such that the time already elapsed before suspension is PRESERVED and the
time spent suspended does NOT count against the deadline.

The persisted state SHALL be sufficient to answer "how much of this term
remains" at any moment, including while suspended. A stored target timestamp
alone SHALL NOT be treated as sufficient: it cannot express a suspended term,
because there is no moment to which the remainder can be added until the term
resumes.

Remaining time SHALL be preserved in the timer's OWN unit. A term expressed in
business days that is suspended over a weekend SHALL resume with the same number
of business days remaining — the weekend consumed neither elapsed time nor
suspended time that mattered.

While suspended, a timer SHALL NOT fire, SHALL NOT escalate, and SHALL NOT be
reported as overdue. Suspending and resuming SHALL each be recorded with actor,
moment and reason, because the suspension of a legal term is itself a decision
that has to be evidenced.

#### Scenario: A hersteltermijn pause returns the remainder intact

- **GIVEN** an 8-week term with 19 days elapsed, suspended for a 14-day
  hersteltermijn
- **WHEN** the applicant responds on day 6 of the suspension and the term
  resumes
- **THEN** the remaining term MUST be the original 8 weeks minus 19 days
- **AND** the 6 suspended days MUST NOT have been consumed
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testAHersteltermijnPauseReturnsTheRemainderIntact (phpunit)

#### Scenario: A suspended term is not overdue

- **GIVEN** a timer suspended before its fire moment, left suspended past that
  moment
- **WHEN** the sweep runs and the subject is listed
- **THEN** the timer MUST NOT fire
- **AND** the subject MUST NOT be reported as overdue
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerSweepTest.php::testASuspendedTimerIsNeverSelected and tests/Unit/Service/Flow/Timer/FlowTimerScopeDescribeTest.php::testASuspendedTimerIsNotOverdue (phpunit)

#### Scenario: Suspension is evidenced

- **GIVEN** a timer suspended and later resumed
- **WHEN** its history is read
- **THEN** both events MUST carry the acting identity, the moment and the
  recorded reason
- @e2e exclude no screen: the timer history is read through the timer service and its API; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\FlowTimerServiceTest::testAHersteltermijnPauseReturnsTheRemainderIntact

### Requirement: An extension is bounded and may only be granted before expiry

The system SHALL support extending a timer (verdaging) by a stated amount with a
stated rationale, and SHALL bound how many times a given timer may be extended.
The default bound SHALL be ONE.

An extension SHALL be REFUSED once the timer has fired or expired. A term that
has already run out cannot be lengthened retroactively; permitting it would let
a breach be erased after the fact.

An extension SHALL require a non-empty rationale and SHALL record the actor,
the moment, the prior fire moment and the new one. An extension request that
would exceed the bound SHALL be refused with an error naming the bound; an
authorized override path MAY exist but SHALL be a distinct, separately
authorized operation that is itself recorded as an override.

#### Scenario: The second extension is refused

- **GIVEN** a timer with an extension bound of one that has been extended once
- **WHEN** a second extension is requested through the standard path
- **THEN** it MUST be refused with an error naming the bound
- **AND** the fire moment MUST be unchanged
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testTheSecondExtensionIsRefusedNamingTheBoundAndTheOverrideIsRecordedAsOne (phpunit)

#### Scenario: Extending after expiry is refused

- **GIVEN** a timer that has already fired
- **WHEN** an extension is requested
- **THEN** it MUST be refused
- **AND** the recorded breach MUST remain recorded
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testExtendingAfterExpiryIsRefusedAndTheBreachStays (phpunit)

### Requirement: Each escalation rung fires exactly once

The system SHALL support an ordered escalation ladder against a timer, where
each rung names a distance from the deadline and the recipients, priority and
message identity for that distance. Reaching a rung SHALL raise a NAMED
transition on the timer carrying the rung's recipients and priority.

Each rung SHALL fire AT MOST ONCE per timer. This SHALL be enforced by a
uniqueness constraint on the persisted fire record, not by a read-then-write
check on a document, so that two concurrent sweeps cannot both conclude the rung
is unfired.

A sweep pass that skips several rungs — because the instance was down, or
because an extension moved the deadline backwards — SHALL fire the rungs it
passed in ladder order, each once, and SHALL NOT collapse them into the most
severe one only.

The seeded default ladder SHALL be 14 days to the handler at low priority,
7 days to the handler and team leader at medium, 2 days to the handler, team
leader and manager at high, and 0 days to the same recipients at critical. The
ladder SHALL be data that an administrator can edit, not a compiled-in constant.

#### Scenario: A daily sweep does not repeat a rung

- **GIVEN** a timer whose 7-day rung fired yesterday
- **WHEN** the sweep runs again today, still more than 2 days from the deadline
- **THEN** no escalation MUST be raised
- @e2e exclude a timer sweep with no screen of its own; asserted by phpunit:Service\Flow\Timer\EscalationLadderServiceTest::testDueRungsFireEveryPassedRungInLadderOrderOnceEach

#### Scenario: Concurrent sweeps fire a rung once

- **GIVEN** two sweep passes evaluating the same unfired rung at the same moment
- **WHEN** both attempt to fire it
- **THEN** exactly one MUST succeed
- **AND** the other MUST observe the rung as already fired and take no action
- @e2e exclude covered by a concurrency test asserting the uniqueness constraint

#### Scenario: A downtime gap fires the skipped rungs in order

- **GIVEN** a timer whose 14-day and 7-day rungs are both unfired, and the
  deadline is now 5 days away
- **WHEN** the sweep runs
- **THEN** both rungs MUST fire, in ladder order, once each
- @e2e exclude covered by sweep integration tests over a seeded clock

### Requirement: An escalation rule is validated against its SLA in commensurable units

An escalation rule SHALL take the shape `{trigger, offset, offsetUnit,
notifyRole, escalateToRole, openIncident, consequence}` where `trigger` is
`preBreach`, `slaBreached` or `postBreach` and `offsetUnit` is one of `hours`, `businessDays` or
`calendarDays` — the SAME unit set the SLA accepts, so that any SLA can carry a
warning expressed in its own terms.

An escalation rule SHALL be REFUSED unless an SLA is present on the same
configuration: a warning before a breach is meaningless without the term it
warns about.

For `trigger: preBreach`, the offset SHALL NOT exceed the SLA. This comparison
SHALL be made after NORMALISING both the offset and the SLA to an absolute
duration against the resolved working calendar. Comparing the two `value`
integers directly SHALL be treated as not meeting this requirement, because it
both rejects valid configurations and admits invalid ones whenever the units
differ.

A `postBreach` rung SHALL fall `offset` after the deadline, at the same
instant a `slaBreached` rung with that offset would, and SHALL be addressed to
the party rather than escalated inward. Its optional `consequence` is a short
line in the case type's words, carried on the fired event.

#### Scenario: A postBreach rung falls after the deadline with its consequence

- **GIVEN** an SLA of `{value: 14, unit: calendarDays}` and a rule
  `{trigger: postBreach, offset: 2, offsetUnit: calendarDays, consequence: "we decide on what we have"}`
- **WHEN** the rule is normalised and placed on the timeline
- **THEN** its key MUST be `postBreach:2:calendarDays`, its instant two
  calendar days after the deadline, and its consequence kept
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/EscalationLadderServiceTest.php::testAPostBreachRungFallsAfterTheDeadlineAndCarriesItsConsequence (phpunit)

#### Scenario: A short warning on a longer SLA is accepted across units

- **GIVEN** an SLA of `{value: 2, unit: calendarDays}` and a preBreach rule of
  `{offset: 24, offsetUnit: hours}`
- **WHEN** the configuration is validated
- **THEN** it MUST be accepted, because 24 hours is inside 2 calendar days
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/EscalationLadderServiceTest.php::testAShortWarningOnALongerSlaIsAcceptedAcrossUnits (phpunit)

#### Scenario: A long warning on a shorter SLA is refused across units

- **GIVEN** an SLA of `{value: 48, unit: hours}` and a preBreach rule of
  `{offset: 5, offsetUnit: businessDays}`
- **WHEN** the configuration is validated
- **THEN** it MUST be refused with an error stating the offset exceeds the SLA
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/EscalationLadderServiceTest.php::testALongWarningOnAShorterSlaIsRefusedAcrossUnits (phpunit)

#### Scenario: An escalation rule without an SLA is refused

- **GIVEN** a configuration carrying an escalation rule and no SLA
- **WHEN** it is validated
- **THEN** it MUST be refused
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/EscalationLadderServiceTest.php::testARuleWithoutAnSlaIsRefused (phpunit)

### Requirement: Overdue is derived from the clock and never stored

The system SHALL derive overdue-ness by comparing the applicable deadline to the
current moment at read time. It SHALL NOT persist an `overdue` flag, an
`overdue` state value, or any equivalent field whose truth depends on the clock.

Derived time facts — whether a subject is past due, how long until it is due,
how long it has been overdue — SHALL be computed on read and SHALL account for
suspension: suspended time SHALL NOT contribute to being overdue.

A query for overdue subjects SHALL return the correct set whether or not any
background job has run. Correctness SHALL NOT depend on a sweep having
previously written a marker.

#### Scenario: Overdue is correct with the sweep disabled

- **GIVEN** a subject whose deadline passed while the sweep job was disabled
- **WHEN** the overdue query runs
- **THEN** the subject MUST be returned as overdue
- @e2e exclude no screen: overdue is derived on read from the armed state and the fire moment, with no sweep in between; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\FlowTimerServiceTest::testADueTimerPastItsMomentStaysArmedAndIsOverdueOnRead

#### Scenario: No writable overdue field is exposed

- **GIVEN** the timer and subject write surfaces
- **WHEN** a caller attempts to set overdue-ness directly
- **THEN** there MUST be no field accepting it
- @e2e exclude no screen: the absence of a stored overdue field is a property of the timer and task entities; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\FlowTimerEntitiesTest::testNoWriteSurfaceAcceptsOverdueness and OCA\OpenRegister\Tests\Unit\Db\FlowTimerEntitiesTest::testSerialisationCarriesNoOverdueField

### Requirement: A deadline declares its legal effect, and only a legal one enforces

The system SHALL record, per timer, which kind of deadline it is:

- `none` — an internal or planned date;
- `servicenorm` — a service standard the organisation set itself;
- `wettelijk` — a term with legal effect.

These SHALL be able to coexist on one subject with DIFFERENT moments, because
they routinely do: the service standard is escalated on, the legal term is
alarmed on, and the planned date is neither.

An enforcing outcome — one that transitions the subject — SHALL be permitted
ONLY on a timer whose legal effect is `wettelijk`. A `servicenorm` or `none`
timer SHALL be advisory regardless of configuration, and an attempt to give one
an enforcing outcome SHALL be refused at arm time.

The breach of a `wettelijk` timer SHALL be recorded permanently and SHALL
survive the subject's completion, because the fact that a statutory term was
exceeded does not stop being true when the work is eventually done.

#### Scenario: Three deadlines on one subject

- **GIVEN** a subject with a planned date, a service standard and a statutory
  term at three different moments
- **WHEN** each is reached in turn
- **THEN** each MUST produce its own outcome independently
- **AND** none MUST be overwritten or superseded by another
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testASubjectMayCarryThreeDeadlinesWithDifferentMomentsIndependently (phpunit)

#### Scenario: A service standard cannot enforce

- **GIVEN** a timer with legal effect `servicenorm` configured with an enforcing
  outcome
- **WHEN** it is armed
- **THEN** arming MUST be refused with an error naming the legal-effect
  constraint
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testOnlyAWettelijkExpiryTimerMayEnforce (phpunit)

#### Scenario: A statutory breach outlives completion

- **GIVEN** a `wettelijk` timer that fired as breached
- **WHEN** the subject is later completed
- **THEN** the breach record MUST remain readable
- @e2e exclude no screen: completing a task cancels only its open timers inside the timer service; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\FlowTimerServiceTest::testAStatutoryBreachOutlivesCompletion

### Requirement: A deadline's anchor is stored, so a moved anchor re-arms the timer

The system SHALL store a timer's clock ANCHOR — the named event the term runs
from, plus any offset from it — alongside the computed fire moment, and SHALL
NOT store only the computed moment.

The anchor is stored because a term frequently does not start when the subject
was created. A decision term on an objection runs from the day AFTER the
objection window closes, not from the day the objection was received; storing
only "fires on the 15th" loses the fact that the 15th was derived from a window
that can itself move.

When the anchoring event moves, the system SHALL re-arm the timer from the new
anchor: the prior timer SHALL be marked superseded rather than mutated, and a
new timer SHALL carry the recomputed moment, so the history shows what the
deadline used to be and why it changed. Escalation rungs already fired on the
superseded timer SHALL NOT be re-fired by the successor unless the successor's
deadline puts them back in the future.

#### Scenario: The clock starts after the window closes

- **GIVEN** an objection received on the 3rd, an objection window closing on the
  20th, and a decision term anchored to `window_closed` with an offset of one
  calendar day
- **WHEN** the timer is armed
- **THEN** the term MUST start on the 21st, not the 3rd
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testTheClockStartsTheDayAfterTheWindowCloses (phpunit)

#### Scenario: A moved window supersedes the timer

- **GIVEN** an armed timer anchored to a window that is subsequently extended
- **WHEN** the anchoring event moves
- **THEN** the prior timer MUST be marked superseded and a successor MUST carry
  the recomputed moment
- **AND** the superseded timer MUST NOT fire
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testAMovedAnchorSupersedesTheTimerAndInheritsOnlyTheRungsStillInThePast (phpunit)

### Requirement: The sweep is bounded to due work by index, not by a page of candidates

The sweep SHALL select the work it processes by a query bounded on state AND
fire moment together, so that every row it reads is a row it acts on.

It SHALL NOT select a fixed page of open records and then discard the not-yet-due
ones in application code. That shape has a measurable failure mode: once the
number of open records exceeds the page size, a due record outside the page is
never reached, and the job reports a clean pass while doing nothing about it.

Each pass SHALL be bounded by a batch limit and SHALL be safely re-entrant: two
overlapping passes SHALL NOT double-fire, and an interrupted pass SHALL leave no
timer half-fired. A pass SHALL log the counts it acted on, and those counts
SHALL reflect work performed rather than rows examined.

#### Scenario: A due timer beyond the batch size is still reached

- **GIVEN** a batch limit of N, more than N armed timers that are not yet due,
  and one armed timer that is due
- **WHEN** the sweep runs
- **THEN** the due timer MUST be processed in that pass
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerSweepTest.php::testADueTimerBeyondTheBatchSizeIsStillReached (phpunit)

#### Scenario: Overlapping passes do not double-fire

- **GIVEN** two sweep passes overlapping over the same due timer
- **WHEN** both run to completion
- **THEN** the timer MUST fire exactly once
- **AND** its outcome MUST be applied exactly once
- @e2e exclude covered by a concurrency test over the sweep

#### Scenario: Counts report work, not reads

- **GIVEN** a sweep pass over a store containing many not-due timers and three
  due ones
- **WHEN** the pass logs its result
- **THEN** the reported fired count MUST be three
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Timer\FlowTimerSweepTest::testCountsReportWorkNotReadsAndTruncationIsVisible

### Requirement: A user task arms its own deadline

`openregister.user-task` SHALL arm a business timer when it creates its task,
and only when the node declares an `sla`. A node that declares none SHALL arm
nothing and behave exactly as it did before this requirement existed.

The timer SHALL be bound to the TASK — `subjectType: 'task'` with the task's
uuid — which is the same pair the terminal listener cancels on. Arming against
anything else produces a timer nothing ever cancels, which this spec already
calls a defect rather than a tolerable condition.

The run and node SHALL be recorded as provenance rather than identity, per the
durability requirement above.

An SLA that is declared and CANNOT be armed SHALL fail the node. A task
carrying a declared deadline with no timer is a term nobody is measuring, and
for a `wettelijk` deadline that is a legal defect rather than something to log
and continue from.

**Why this requirement exists.** Everything above it was implemented, tested
and unreachable: `FlowTimerService::arm()` had no production caller anywhere in
the app. Every reference lived in its own unit test. A node could describe an
SLA in full and no clock would ever start.

@e2e exclude Arming happens inside a flow run against a persisted task and a resolvable working calendar; observing it needs a seeded run and a clock, which the timer suite already provides. Covered by UserTaskNodeTest with a negative control: removing the arm call fails the binding assertion.

#### Scenario: A declared SLA arms a timer bound to the task

- **GIVEN** a user-task node declaring an `sla` and a `ladder`
- **WHEN** it creates its task
- **THEN** a timer MUST be armed with `subjectType: 'task'` and that task's uuid
- **AND** the sla and ladder MUST reach the timer
- **AND** the run and node MUST be recorded on it
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/UserTaskNodeTest.php::testADeclaredSlaArmsATimerBoundToTheTask (phpunit)

#### Scenario: A node without an SLA arms nothing

- **GIVEN** a user-task node declaring no `sla`
- **WHEN** it creates its task
- **THEN** no timer MUST be armed
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/UserTaskNodeTest.php::testANodeWithoutAnSlaArmsNothing (phpunit)

#### Scenario: An unarmable SLA fails the node

- **GIVEN** a node whose declared SLA cannot be armed
- **WHEN** it creates its task
- **THEN** the node MUST fail rather than continue without a deadline
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Flow\Nodes\UserTaskNodeTest::testAnUnarmableSlaFailsRatherThanSilentlyLosingTheDeadline

### Requirement: A working calendar counts its days in a named time zone

A working calendar SHALL carry a required `timeZone` holding an IANA
identifier, validated through `DateTimeZone`, and the system SHALL evaluate
whether a moment falls on a working day, and walk days when adding or
measuring a budget, in that zone. The seeded `nl-national` calendar SHALL
use `Europe/Amsterdam`.

#### Scenario: a late-evening anchor counts from the right date

- **GIVEN** a `1 businessDays` budget anchored at 2027-03-12T23:30:00+01:00, a Friday in Amsterdam, on `nl-national`
- **WHEN** the timer is armed
- **THEN** `fire_at` is Monday 2027-03-15T23:30:00+01:00 and not Sunday, which is what the UTC date 2027-03-12T22:30Z plus one walked day would give
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerServiceTest.php::testALateEveningAnchorCountsFromTheLocalDate (phpunit)

#### Scenario: an unknown zone is refused

- **GIVEN** a calendar body with `timeZone: "Europe/Nowhere"`
- **WHEN** it is written
- **THEN** the write is refused with 422 naming the identifier
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/CalendarTimeZoneTest.php::testAnUnknownZoneIsRefused (phpunit)

### Requirement: Existing calendars are given a zone on upgrade

The migration SHALL set `timeZone` on every existing working calendar from
the instance's `default_timezone`, falling back to `UTC` with a logged
warning that names the calendar.

#### Scenario: an instance in Amsterdam upgrades

- **GIVEN** `default_timezone` is `Europe/Amsterdam` and two calendars without a zone
- **WHEN** the migration runs
- **THEN** both calendars carry `Europe/Amsterdam` and nothing is logged as a warning
- @e2e exclude {migration, covered by a migration test}

### Requirement: Reported dates name their zone

`describe()` and the timer ledger SHALL carry the calendar's `timeZone` and
SHALL format every reported date in that zone beside the UTC instant.

#### Scenario: a handler sees the local date

- **GIVEN** a timer on `nl-national` with `fire_at` 2027-06-30T21:59:00Z
- **WHEN** it is described
- **THEN** the description shows `2027-06-30 23:59 Europe/Amsterdam` beside the instant
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerDescribeTimeZoneTest.php::testAHandlerSeesTheLocalDateBesideTheInstant (phpunit)

### Requirement: The engine explains a deadline for a chosen date without arming anything

The system SHALL provide an administrator-only endpoint that takes a
calendar, an anchor moment and an SLA shape, and returns the fire moment the
arm path would compute together with every day the walk examined, the rule
that made a day non-working, the roll applied and the calendar's zone. The
endpoint SHALL create no timer, no ledger event and no audit entry.

#### Scenario: the working of a term across Easter is printed

- **GIVEN** `nl-national`, an anchor on the Thursday before Easter and `2 businessDays`
- **WHEN** the diagnostic is called
- **THEN** the walk lists Goede Vrijdag, Saturday, Sunday and Tweede Paasdag as skipped with their names and the fire moment is the following Wednesday

#### Scenario: the diagnostic leaves no trace

- **GIVEN** the timer table and the ledger before a diagnostic call
- **WHEN** the diagnostic is called ten times
- **THEN** both are unchanged
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/TermDiagnosticTest.php::testTheDiagnosticHoldsNothingThatCanWrite and tests/Unit/Service/Flow/Timer/TermDiagnosticTest.php::testTenCallsLeaveNoTrace (phpunit)

### Requirement: The diagnostic is reachable from the calendar admin page and by deep link

The working calendar admin page SHALL offer a panel that calls the diagnostic
and renders the walk, and SHALL accept `calendar` and `sla` query parameters
that preselect the form.

#### Scenario: a consuming app opens the panel preselected

- **GIVEN** a link `/settings/admin/openregister?section=calendars&calendar=nl-national&sla=42:calendarDays:next`
- **WHEN** an administrator opens it
- **THEN** the panel shows `nl-national` and the SLA filled in, waiting for an anchor date

### Requirement: A working calendar declares the hours of the day its clock runs (REQ-SHR-001)

Which hours the clock runs is configuration, not code. A working calendar MAY
declare `serviceHours`: for each working weekday, one or more windows with a
start and an end, stated in the calendar's own time zone. An administrator
owns them, beside the working weekdays and the holiday rules on the same
calendar, and the fire moment of a term whose unit is hours SHALL follow the
windows that calendar declares rather than any hour written into the engine.
A calendar that declares no windows SHALL behave exactly as it does today. A
window whose end is not after its start, windows that overlap on one weekday,
and a window on a weekday the calendar does not work SHALL be refused when the
calendar is written, naming the weekday.

The elapsed reading of an hours term SHALL be measured in the same windows the
fire moment was computed in. A deadline counted inside the windows beside a
report counted across one unbroken block disagree by the length of the break,
and whoever reads the two cannot tell which is wrong.

> **The worked example is the configured window's, not a fixed hour.** This
> requirement said the Friday example landed at 11:00 and the implementation
> answered 12:00, and that disagreement stood as an open question for a day.
> Neither side was declared right: 11:00 and 12:00 are both correct answers to
> the same term against different opening times, which is the point of the
> requirement being about configuration. The example below names its window and
> follows from it, and `ServiceHoursAreAdministeredTest` asserts exactly this
> arithmetic, so the two cannot drift apart again without one turning red.
> Eleven o'clock is the answer against a counter that opens at 08:00, or to a
> three-hour term against this one.

#### Scenario: four service hours from Friday afternoon land on Monday

- **GIVEN** a calendar configured to work Monday to Friday, open 09:00 to 17:00 on each of them
- **AND** a 4-hour term armed on Friday at 16:00
- **WHEN** the fire moment is computed
- **THEN** it falls on the following Monday at 12:00, because the Friday gives one open hour and three remain from Monday's opening
- @e2e tests/e2e/ci/service-hours-admin.spec.ts (`@e2e flow-business-timers::four-service-hours-from-friday-afternoon-land-on-monday`), which stores the windows through the admin form and reads them back; the arithmetic itself is `ServiceHoursAreAdministeredTest::testFourServiceHoursFromFridayAfternoonAreDueMondayAtNoon`

#### Scenario: a closed midday is closed

- **GIVEN** a calendar open 09:00 to 12:30 and 13:30 to 17:00, and a 4-hour term armed on Monday at 11:00
- **WHEN** the fire moment is computed
- **THEN** it falls on the Monday at 16:00, the hour of the break having been skipped
- **AND** the calendar's hours in a working day read 7, derived from the windows rather than declared beside them
- @e2e tests/e2e/ci/service-hours-admin.spec.ts (`@e2e flow-business-timers::a-closed-midday-is-closed`), which types the split day into the form; the arithmetic is `ServiceHoursAreAdministeredTest::testTheLunchBreakIsNotCounted`

#### Scenario: a non-working day is skipped entirely

- **GIVEN** the same calendar and a 2-hour term armed on the Friday before a public holiday at 16:30
- **WHEN** the fire moment is computed
- **THEN** it falls on the next working day, not on the holiday
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/ServiceHoursTest.php::testAPublicHolidayAfterTheWeekendIsSkippedEntirely (phpunit)

#### Scenario: a calendar without windows is unchanged

- **GIVEN** a calendar declaring no `serviceHours`
- **WHEN** terms are computed against it
- **THEN** the results are identical to those before this change
- **AND** the shipped calendars declare none, so no upgrade moves a deadline that is already running
- @e2e exclude {the assertion is that nothing changed, which has no screen; `ServiceHoursAreAdministeredTest::testACalendarWithoutWindowsCountsHoursAsItAlwaysDid` and the untouched `ElapsedBusinessHoursTest` are the coverage}

#### Scenario: an unconfigured holiday list means no holidays

- **GIVEN** an organisation that closes on no fixed day of the year
- **WHEN** it saves a calendar with an empty holiday list
- **THEN** the calendar is accepted and keeps no non-working dates
- **AND** no error asks it to name a holiday it does not keep
- @e2e tests/e2e/ci/service-hours-admin.spec.ts (`@e2e flow-business-timers::an-unconfigured-holiday-list-means-no-holidays`)

#### Scenario: an overlapping window is refused

- **GIVEN** a calendar declaring 09:00 to 13:00 and 12:00 to 17:00 on one weekday
- **WHEN** it is written
- **THEN** the write fails naming the weekday
- @e2e tests/e2e/ci/service-hours-admin.spec.ts (`@e2e flow-business-timers::an-overlapping-window-is-refused`), which also writes as an ordinary user and requires the refusal

### Requirement: More than one set of service hours is resolved and named (REQ-SHR-002)

Service hours SHALL be resolved through the existing calendar resolution
order of record type, unit and instance, so that two parts of one
organisation may keep different hours by naming different calendars. The
diagnostic of a computed term SHALL name the calendar that decided it and
the windows that were applied.

#### Scenario: the counter and the back office count differently

- **GIVEN** a schema naming a calendar open 09:00 to 12:30 and another schema naming a calendar open 09:00 to 17:00
- **WHEN** an identical 6-hour term is computed on each
- **THEN** the two fire moments differ
- **AND** each diagnostic names its own calendar
- @e2e exclude {timer fire moments computed from per-schema service hours are engine internals with no screen showing a term's fire moment or diagnostic; PHPUnit ServiceHoursTest::testTheCounterAndTheBackOfficeCountDifferently and ::testTheDiagnosticNamesTheCalendarAndTheWindows}

#### Scenario: the answer explains itself

- **GIVEN** any computed hours term
- **WHEN** its diagnostic is read
- **THEN** it names the resolved calendar and the windows applied
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Timer\ServiceHoursTest::testTheDiagnosticNamesTheCalendarAndTheWindows

### Requirement: Working calendars are administered under Nextcloud admin settings

The system SHALL offer an administrator a page under the OpenRegister admin
settings section that lists every working calendar, edits its
`workingWeekdays`, `hoursPerWorkingDay`, `rules`, `exceptions`, `title` and
`organisation`, and previews the non-working dates of a chosen year from the
unsaved definition. The page SHALL write through the objects API and SHALL
NOT keep a store of its own.

#### Scenario: an administrator adds a local closure day

- **GIVEN** the seeded `nl-national` calendar and an administrator
- **WHEN** the administrator adds an `exceptions` entry for 2027-05-05 and saves
- **THEN** `GET /api/objects/flow-timers/working-calendar/nl-national` returns the exception and a timer armed afterwards skips 2027-05-05
- Covered by `tests/e2e/ci/working-calendar-admin.spec.ts` (`@e2e flow-business-timers::an-administrator-adds-a-local-closure-day`), which seeds its own calendar rather than editing the seeded `nl-national` other suites depend on.

#### Scenario: the preview shows Koningsdag observed on the 26th

- **GIVEN** the `nl-national` rules and the year 2031, in which 27 April is a Sunday
- **WHEN** the administrator previews 2031
- **THEN** the list holds 2031-04-26 named Koningsdag and not 2031-04-27
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Controller\WorkingCalendarControllerTest::testThePreviewShowsKoningsdagObservedOnThe26th

### Requirement: Every write of a working calendar is validated the same way

The system SHALL run `WorkingCalendar::fromArray()` on every create and
update of a `working-calendar` object, whichever door the write came through,
and SHALL refuse with HTTP 422 and the validator's message when it throws. A
calendar consisting only of enumerated dates SHALL be refused at write time.

#### Scenario: an enumerated-only calendar is refused over the API

- **GIVEN** a request body with `workingWeekdays`, `hoursPerWorkingDay`, an empty `rules` list and twenty `exceptions`
- **WHEN** it is posted to `/api/objects/flow-timers/working-calendar`
- **THEN** the response is 422 and names the missing rules

### Requirement: Only an administrator writes a calendar, and a referenced one cannot be deleted

The `flow-timers` register SHALL grant read to authenticated users and
create, update and delete to administrators. Deleting a calendar named by an
armed or suspended timer SHALL be refused with the number of timers and up to
ten of their uuids.

#### Scenario: a calendar with an armed timer survives a delete

- **GIVEN** a calendar `gemeente-x` and one armed timer with `calendar_slug` `gemeente-x`
- **WHEN** an administrator deletes the calendar
- **THEN** the response is 409, names one timer, and the calendar still resolves
- @e2e exclude {delete guard, covered by `WorkingCalendarGuardListenersTest::testACalendarWithAnArmedTimerSurvivesTheDelete`, which asserts the 409, the count and the uuid sample}

### Requirement: The objects API is the public API of the calendar

The system SHALL serve working calendars, their hours and their holidays
through the objects API and SHALL NOT add a second calendar endpoint. The
API documentation SHALL name the register and schema.

#### Scenario: a script pushes a municipal holiday list

- **GIVEN** an administrator's API credentials and a calendar `gemeente-x`
- **WHEN** the script PUTs the calendar with three added `exceptions`
- **THEN** the next timer armed for that organisation skips the three dates
- @e2e exclude a timer calculation with no screen of its own, over the generic object PUT; asserted by phpunit:Service\Flow\Timer\SlaCalculatorTest::testThreeAddedExceptionDatesAreSkippedByTheNextTimer (a calendar with three added exceptions lands three business days from 3 September on Friday 11 September, not Tuesday 8 September)
- @e2e exclude timer arithmetic with no screen of its own; asserted by phpunit:Service\Flow\Timer\CalendarPushedExceptionsTest::testThePushedExceptionsAreSkippedWhenATimerIsArmed (a calendar with three pushed exceptions moves a one business day timer past them; seen red with the exceptions dropped)

### Requirement: A working calendar resolves per record type, unit and instance (REQ-WCA-005)

A schema and an organisational unit MAY each name a working calendar. The
engine SHALL resolve the calendar for a term in the order record type,
unit, instance, and SHALL fall through to the instance calendar when
nothing nearer names one. The resolved calendar SHALL be named in the
term's diagnostic.

#### Scenario: burgerzaken counts differently from vergunningen

- **GIVEN** one schema naming a counter-hours calendar and another naming none
- **WHEN** a term is computed on each
- **THEN** the first uses the counter-hours calendar and the second uses the instance calendar
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/WorkingCalendarScopeResolutionTest.php::testTwoSchemasOnTwoCalendars (phpunit)

#### Scenario: nothing declared behaves as today

- **GIVEN** an instance where no schema and no unit names a calendar
- **WHEN** terms are computed
- **THEN** the instance calendar is used throughout, unchanged from before this change
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/WorkingCalendarScopeResolutionTest.php::testNothingDeclaredResolvesAsBefore (phpunit)

### Requirement: A person's working pattern is read from the app that owns it (REQ-WCA-006)

When a term is computed for a named person, the engine MAY consult that
person's working pattern from the app that owns working hours and
absences. OpenRegister SHALL NOT store a person's working hours or
absences. When no app answers, the resolved scope calendar SHALL decide,
and the diagnostic SHALL say which of the two applied.

#### Scenario: a part-time handler's term respects their pattern

- **GIVEN** an app answering with a person's working pattern
- **WHEN** a term is computed for that person
- **THEN** the pattern is applied and the diagnostic names it
- @e2e exclude {a working pattern answered by another app through a PHP provider interface, applied inside term computation with no screen; PHPUnit WorkingCalendarScopeResolutionTest::testAPartTimeHandlersTermRespectsTheirPattern}

#### Scenario: nothing answers, and the calendar decides

- **GIVEN** no app answering for that person
- **WHEN** the same term is computed
- **THEN** the scope calendar is applied and the diagnostic says so
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/WorkingCalendarScopeResolutionTest.php::testNothingAnswersAndTheCalendarDecides (phpunit)

### Requirement: A calendar declares blackout periods and its first week of the year (REQ-WCA-007)

A working calendar MAY declare blackout periods, each naming the kind of
work it refuses, and its first week of the year. A blackout SHALL refuse a
booking in that period without stopping a term from running, which is what
a closure day does. Week numbers the system reports SHALL follow the
declared first week.

#### Scenario: no hoorzitting in the stembusperiode

- **GIVEN** a blackout period refusing hearings
- **WHEN** a hearing is scheduled inside it
- **THEN** the booking is refused, naming the period
- @e2e exclude {the blackout refusal is raised by the calendar's bookability check that apps call in PHP, and no OpenRegister screen books a hearing; PHPUnit WorkingCalendarScopeResolutionTest::testABookingInABlackoutIsRefusedWhileTheTermRunsThroughIt and CalendarBlackoutsDirectTest::testRefusingIncludesBothEnds}

#### Scenario: a blackout does not stop the clock

- **GIVEN** the same blackout and a term running through it
- **WHEN** the term is computed
- **THEN** the days in the period count as they otherwise would
- @e2e exclude {calendar arithmetic of a term running through a blackout period, computed in the SLA calculator with no screen; PHPUnit WorkingCalendarScopeResolutionTest::testABookingInABlackoutIsRefusedWhileTheTermRunsThroughIt}

#### Scenario: week one is the organisation's week one

- **GIVEN** a declared first week of the year
- **WHEN** a week number is reported
- **THEN** it follows that declaration
- @e2e exclude no screen: week numbers are computed by the working calendar and the week facet; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\WorkingCalendarBlackoutsAndWeeksTest::testWeekNumbersFollowTheDeclaredFirstWeek and OCA\OpenRegister\Tests\Unit\Service\Object\FacetWeekNumberingTest::testSchemasNamingOneCalendarFollowIt

### Requirement: A calendar change re-projects the timers that depend on it

When a `working-calendar` object is updated, the system SHALL queue one
recompute job for that calendar version and SHALL NOT recompute inline. The
job SHALL examine every armed and suspended timer whose resolved calendar is
the changed one, recompute the fire moment from the stored anchor, budget,
consumed value and roll, and supersede each timer whose moment changed with
reason `calendar-changed` carrying the calendar's object version. Timers
whose moment did not change SHALL be left untouched.

#### Scenario: a new closure day moves the deadlines that cross it

- **GIVEN** three armed `businessDays` timers on `nl-national`, two of which span 2027-05-05 and one which ends before it
- **WHEN** an administrator adds 2027-05-05 as an exception
- **THEN** the two spanning timers are superseded by successors one working day later with reason `calendar-changed`, and the third is unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Timer\CalendarRecomputeTest::testANewClosureDayMovesOnlyTheDeadlinesThatCrossIt

#### Scenario: a timer that inherits the default calendar is included

- **GIVEN** an armed timer naming no calendar, whose organisation has no calendar of its own
- **WHEN** `nl-national` changes
- **THEN** the timer is examined and, when its moment changed, superseded
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/CalendarRecomputeTest.php::testATimerInheritingTheDefaultCalendarIsIncluded (phpunit)

### Requirement: The recompute is bounded and idempotent

The recompute job SHALL process timers in bounded batches with a resumable
cursor, SHALL log examined, moved and unchanged counts, and SHALL do nothing
when a job for the same calendar slug and object version already ran.

#### Scenario: the same version is not recomputed twice

- **GIVEN** a completed recompute for calendar `nl-national` at object version 7
- **WHEN** a second event for version 7 is processed
- **THEN** no timer is examined and the job logs the skip
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/CalendarRecomputeTest.php::testTheSameVersionIsNotRecomputedTwice (phpunit)

### Requirement: Fired rungs survive a calendar recompute

Escalation rungs already fired on a timer superseded by a calendar change
SHALL NOT be fired again by the successor unless the successor's moment puts
the rung back in the future.

#### Scenario: a 7-day warning already sent is not repeated

- **GIVEN** a timer whose `preBreach:7:calendarDays` rung fired, superseded by a calendar change that moves the deadline two days later
- **WHEN** the next sweep runs
- **THEN** the 7-day rung does not fire again and the 2-day rung fires on its new date
- @e2e exclude a timer sweep with no screen of its own; asserted by phpunit:Service\Flow\Timer\EscalationLadderServiceTest::testAMovedDeadlineDoesNotRepeatAFiredRungAndMovesTheNextOne
