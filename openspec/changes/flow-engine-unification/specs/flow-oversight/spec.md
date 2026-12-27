# flow-oversight

## ADDED Requirements

### Requirement: Per-hop auditing is engine-wide and optional

The engine SHALL be able to write an audit-trail entry for every node
execution, for **every** node type rather than only for nodes that run agents.
It SHALL be configurable by an administrator app setting and overridable per
flow, and SHALL default to **off** at the instance level, because one entry per
node per run is write volume that most flows do not need — the run step rows
already carry the operational history.

#### Scenario: Auditing covers node types that are not agent steps
- **WHEN** a flow with auditing enabled runs a graph of object-write and routing nodes
- **THEN** an audit-trail entry is written for each of those hops, not only for agent hops.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testTheRowSaysWhatRanInIdentifiersAndCounts (phpunit; a hop of the non-agent node type core.email is audited with its node type, status and counts)

#### Scenario: Auditing is off unless asked for
- **WHEN** a flow is created on an instance where the administrator has not enabled hop auditing
- **THEN** its runs write no per-hop audit-trail entries, while still recording their step rows.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testAnUnsetFlowOnAnInstanceWithAuditingOffWritesNoRow (phpunit; an unset flow on an instance with auditing off writes no row; the step rows are written by FlowStepHistory, which the audit never gates)

#### Scenario: A flow opts in against the instance default
- **WHEN** a flow sets its own audit flag to true on an instance whose default is off
- **THEN** that flow's hops are audit-trailed and other flows' hops are not.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testAFlowThatOptsInIsAuditedAndAnotherFlowIsNot (phpunit)

#### Scenario: A flow opts out against the instance default
- **WHEN** a flow sets its own audit flag to false on an instance whose default is on
- **THEN** that flow's hops are not audit-trailed.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testAFlowThatOptsOutBeatsAnInstanceDefaultThatIsOn (phpunit)

#### Scenario: Both step-row paths audit a hop once
- **WHEN** a hop's step row is written, after a walk or inside a firing's commit
- **THEN** exactly one audit-trail entry with action `flow.hop` names the same run, node and sequence as the step row, and a firing that rolled back leaves no entry.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testTheStepHistoryAuditsEachHopItRecordsAndNoOther (phpunit; one audit row per recorded step with the step's own sequence, none for an entry the commit path already recorded)

#### Scenario: A hop entry holds no run values
- **WHEN** a step fails with an error message, or carries items
- **THEN** its audit-trail entry holds identifiers, counts and the fact of the failure, and the message and the items stay on the step row.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testAStepErrorIsMarkedButItsTextStaysOffTheTrail and tests/Unit/Service/Flow/FlowHopAuditTest.php::testTheRowSaysWhatRanInIdentifiersAndCounts (phpunit; the failure is a flag, the error text and the items stay off the row, the changed payload is exactly identifiers and counts)

#### Scenario: A hop entry is not object history
- **WHEN** a run has a subject object and auditing on
- **THEN** the hop entry names the subject in `changed`, is not filed under that object's `object_uuid`, and does not appear in the run's list of written objects.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testTheRowIsNotFiledUnderTheSubject (phpunit; the row has no object_uuid and no object, and names the subject in changed)

#### Scenario: An audit failure does not fail the hop
- **WHEN** a hop entry cannot be written
- **THEN** the run continues and the failure is logged at error level.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowHopAuditTest.php::testAFailedWriteIsLoggedAndDoesNotThrow (phpunit; a failing write does not throw and logs exactly one error)

### Requirement: The oversight gate is engine-wide and always on

The engine SHALL consult a set of registered oversight checks before each hop
of every flow. No flow, run context or instance setting SHALL switch the gate
off, because it is the mechanism that stops a running flow: a kill switch with
an exemption is a kill switch with a way past it.

#### Scenario: The kill switch stops a running flow
- **WHEN** the kill switch is thrown while a multi-node flow is mid-walk
- **THEN** the next hop does not execute, the run is recorded as stopped with the vetoing check named, and the hops already completed keep their recorded results.
- @e2e exclude {engine behaviour at run time, no screen of its own; asserted by phpunit:Service\Flow\FlowEngineOversightTest::testAKillSwitchThrownMidWalkStopsTheNextHopAndKeepsTheFirst}

#### Scenario: A caller cannot exempt a run
- **WHEN** a run is started with a context that claims oversight is off
- **THEN** its hops are gated like any other run's, and a veto stops it.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowEngineOversightTest.php::testAnOptOutInTheContextDoesNotOpenTheGate (phpunit; a context claiming oversight is off still stops at the veto)

### Requirement: Oversight checks are contributed, not hardcoded

An app SHALL be able to register an oversight check through a registration
event, the same way it contributes node types. The engine SHALL NOT hardcode any
app-specific check. A check SHALL be able to veto a hop with a reason, and any
veto SHALL stop the run rather than skipping the hop.

#### Scenario: An app contributes a budget check
- **WHEN** an app registers an oversight check that vetoes once a spend budget is exhausted, and a flow reaches that state mid-walk
- **THEN** the run stops at that hop with the check's reason recorded, without the engine containing any knowledge of budgets.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowOversightRegistryTest.php::testTheRegistryCollectsContributedChecksBeforeAnswering and tests/Unit/Service/Flow/FlowEngineOversightTest.php::testAVetoStopsTheRunRatherThanSkippingTheHop (phpunit; a check contributed through the registration event vetoes, and the run stops naming that check, with no budget knowledge in the engine)

#### Scenario: A veto stops rather than skips
- **WHEN** a registered check vetoes a hop
- **THEN** the run terminates at that point and the remaining nodes are not executed, so a vetoed hop can never be mistaken for a completed walk.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowEngineOversightTest.php::testAVetoStopsTheRunRatherThanSkippingTheHop (phpunit; status stopped, one log entry, the check named)

#### Scenario: A failing check does not silently open the gate
- **WHEN** a registered oversight check itself throws
- **THEN** the hop is refused and the run stops, rather than the failure being treated as an absence of objection.
- @e2e exclude covered by tests/Unit/Service/Flow/FlowOversightRegistryTest.php::testAThrowingCheckRefusesRatherThanFailingOpen (phpunit; a throwing check is a refusal naming the check) and tests/Unit/Service/Flow/FlowEngineOversightTest.php::testAVetoStopsTheRunRatherThanSkippingTheHop (phpunit; a refusal stops the run)
