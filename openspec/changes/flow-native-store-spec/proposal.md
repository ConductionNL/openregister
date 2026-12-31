# Flow native store spec describes the table-backed flow store

## Why
`openspec/specs/flow-native-store/spec.md` still describes flows as OpenRegister
objects in a configurable `flow_register` / `flow_schema`, resolved through
`RegisterFlowResolversEvent`. Flows are rows in their own table, read by
`FlowLocator`, and no code fires that event. One scenario (an object without
nodes or edges resolves to null) cannot arise any more, so it cannot be tested.

## What changes
- REQ-NS-001 is restated: `FlowLocator::resolveFlow()` reads the flow table by
  uuid and answers null for an id that is not a stored flow.
- The stale "non-flow object" scenario is replaced by "An id that is not a stored flow".
- The "no flow store" scenario is restated for the table: no flow row, no triggers.

## Out of scope
The flow-authoring UI and the storage requirements in `flow-storage`.
