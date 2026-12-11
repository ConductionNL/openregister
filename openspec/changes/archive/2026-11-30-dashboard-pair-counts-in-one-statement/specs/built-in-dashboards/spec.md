# built-in-dashboards

## ADDED Requirements

### Requirement: The dashboard walks count their tables in a few statements

The totals walk and the object chart walk SHALL count the register/schema tables
they walk with one statement per 100 tables, each table's count being the same
query as its own count (filters, RBAC and multi-tenancy included). A table whose
count cannot be combined, or whose statement fails, SHALL be counted on its own
with the failure handling of before. The answers SHALL be the same as before.

#### Scenario: a fleet install
- **GIVEN** 573 register/schema tables
- **WHEN** an administrator reads `GET /api/dashboard` or `GET /api/dashboard/panels`
- **THEN** the tables SHALL be counted in 6 statements, not 573
- **AND** every total, register, schema and chart figure SHALL equal the per-table counts
- @e2e exclude {statement count has no screen; covered by UnionCountsTest, MagicStatisticsHandlerBatchedCountsTest and the live byte comparison}

#### Scenario: a statement that fails
- **GIVEN** a chunk whose combined statement fails
- **WHEN** the walk counts it
- **THEN** each table of that chunk SHALL be counted on its own
- @e2e exclude {covered by UnionCountsTest and MagicStatisticsHandlerBatchedCountsTest}
