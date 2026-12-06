# Lifecycle edges carry a transition's inputs

## Why

A transition accepts a payload only for the fields its `inputs` declare; a
transition without `inputs` refuses any payload. In the `edges` mode an edge is
built from `id`, `from`, `to`, `label`, `authorization`, `requires` and
`actions` only, so an edge can never declare `inputs`, and every move made with
data is refused.

dossiq needs that data when a case's status moves on its case type's edges
(dossiq change `case-status-on-the-openregister-edges-lifecycle`, tasks 2.3 and
4.2): the chosen result type of a closing move, and the comment a person writes
with a move. Its published templates are immutable, so the inputs must also be
declarable once, in `edges.defaults`.

## What changes

- `inputs` becomes an edge key: `keys.inputs` names it inside an edge, and an
  edge that sets it gets exactly that list.
- `edges.defaults.inputs` fills `inputs` for every edge that does not set it.
- The schema-save check reports `edges.defaults.inputs` that is not a list as
  `lifecycle-edges-malformed`, advisory like the other `lifecycle-edges-*` codes.

## What does not change

How `inputs` are read, published and enforced is the static mode's, unchanged.
A block without `inputs` resolves exactly as before.

## Impact

`LifecycleEdgesValidator::EDGE_KEYS`, `LifecycleEdgesOptionsCheck`, their unit
tests, `TransitionEngineEdgesTest`, and the edges table in
`docs/features/workflow-automation.md`.
