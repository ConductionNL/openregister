## MODIFIED Requirements

### Requirement: A grouped section MUST be able to sum the counts that nested items carry
A grouped report section MUST accept `items` (a property holding a list of objects) or `entries` (a property holding a map of counts) and, with `metric: "sum"`, MUST sum the numbers those items or entries carry over all objects of the section, one row per group. The objects MUST be read with the caller's rights, and an item or entry without a number MUST add nothing. A section that combines `items` or `entries` with `currentValue` or `statusHistory` (its own or the template's `dataSource`'s) MUST be refused before anything is read.

#### Scenario: Nested sums with currentValue are refused
- **GIVEN** a grouped section with `items` or `entries` and `currentValue`
- **WHEN** the template runs
- **THEN** it MUST be refused before anything is read, with a message naming both options

#### Scenario: Nested sums over a status history are refused
- **GIVEN** a grouped section with `items` or `entries` and a `statusHistory`, on the section or on the template's `dataSource`
- **WHEN** the template runs
- **THEN** it MUST be refused before anything is read, with a message naming both options
