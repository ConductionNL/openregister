## ADDED Requirements

### Requirement: A finished run keeps a bounded sample of its place items

When a run reaches a terminal status (completed, stopped, dead letter, failed), the system MUST store at most five items per place in its `placeItems`, the first ones, in the same `place => items` shape. A run that is not terminal MUST keep every item, because it resumes from them. A run whose places already hold five items or fewer MUST NOT be rewritten.

#### Scenario: A large finished run is cut to the sample
- GIVEN a run with 10,000 items on each of two places
- WHEN it is persisted with status `completed`
- THEN each place holds its first five items
- AND the place names are unchanged

#### Scenario: A suspended run keeps every item
- GIVEN a run with 20 items on a place
- WHEN it is persisted with status `suspended`
- THEN the place still holds all 20 items

#### Scenario: An old row still reads
- GIVEN a finished run stored before this change, with a keyed list or a scalar on a place
- WHEN it is persisted again
- THEN it is sampled without an error
