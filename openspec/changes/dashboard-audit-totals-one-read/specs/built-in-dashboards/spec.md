# built-in-dashboards

## ADDED Requirements

### Requirement: The dashboard answer reads its audit totals in one grouped query

`GET /api/dashboard` SHALL read the audit trail totals of every stored
register/schema pair in one grouped query and answer from it the instance
totals, each register's and each pair's totals, and the orphaned totals. A row
SHALL count as orphaned unless both its stored register and schema equal the ids
of a register/schema combination that exists. When that read fails the answer
SHALL fall back to counting per register and per scope. The answer SHALL be the
same as before.

#### Scenario: a fleet install with orphaned audit rows
- **GIVEN** audit rows for valid pairs, for a schema outside its register, for an unknown register and without a register or schema
- **WHEN** an administrator reads `GET /api/dashboard`
- **THEN** the audit trail SHALL be read with one grouped query and no per-scope count
- **AND** the totals, register, pair and orphaned audit figures SHALL equal those of the per-scope counts
- @e2e exclude {query count has no screen of its own; covered by DashboardServiceAuditPairTotalsTest and the live byte comparison}

#### Scenario: the grouped read is not available
- **GIVEN** the every-pair read fails
- **WHEN** an administrator reads `GET /api/dashboard`
- **THEN** each register's totals SHALL come from the grouped read per register, and the instance totals and orphans from their own counts
- @e2e exclude {covered by DashboardServiceAuditPairTotalsTest}
