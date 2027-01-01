# audit-trail-immutable

## ADDED Requirements

### Requirement: The audit totals per register and schema are read through an index

The audit trail SHALL carry an index on (register, schema, size), so that the
totals of every register and schema (row count and summed size) are read from
the index alone, without visiting the rows.

#### Scenario: the dashboard reads its audit totals
- **GIVEN** an audit trail with 27,000 rows
- **WHEN** the totals per register and schema are read
- **THEN** the read SHALL be answered from the index
- @e2e exclude {an index has no screen; covered by Version1Date20261129070000Test and the live EXPLAIN in the PR}

#### Scenario: the upgrade runs twice
- **GIVEN** the index exists
- **WHEN** the migration runs again
- **THEN** nothing SHALL change
- @e2e exclude {covered by Version1Date20261129070000Test}
