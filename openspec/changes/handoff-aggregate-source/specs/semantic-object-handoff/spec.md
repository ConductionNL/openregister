## ADDED Requirements

### Requirement: A handoff can deliver an aggregate of objects as one payload

A handoff entry MAY declare an `aggregate` block with a `select` map (property to value), a non-empty `groupBy` list of source-schema properties and an optional `statusField`. The engine SHALL select the member objects whose properties equal every `select` value, split them into groups by their `groupBy` values, and deliver each group as one payload holding all its members mapped with the entry's `mapping`. Each payload SHALL carry an `idempotencyKey` derived from the handoff id and the sorted member ids. When `statusField` is set, every member SHALL get its delivery status (`pending`, `synced` or `failed`) written back. An entry without `aggregate` SHALL behave as a single-object handoff does today.

#### Scenario: An aggregate is delivered as one payload

- **GIVEN** a handoff declared with an aggregate source selecting approved, un-billed time entries and grouping by client and period
- **WHEN** the handoff runs
- **THEN** each group SHALL be delivered as one payload holding all its member objects
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Handoff\HandoffAggregateGrouperTest::testEachGroupHoldsAllItsMembers

#### Scenario: A repeated delivery is idempotent

- **GIVEN** a group that was delivered before with the same members
- **WHEN** the handoff runs again
- **THEN** the payload SHALL carry the same idempotency key, derived from the sorted member ids
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Handoff\HandoffAggregateGrouperTest::testTheSameMembersGiveTheSameKeyInAnyOrder

#### Scenario: The delivery status is written back per member

- **GIVEN** a delivered group
- **WHEN** the receiver accepts or refuses it
- **THEN** every member object SHALL get its delivery status (`pending`, `synced` or `failed`) written back
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Handoff\HandoffAggregateStatusTest::testEveryMemberGetsTheOutcome

#### Scenario: Single-object handoffs are unchanged

- **GIVEN** a handoff declared with a single source object (`HandoffSourceRef`)
- **WHEN** it runs
- **THEN** it SHALL behave as it does today
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Handoff\HandoffAggregateTest::testAnEntryWithoutAggregateIsSingleObject
