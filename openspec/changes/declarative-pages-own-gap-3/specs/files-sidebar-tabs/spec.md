## MODIFIED Requirements

### Requirement: Register selection cascade resets dependent schema state

Filter sidebars that expose a register picker (currently `DashboardSideBar`, through `StatisticsScopeFilter` and the `dashboardScope` mixin) SHALL implement `handleRegisterChange(register)` which sets the new register on `registerStore` via `setRegisterItem(option)` AND immediately clears the schema selection by calling `schemaStore.setSchemaItem(null)`. The cascade ensures stale schema state from a previous register does not leak into the new register's filter context.

#### Rationale

Schemas belong to a register; selecting a different register makes any previously selected schema meaningless. Clearing the schema in the same handler keeps the two stores consistent without requiring the parent list view to coordinate the reset.

#### Scenario: Switching register clears the active schema

- **GIVEN** the user has register `R1` and schema `S1` (which belongs to `R1`) selected
- **WHEN** the user picks register `R2` from the register picker and `handleRegisterChange(R2)` runs
- **THEN** `registerStore.setRegisterItem(R2)` MUST be called
- **AND** `schemaStore.setSchemaItem(null)` MUST be called in the same handler, before any other action

#### Scenario: Clearing the register also clears the schema

- **GIVEN** a register is currently selected
- **WHEN** the user clears the register selection (`handleRegisterChange(null)`)
- **THEN** `registerStore.setRegisterItem(null)` MUST be called
- **AND** `schemaStore.setSchemaItem(null)` MUST be called

## REMOVED Requirements

### Requirement: Deleted sidebar serialises filter state into the route query

**Reason**: the deleted page is a declared index page (openregister-app-manifest, "The deleted-items and AVG pages are declared pages"). Its register, schema, deleted-by and deletion-date filters are facets and fields of the page's own index sidebar, sent to `GET /api/deleted` by the page. The hand-written `DeletedSideBar`, with its `applyFilters()` route-query writer and its app-bus filter channel, is deleted.

**Migration**: none for stored data. Links that carried `?register=&schema=&dateFrom=` on `/deleted` open the page unfiltered.

The scenario "DeletedSideBar additionally re-applies filters after the cascade" of the requirement "Register selection cascade resets dependent schema state" is removed with it.
