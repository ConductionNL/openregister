# runtime-schema-api

## ADDED Requirements

### Requirement: The schema bulk read reuses the hydrated entity of an unchanged row

When the host has a local memory cache, the bulk schema read SHALL keep each
schema entity it hydrates, keyed on the schema's id, its `updated` stamp and the
shape of the Schema entity class. It SHALL answer a later bulk read of the same
id and stamp with a fresh copy of that entity instead of hydrating the row
again. A changed stamp, a changed entity class or a mutation through the mapper
SHALL never be answered from an older entity. The schemas answered SHALL be the
same as before.

#### Scenario: the dashboard on a fleet install
- **GIVEN** 529 schemas whose rows have not changed since the last request
- **WHEN** the dashboard reads them in bulk
- **THEN** no schema SHALL be hydrated from its row
- **AND** the answer SHALL equal the answer built from hydrated rows
- @e2e exclude {hydration has no screen; covered by SchemaRowCacheTest, SchemaMapperScopedRowCacheTest and the live byte comparison}

#### Scenario: a schema is changed
- **GIVEN** a cached entity of a schema
- **WHEN** the schema is updated through the mapper
- **THEN** the next bulk read SHALL hydrate the new row
- @e2e exclude {covered by SchemaRowCacheTest}
