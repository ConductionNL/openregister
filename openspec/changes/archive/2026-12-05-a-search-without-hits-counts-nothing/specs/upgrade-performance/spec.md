## MODIFIED Requirements

### Requirement: A global text search counts its total in one statement

The total of a text search across every readable magic table SHALL be counted
with one statement per batch of UNION arms (a `SUM` over one `COUNT(*)` arm per
table, built from the same WHERE as the search arms), not with one count query
per table. When the search itself ran as one UNION statement and returned
rows, that statement SHALL carry the total (a window count over the arms) and
no count statement SHALL run. When that statement returned no row for the
first page (offset 0) of a page size above 0, nothing matched: the total SHALL
be 0 and no count statement SHALL run. The total SHALL be the same as the sum
of the per-table counts. This SHALL hold for the multi-schema search of the
unified-search provider too. A search that filters on a property, or carries a
`_where` tree, SHALL be counted per table before the search runs, so a filter
on an encrypted property is refused as before.

#### Scenario: a filter on an encrypted property is still refused
- **GIVEN** a schema with an encrypted property `title` among the searched tables
- **WHEN** a caller searches `GET /api/objects?_search=e&title=x`
- **THEN** the per-table count SHALL run first and refuse the filter, as before
- @e2e exclude {encrypted schema fixture is unit-level; covered by MagicMapperSearchObjectsPaginatedTest and MagicMapperMultiSchemaSearchGoldenTest}

#### Scenario: the total of a search over 32 tables
- **GIVEN** 32 magic tables a caller may read
- **WHEN** the caller searches `GET /api/objects?_search=e`
- **THEN** the total SHALL come from the search statement's window count
- **AND** it SHALL equal the number of rows the search matches before paging
- @e2e exclude {query count has no screen of its own; covered by MagicMapperSearchObjectsPaginatedTest and MagicMapperUnionBatchGoldenTest}

#### Scenario: a page past the last row
- **GIVEN** a global text search whose page (offset above 0) is past its last row
- **WHEN** the page comes back empty
- **THEN** the total SHALL come from one count statement across the same tables
- @e2e exclude {query count has no screen of its own; covered by MagicMapperUnionBatchGoldenTest and MagicMapperCrossTableCountTest}

#### Scenario: a search without hits runs no count statement
- **GIVEN** magic tables a caller may read, none holding the term `case`
- **WHEN** the caller searches `GET /api/objects?_search=case`
- **THEN** the search runs as one UNION statement that returns no row
- **AND** the answer's total SHALL be 0
- **AND** no count statement SHALL run
- @e2e exclude {statement count is unit-level; covered by MagicMapperUnionBatchGoldenTest and MagicUnionPageTotalTest}
