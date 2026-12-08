## ADDED Requirements

### Requirement: A write answers with what it stored

The answer to a single-object create or update SHALL hold only the properties
the row stored: a user-data key the schema does not declare SHALL NOT appear
in it. The listeners handed the written entity SHALL see the same.

#### Scenario: an undeclared key is not echoed
- **GIVEN** a schema declaring `title` and `note`
- **WHEN** a caller POSTs `{"title": "T1", "bogus": "x"}`
- **THEN** the 201 answer SHALL NOT contain `bogus`
- **AND** its keys SHALL be those a GET of the object returns
