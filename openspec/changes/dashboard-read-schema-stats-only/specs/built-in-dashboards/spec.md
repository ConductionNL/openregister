# built-in-dashboards

## ADDED Requirements

### Requirement: The dashboard read can carry schema ids with their statistics only

`GET /api/dashboard` with `_schemas=stats` SHALL answer the same entries as without
it, except that each schema in a register entry's `schemas` SHALL be only its `id`
and its `stats`, in the same order. Without the parameter the answer SHALL be
unchanged. The dashboard store SHALL read `_schemas=stats` and put back each schema
from the schema list with its `stats`; when a register lists a schema the list does
not hold, or a read fails, it SHALL read the full answer.

#### Scenario: a fleet install
- **GIVEN** 32 registers listing 405 schema entries
- **WHEN** the dashboard store loads its registers
- **THEN** the answer SHALL carry each schema as `{ id, stats }`
- **AND** the store SHALL hold the same registers and schemas as the full answer gave
- @e2e exclude {the store state has no screen of its own; covered by dashboardSchemaJoin.spec.js and the live comparison}

#### Scenario: a schema the reader's list does not show
- **GIVEN** a register lists a schema id that the schema list does not hold
- **WHEN** the dashboard store loads its registers
- **THEN** it SHALL read the full answer and hold it as before
- @e2e exclude {covered by dashboardSchemaJoin.spec.js}
