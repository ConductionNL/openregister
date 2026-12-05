# unified-search-provider

## ADDED Requirements

### Requirement: Unified search MUST ask a per-object index which schemas can hold a hit when it is enabled

When the index flag is on, the provider MUST first ask a per-object index table, in
one query, which of the searchable schemas can hold a hit for the term, and open
only those schemas' tables. The magic-table search then runs over the remaining
schemas exactly as before, so the searchable-schema allow-list, RBAC, tenant
isolation, the published predicate, ordering and paging stay in one place and
the index can never show a user an object the magic-table path would hide.

The narrowing MUST only ever drop a schema the index proves holds no match. A
schema the index does not cover in full (not yet backfilled) is always searched.
When the index is off, not supported by the database, the term uses operators,
quotes or wildcards, the administered dictionary rewrites the term with synonyms,
the file arm is not wired, or the index query fails, the provider MUST search
every searchable schema through the magic-table path, so search never silently
returns less during rollout or backfill.

#### Scenario: Provider asks the index when it is available
- **GIVEN** the search index is on and covers the searchable schemas
- **WHEN** a user searches a term that only objects of one schema match
- **THEN** the provider asks the index once and opens only that schema's table
- **AND** the search of that table still runs with RBAC and tenant isolation on

#### Scenario: Provider falls back when the index is off or incomplete
- **GIVEN** the search index is disabled, or a schema is not yet backfilled
- **WHEN** a user searches a matching term
- **THEN** the provider searches every searchable schema (or the uncovered one) via the magic-table path

#### Scenario: A synonym the index cannot see keeps every schema
- **GIVEN** the administered dictionary expands the term with a synonym
- **WHEN** a user searches that term
- **THEN** the provider does not narrow by the index
