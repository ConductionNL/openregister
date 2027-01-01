## ADDED Requirements

### Requirement: An edge may declare the inputs its move accepts

In the `edges` mode `inputs` MUST be an edge key like `label` or `requires`:
`keys.inputs` MAY rename it inside an edge, an edge that sets it MUST get exactly
that list, and `edges.defaults.inputs` MUST fill it for every edge that does not
set it. The resolved inputs MUST be read, published and enforced as a static
transition's `inputs` are. Schema validation MUST report `edges.defaults.inputs`
that is not a list as `lifecycle-edges-malformed`, advisory like the other
`lifecycle-edges-*` codes.

#### Scenario: a default input on every edge

- GIVEN `edges.defaults.inputs` declares an optional `comment`
- AND a definition whose edges declare no inputs
- WHEN the available actions are read
- THEN every edge publishes the `comment` input
- AND a move along an edge that carries a `comment` is accepted

#### Scenario: an edge's own inputs win

- GIVEN `edges.defaults.inputs` declares `comment`
- AND an edge that declares a required `reason`
- WHEN that edge's available action is read
- THEN it publishes `reason` and not `comment`

#### Scenario: defaults inputs that are not a list are reported

- GIVEN a schema whose `edges.defaults.inputs` is a map
- WHEN the schema is saved
- THEN the validator reports `lifecycle-edges-malformed` naming `inputs`
