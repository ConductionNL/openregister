# built-in-dashboards

## ADDED Requirements

### Requirement: The orphaned-items walk reads the registers' schemas in one query

Before the Orphaned Items walk finds each register's linked schemas, the
dashboard SHALL load all of them (each numeric id once) in one query, whatever
register or schema the answer is scoped to. When that read fails each schema
SHALL be read on its own, as before. The answers SHALL be the same as before.

#### Scenario: a register-scoped totals read on a fleet install
- **GIVEN** 31 registers linking 386 schemas
- **WHEN** an administrator reads `GET /api/dashboard?_totals=1&registerId=28`
- **THEN** the linked schemas SHALL be read in one query, not one per schema
- @e2e exclude {query count has no screen; covered by DashboardServiceOrphanWalkPreloadTest and the live comparison}
