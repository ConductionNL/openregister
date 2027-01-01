# built-in-dashboards

## ADDED Requirements

### Requirement: The dashboard's Objects by Schema table gets its rows in batches

The OpenRegister dashboard SHALL give its Objects by Schema table the first 24 rows when
the chart data arrives and the remaining rows in batches of 24 when the browser is idle,
until the table holds every row in the chart data's order. When the chart data changes,
the table SHALL keep at least the rows it showed. Leaving the page SHALL stop the batches.

#### Scenario: a fleet install with 378 schemas in the chart
- **GIVEN** the objects-by-schema chart data holds 378 entries
- **WHEN** an administrator opens the dashboard
- **THEN** the table SHALL show 24 rows with the answer
- **AND** it SHALL hold all 378 rows after the idle-time batches
- @e2e exclude {batching is a timing property; covered by DashboardIndex.methods.spec.js and the live long-task measurement}
