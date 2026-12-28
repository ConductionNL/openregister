# flow-native-store Specification (delta)

## RENAMED Requirements

- FROM: `### Requirement: OpenRegister resolves flows stored as its own objects (REQ-NS-001)`
- TO: `### Requirement: OpenRegister resolves flows stored in its own flow table (REQ-NS-001)`

## MODIFIED Requirements

### Requirement: OpenRegister resolves flows stored in its own flow table (REQ-NS-001)

`FlowLocator` SHALL resolve a flow by its uuid from the flow table (the rows
described in `flow-storage`), not from a configurable register and schema, and
no `RegisterFlowResolversEvent` is involved. It SHALL return the flow's
document (`id`, `name`, `nodes`, `edges`, `limits`, `executionMode`, `owner`,
`organisation`), load a run's subject, and list the enabled flows wired to a
fired event. An id that is not a stored flow SHALL resolve to null rather than
error, and an event with no wired flow SHALL list nothing.

#### Scenario: A stored flow resolves

- **GIVEN** a flow row in the flow table
- **WHEN** its uuid is resolved with `resolveFlow()`
- **THEN** its flow document is returned, with its nodes, edges and limits

#### Scenario: An id that is not a stored flow

- **GIVEN** a uuid that no flow row carries (for example the uuid of an ordinary object)
- **WHEN** it is resolved with `resolveFlow()`
- **THEN** the resolver returns null and raises no error

#### Scenario: No flow row, no triggers

- **GIVEN** no flow is wired to an event
- **WHEN** flows for that event are listed
- **THEN** the result is empty and no error is raised
