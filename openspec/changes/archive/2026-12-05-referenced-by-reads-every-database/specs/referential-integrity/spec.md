## ADDED Requirements

### Requirement: Incoming references are found on every supported database

The system MUST find an object's incoming references (`_relations_contains`, the reverse view
`referenced-by`, `usedBy`) on PostgreSQL and on MySQL/MariaDB alike, and MUST match a relation
stored as a reference URL that ends in the object's uuid.

#### Scenario: The magic tables are listed on MySQL/MariaDB
- **GIVEN** an instance on MySQL or MariaDB with magic tables `oc_openregister_table_<register>_<schema>`
- **WHEN** `getExistingRegisterSchemaTables()` runs
- **THEN** it MUST read `information_schema.tables` limited to the connection's own database
- **AND** MUST return every magic table, not an empty list

#### Scenario: A relation stored as an object URL is found
- **GIVEN** a record whose `_relations` holds `https://host/index.php/apps/openregister/api/objects/5/12/<uuid>`
- **WHEN** a search runs with `_relations_contains=<uuid>`
- **THEN** the record MUST be returned, on PostgreSQL and on MySQL/MariaDB

#### Scenario: A uuid is not read as a pattern
- **GIVEN** a `_relations_contains` value holding `%` or `_`
- **WHEN** the URL-suffix match is built
- **THEN** those characters MUST be escaped, so they match only themselves
