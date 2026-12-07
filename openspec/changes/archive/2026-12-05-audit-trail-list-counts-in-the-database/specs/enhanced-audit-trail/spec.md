# enhanced-audit-trail

## ADDED Requirements

### Requirement: The audit-trail list counts its total without reading the rows

The total of `GET /api/audit-trails` (without a cursor) SHALL be counted by the
database with the same filters as the listed page, without reading or hydrating
the matching rows. The total SHALL equal the number of rows the unbounded list
with those filters returns.

#### Scenario: a long trail
- **GIVEN** an audit trail of 4,028 rows
- **WHEN** an administrator reads `GET /api/audit-trails?_limit=50`
- **THEN** the answer SHALL hold 50 rows and `total` 4,028 (for the category asked)
- **AND** no more than the 50 listed rows SHALL be read from the database
- @e2e exclude {rows read have no screen; covered by AuditTrailCountTrailTest and the live comparison}
