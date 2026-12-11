## ADDED Requirements

### Requirement: A search across many tables reads only its page in full

A text search across several magic tables SHALL pick its page with UNION arms
that project the metadata columns, the property columns the search is ordered
on and the search score, not the whole property superset of the searched
schemas. The WHERE and the score of each arm SHALL be the same as before. The
rows of the page SHALL then be read from their own tables, narrowed to the
page's ids, and returned with the same columns, in the same order and with the
same values as a union projecting the whole superset would return them. The
column catalogue SHALL be read only for the tables that get an arm; whether
the other tables exist SHALL come from one read of the table list. A
search over several batches SHALL take its total from the first statement of
each batch and SHALL NOT run a separate count across the tables, unless a
batch's first statement cannot tell its total.

#### Scenario: a search page over 228 tables
- **GIVEN** a fleet install with 228 magic tables a caller may read
- **WHEN** the caller searches `GET /api/objects?_search=aan&_limit=20`
- **THEN** no UNION arm SHALL project a property column the search is not ordered on
- **AND** the page's rows SHALL be read again only from the tables that hold them
- **AND** the answer SHALL be identical to the answer of a union projecting every column
- @e2e exclude {statement shape has no screen of its own; covered by MagicMapperUnionBatchGoldenTest}

#### Scenario: an ordered search over several batches
- **GIVEN** a search ordered on `title` across more than 50 tables
- **WHEN** the caller searches `GET /api/objects?_search=e&_order[title]=asc`
- **THEN** the arms SHALL project `title` and no other property column
- **AND** the total SHALL be the sum of each batch's window count
- **AND** no count statement SHALL run
- @e2e exclude {statement count is unit-level; covered by MagicMapperUnionBatchGoldenTest}

#### Scenario: a row removed between picking and reading the page
- **GIVEN** a row on the picked page that is deleted before the page is read
- **WHEN** the page is read in full
- **THEN** that row SHALL be left out of the page
- @e2e exclude {a race between two statements cannot be staged in a browser; covered by MagicMapperUnionBatchGoldenTest}
