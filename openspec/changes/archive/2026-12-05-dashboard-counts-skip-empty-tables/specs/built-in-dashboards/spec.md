# built-in-dashboards

## ADDED Requirements

### Requirement: A dashboard table without rows is counted without its filters

Before counting the tables of a totals or chart walk with their filters, the
dashboard SHALL count the rows of the tables the database catalogue estimates at
no rows (all of them when there is no estimate) without filters, in one statement
per 100 tables. A table without any row SHALL count 0 without a filtered count. Every other table SHALL be counted
as before. When that statement fails, every table SHALL be counted as before.
The answers SHALL be the same as before.

#### Scenario: a fleet install with many empty tables
- **GIVEN** 383 register/schema tables of which 310 hold no row
- **WHEN** an administrator reads `GET /api/dashboard?_totals=1` or `GET /api/dashboard/panels`
- **THEN** filtered count queries SHALL be built only for the 73 tables with rows
- **AND** every total and chart figure SHALL equal the per-table filtered counts
- @e2e exclude {query building has no screen; covered by MagicStatisticsHandlerEmptyTablesTest and the live byte comparison}

#### Scenario: the probe fails
- **GIVEN** the unfiltered count statement fails
- **WHEN** the walk counts its tables
- **THEN** every table SHALL be counted with its filters, as before
- @e2e exclude {covered by EmptyTablesTest and MagicStatisticsHandlerEmptyTablesTest}
