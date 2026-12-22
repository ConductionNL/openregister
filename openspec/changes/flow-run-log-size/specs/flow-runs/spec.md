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

### Requirement: A run read serves its items as a count and a bounded sample

`GET /api/flow-runs/{uuid}` MUST serve the run's `items` as its first five items, with `itemCount` holding the exact number and `itemsTruncated` true when items were left out, and each place in `placeItems` cut to its first five. `?items=full` MUST serve every item. The stored run MUST NOT change.

#### Scenario: A large run is read
- GIVEN a run with 10,000 items
- WHEN it is read without `items=full`
- THEN `items` holds the first five, `itemCount` is 10,000 and `itemsTruncated` is true

#### Scenario: A full read on demand
- GIVEN the same run
- WHEN it is read with `items=full`
- THEN `items` holds all 10,000
