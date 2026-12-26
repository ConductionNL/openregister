## ADDED Requirements

### Requirement: A grouped report section MAY group by two fields

A grouped section of a report template MAY name a second field, `columnBy`, next to `groupBy`. The engine stays generic: any two fields of the section's schema.

#### Scenario: Two grouping fields give one result per pair

- GIVEN objects with `type` and `month`
- WHEN a grouped section sets `groupBy` to `type` and `columnBy` to `month`
- THEN the section returns one cell per (type, month) pair with the section's metric, plus a row total per type and a column total per month

#### Scenario: One grouping field behaves as before

- GIVEN a grouped section without `columnBy`
- WHEN it runs
- THEN its result equals the result before this change and carries no `pivot`
