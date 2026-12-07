# Delta: object-lifecycle

## ADDED Requirements

### Requirement: Edges mode publishes a refused move as blocked

In the `edges` mode the available actions MUST ask each listed edge's `requires`
guard for the reader. An edge the guard refuses MUST be listed with
`blocked: true` and, when the guard gives one, its message as `description`. An
edge whose guard allows, or that names no guard, MUST be listed as before. A
guard that cannot be resolved or throws MUST leave the edge as listed and be
logged; taking the move is still checked on the save path.

#### Scenario: a refused edge is listed blocked with the reason

- GIVEN an object in the edges mode whose edge out of its state names a guard
- AND the guard refuses the reader with "This case is handled elsewhere."
- WHEN the reader asks for the object's available actions
- THEN the edge is listed with `blocked: true`
- AND its `description` is "This case is handled elsewhere."

#### Scenario: an allowed edge is listed as before

- GIVEN the same object and a guard that allows the reader
- WHEN the reader asks for the available actions
- THEN the edge is listed without `blocked`

#### Scenario: a broken guard does not hide or block the edge

- GIVEN an edge whose guard cannot be resolved
- WHEN the reader asks for the available actions
- THEN the edge is listed as before and a warning is logged
