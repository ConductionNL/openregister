## ADDED Requirements

### Requirement: Edges mode may name the value an empty match stands for

An `edges` block MAY name `matchIfEmpty`, a map of definition property to a
constant. When an object's value for a `match` pair is empty, the definition
MUST be matched on that constant instead; a non-empty object value MUST be
matched as it is. Without `matchIfEmpty` an empty object value MUST keep
matching only an empty or absent definition property. Schema validation MUST
report a `matchIfEmpty` that is not a map of scalars as
`lifecycle-edges-malformed`, advisory like the other `lifecycle-edges-*` codes.

#### Scenario: an object without a route uses the default route's definition

- GIVEN `match` pairs the definition's `variant` with the object's `variant`
- AND `matchIfEmpty` names `variant: standaard`
- AND one active definition with `variant: standaard`
- WHEN an object without a variant asks for its edges
- THEN it gets the edges of that definition

#### Scenario: a set value is matched as it is

- GIVEN the same block
- WHEN an object with `variant: spoed` asks for its edges
- THEN it gets the edges of the `spoed` definition

#### Scenario: a malformed value is reported

- GIVEN a schema whose `edges.matchIfEmpty` is a list
- WHEN the schema is saved
- THEN the validator reports `lifecycle-edges-malformed`
