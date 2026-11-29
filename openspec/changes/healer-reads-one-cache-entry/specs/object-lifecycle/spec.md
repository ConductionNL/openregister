# object-lifecycle

## ADDED Requirements

### Requirement: The metadata-column healer answers known-healthy tables from one cache entry

The healer SHALL keep the tables it found complete in one distributed-cache
entry per metadata column version, each with the expiry of its healthy answer,
and SHALL read that entry at most once per process. A table with an unexpired
entry SHALL be treated as complete without reading its own key. A table that
cannot be healed, or that is forgotten, SHALL be taken out of the entry. A
table without an unexpired entry SHALL be answered from its own keys as before.

#### Scenario: a request that touches every magic table
- **GIVEN** 573 magic tables found complete within the healthy lifetime
- **WHEN** one request uses all of them
- **THEN** the healer SHALL read the distributed cache once
- @e2e exclude {cache reads have no screen; covered by MagicMetadataColumnHealerMapTest and the live timing}

#### Scenario: a dropped table
- **GIVEN** a table in the healthy entry
- **WHEN** the table is forgotten
- **THEN** it SHALL be taken out of the entry as stored at that moment, and the next request SHALL inspect it again
- @e2e exclude {covered by MagicMetadataColumnHealerMapTest}
