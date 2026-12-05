# unified-search-provider

## ADDED Requirements

### Requirement: Unified search MUST read a per-object index when it is enabled

When the index flag is on and the index holds rows, the provider MUST answer from
one query over a per-object index table, with the searchable-schema allow-list,
RBAC, tenant isolation and the published predicate applied as query predicates.
When the index is off or empty, the provider MUST fall back to the magic-table
path, so search never silently returns nothing during rollout or backfill.

#### Scenario: Provider reads the index when available
- **GIVEN** the search index is populated for the searchable schemas
- **WHEN** a user searches a matching term
- **THEN** the provider returns results from a single index query (no per-table UNION or scan)

#### Scenario: Provider falls back when the index is empty
- **GIVEN** the search index is disabled or not yet backfilled
- **WHEN** a user searches a matching term
- **THEN** the provider returns results via the magic-table path
