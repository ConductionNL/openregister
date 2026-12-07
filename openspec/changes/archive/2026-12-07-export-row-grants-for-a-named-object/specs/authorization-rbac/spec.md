## ADDED Requirements

### Requirement: An export about one object evaluates row grants against it (REQ-EXP-002)

An export path that exports what belongs to one named object (a project, a
case) MAY name that object when it asks the export gate. The gate SHALL then
evaluate a grant with a `match` condition against that object, with the
object's owner as the record owner. An export that names no object SHALL be
decided as before: a grant with a `match` condition cannot be decided without
the row and SHALL NOT admit it.

#### Scenario: a project manager exports their own project

- **GIVEN** a schema whose `read` grant is `{"group": "authenticated", "match": {"managers": {"$contains": "$userId"}}}` and no `export` grant
- **AND** a project object whose `managers` contains the caller
- **WHEN** the caller's export asks the gate about that schema naming the project
- **THEN** the gate allows it

#### Scenario: a schema-level export still needs an unconditional grant

- **GIVEN** the same schema and caller
- **WHEN** an export asks the gate about the schema without naming an object
- **THEN** the gate refuses with rule `export-right-missing`
