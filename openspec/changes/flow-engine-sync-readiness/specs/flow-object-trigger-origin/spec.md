## ADDED Requirements

### Requirement: An object trigger can start a flow when a note is added (G-OR9)

The object trigger SHALL accept the event `object.noteAdded`, listed in the
event catalog. It SHALL fire when a note is saved on an object of the
trigger's register and schema, with the context `noteId`, `actorType`,
`actorId`, `visibility` and `message` (the note's text). A `visibility` filter (a list of `internal` and
`public`) SHALL narrow the trigger to notes of those visibilities; it SHALL be
refused on any other event.

The context SHALL carry `message` only for a public note without audience
groups. For a restricted note (internal, or limited to `audienceGroups`) the
context SHALL keep `noteId`, `actorType`, `actorId` and `visibility` and SHALL
NOT carry `message`: anyone who may read the flow's runs reads its context. A
flow that needs the text reads the note by `noteId` under its own `runAs`
identity, which applies the note's audience.

#### Scenario: A public note starts the outbound flow

- **GIVEN** a flow with an object trigger on `object.noteAdded` and `visibility: ["public"]`
- **WHEN** a public note is added to an object of its schema
- **THEN** a run is queued whose context names the note, its author, its visibility and its text
- **AND** an internal note on the same object queues no run
- @e2e exclude trigger firing has no UI of its own; covered by PHPUnit (FlowTriggerOriginTest)

#### Scenario: A restricted note's text stays out of the run context

- **GIVEN** a flow with an object trigger on `object.noteAdded` and `visibility: ["internal", "public"]`
- **WHEN** an internal note, or a note limited to `audienceGroups`, is added to an object of its schema
- **THEN** a run is queued whose context names the note, its author and its visibility
- **AND** the context holds no `message`
- @e2e exclude trigger firing has no UI of its own; asserted by phpunit:Service\Flow\FlowTriggerOriginTest::testARestrictedNotesTextStaysOutOfTheRunContext

### Requirement: An object trigger ignores the writes of named flows (G-OR10)

Every object event a flow run causes SHALL carry, in its firing context, the
writing run (`writtenByRun`) and that run's flow (`writtenByFlow`), read from
the run attribution that also stamps the audit trail. A change made outside a
run SHALL carry neither.

An object trigger MAY name `ignoreWritesFrom`, a non-empty list of flow ids.
A change whose `writtenByFlow` is in that list SHALL NOT start the flow. The
list SHALL combine with every other filter of the trigger.

#### Scenario: Two flows syncing in opposite directions do not echo

- **GIVEN** an outbound flow triggered on `object.updated` with `ignoreWritesFrom: [<inbound flow id>]`
- **WHEN** a run of the inbound flow updates the object
- **THEN** the outbound flow does not start
- **AND** when a person updates the same object the outbound flow starts
- @e2e exclude trigger firing has no UI of its own; covered by PHPUnit (FlowTriggerOriginTest)

#### Scenario: A run that cannot be read does not suppress anything

- **WHEN** the writing run's record cannot be read
- **THEN** the context names the run only and the trigger fires as for any other change
- @e2e exclude trigger firing has no UI of its own; covered by PHPUnit (FlowTriggerOriginTest)
