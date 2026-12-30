## ADDED Requirements

### Requirement: A lifecycle transition MAY fire when a named date property passes

A transition declared in `x-openregister-lifecycle.transitions` MAY carry `firesAt`, the name
of a `date` or `date-time` property of the schema. While an object is in one of the
transition's `from` states with that property set, OpenRegister SHALL keep one armed `expiry`
business timer for it whose moment is the property's value. When the timer fires, the
transition SHALL run as a named transition on the system path, with the system as actor, so
its guards, `actions[]` and notifications run as for any other transition.

A transition WITHOUT `firesAt` SHALL behave exactly as before. Schema save SHALL refuse a
`firesAt` naming an unknown property or a property that is not a date, and `firesAt` together
with `autoWhen` on one transition, and `firesAt` on a graph block.

#### Scenario: a firesAt that names no date refuses the save

- **GIVEN** a transition whose `firesAt` names an undeclared property, or a property that is not a `date` or `date-time` string
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with an error naming the transition and the property
- @e2e exclude covered by tests/Unit/Service/Lifecycle/LifecycleFiresAtValidationTest.php (phpunit)

#### Scenario: a transition fires when its date passes

- **GIVEN** a schema whose transition `close-booking` declares `from: ["booking-open"]`, `to: "booking-closed"` and `firesAt: "bookingClosesAt"`
- **AND** an object in state `booking-open` whose `bookingClosesAt` has passed
- **WHEN** the timer sweep runs
- **THEN** the object MUST be in state `booking-closed`
- **AND** the audit trail MUST record the transition with the system as actor
- **AND** the transition's guards and notifications MUST have run
- @e2e exclude no screen: the move is made by the timer sweep; asserted by phpunit tests/Unit/Service/Lifecycle/LifecycleScheduleReconcilerTest.php, tests/Unit/Service/Flow/Timer/LifecycleTimerOutcomeTest.php and FlowTimerServiceTest::testAnExpiredLifecycleTimerMovesItsObjectAndNotATask

#### Scenario: a date still in the future leaves the object alone

- **GIVEN** the same object with `bookingClosesAt` in the future
- **WHEN** the timer sweep runs
- **THEN** the object MUST stay in `booking-open`
- @e2e exclude no screen; asserted by FlowTimerServiceTest::testAnExpiredLifecycleTimerMovesItsObjectAndNotATask (phpunit)

#### Scenario: a moved date re-arms the timer

- **GIVEN** an object in `booking-open` with an armed timer for `bookingClosesAt`
- **WHEN** the object is saved with a later `bookingClosesAt`
- **THEN** the prior timer MUST be superseded and a successor MUST carry the new moment
- @e2e exclude no screen; asserted by LifecycleScheduleReconcilerTest::testAMovedDateSupersedesTheTimer (phpunit)

#### Scenario: leaving the state cancels the timer

- **GIVEN** an object in `booking-open` with an armed timer
- **WHEN** the object is moved to another state before the date passes
- **THEN** the timer MUST be cancelled with a reason and MUST NOT fire
- @e2e exclude no screen; asserted by LifecycleScheduleReconcilerTest::testAnObjectNoLongerScheduledCancelsItsTimer (phpunit)

#### Scenario: A date fires at the start of the next day in the instance time zone

- **GIVEN** an instance whose configured default time zone is Europe/Amsterdam, and an object with `bookingClosesOn: 2027-03-15` (format `date`) saved in a `firesAt` source state
- **WHEN** its lifecycle timer is armed
- **THEN** it fires at 2027-03-16T00:00 Europe/Amsterdam
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Lifecycle\LifecycleScheduleReconcilerTest::testADateFiresAtTheStartOfTheNextDayInTheInstanceTimeZone

#### Scenario: A DST change between anchor and moment does not move the fire time

- **GIVEN** a `date-time` moment the day after a DST change
- **WHEN** the timer is armed
- **THEN** its anchor plus one calendar day equals the moment, so the fire time is the moment and a save without a change keeps the timer
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Lifecycle\LifecycleScheduleTimersTest::testTheAnchorPlusOneCalendarDayIsTheMomentAcrossADstChange

#### Scenario: A deleted object's lifecycle timer is cancelled

- **GIVEN** an object with an armed `firesAt` lifecycle timer
- **WHEN** the object is deleted
- **THEN** its lifecycle timers are cancelled, and no refused transition is logged when the moment passes
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Listener\LifecycleScheduleListenerTest::testADeletedObjectHasItsLifecycleTimersCancelled
