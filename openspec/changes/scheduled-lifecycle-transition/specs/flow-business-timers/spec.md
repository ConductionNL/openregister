## MODIFIED Requirements

### Requirement: A deadline declares its legal effect, and only a legal one enforces

The system SHALL record, per timer, which kind of deadline it is:

- `none` — an internal or planned date;
- `servicenorm` — a service standard the organisation set itself;
- `wettelijk` — a term with legal effect.

These SHALL be able to coexist on one subject with DIFFERENT moments, because
they routinely do: the service standard is escalated on, the legal term is
alarmed on, and the planned date is neither.

An enforcing outcome — one that transitions the subject — SHALL be permitted
ONLY on a timer whose legal effect is `wettelijk`, or on a timer that
OpenRegister armed from a schema's lifecycle declaration (origin `lifecycle`,
see object-lifecycle "A lifecycle transition MAY fire when a named date
property passes"). Only OpenRegister itself sets that origin; an arm request
from the API or a flow cannot. Any other `servicenorm` or `none` timer SHALL be
advisory regardless of configuration, and an attempt to give one an enforcing
outcome SHALL be refused at arm time.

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

#### Scenario: A lifecycle-declared timer enforces without legal effect

- **GIVEN** an `expiry` timer with legal effect `none`, origin `lifecycle` and outcome `transition:close-booking`
- **WHEN** it is armed by OpenRegister's lifecycle reconciler
- **THEN** arming MUST succeed
- **AND** the same configuration armed through the API without that origin MUST be refused
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/FlowTimerFactoryTest.php::testALifecycleArmedExpiryTimerEnforcesATransitionWithoutLegalEffect and ::testTheSameTimerArmedByAPersonIsRefused (phpunit)

#### Scenario: An expired lifecycle timer moves its object

- **GIVEN** an armed lifecycle timer on an `object` subject with outcome `transition:close-booking`
- **WHEN** the sweep fires it
- **THEN** the named transition MUST run through the transition engine on the system path
- **AND** when the object has meanwhile left the transition's `from` states, the object MUST NOT move and the refusal MUST be logged
- @e2e exclude covered by tests/Unit/Service/Flow/Timer/LifecycleTimerOutcomeTest.php and FlowTimerServiceTest::testAnExpiredLifecycleTimerMovesItsObjectAndNotATask (phpunit)
