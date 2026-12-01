## ADDED Requirements

### Requirement: A read on a table missing a schema column repairs the table once

When the database refuses a search or count on a magic table because a column the schema
declares does not exist, the system MUST sync that table to its schema once and run the read
again, and MUST NOT do any extra work when the read succeeds.

#### Scenario: A renamed property's column is missing
- **GIVEN** a schema whose property `catalogus` has no column in its magic table (the table still has the old `catalog`)
- **WHEN** a client lists the schema with `_search=x`
- **THEN** the table MUST be synced, gaining a `catalogus` column
- **AND** the list MUST answer 200 with its results, not 500
- **AND** a warning naming the table MUST be logged

#### Scenario: Other failures are unchanged
- **GIVEN** a read that fails for any reason other than a missing column
- **WHEN** it runs
- **THEN** no sync MUST run and the failure MUST reach the caller as before

#### Scenario: The repair is tried once
- **GIVEN** a read that still fails after the sync, or a sync that fails
- **WHEN** it runs
- **THEN** the failure MUST be thrown and the read MUST NOT be retried again
