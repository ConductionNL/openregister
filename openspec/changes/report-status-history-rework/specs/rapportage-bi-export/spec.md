## ADDED Requirements

### Requirement: A status history section may count only rework

A status history transition MUST be flagged as rework when the object moves into a status it was in before. A section with `rework: true` MUST keep only those transitions.

#### Scenario: A move back is rework
- GIVEN a case that moves A, B, A
- WHEN its transitions are read
- THEN the move B to A is rework and the move A to B is not

#### Scenario: Rework per status
- GIVEN status history rows for several cases
- WHEN a section grouped by `to` asks for `rework: true`
- THEN each status gets the number of times a case came back into it

#### Scenario: A case that never returns
- GIVEN a case that never returns to a status
- WHEN its transitions are read
- THEN none of them is rework
