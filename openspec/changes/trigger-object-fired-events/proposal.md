# Proposal: an object trigger accepts every object event the engine fires

## Why
`FlowTriggerListener` fires `object.locked`, `object.unlocked` and `object.reverted`, and the event catalogue (`GET /api/flow/event-catalog`, which fills the trigger's event picker) lists them. But `TriggerObjectNode::EVENTS`, which `validateConfig` checks, did not, so a flow that picked one of them from the catalogue was refused with "Unknown trigger event". Finding 36 of the integrations-as-flow-configuration programme (lane iafc-or-hygiene, Group B).

## What changes
- `TriggerObjectNode::EVENTS` adds `object.locked`, `object.unlocked` and `object.reverted`.
- A unit test reads `FlowTriggerListener`'s event map and requires that every event it fires passes validation, so the two lists cannot drift apart again.

## Impact
`lib/Service/Flow/Nodes/TriggerObjectNode.php`, the TriggerNodes golden. No API or schema change.
