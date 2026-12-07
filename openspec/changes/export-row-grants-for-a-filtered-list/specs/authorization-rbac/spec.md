## ADDED Requirements

### Requirement: A list export by a row-grant holder exports only the rows the grant selects (REQ-EXP-003)

When a schema declares no `export` grant, so the export verb falls back to `read`,
an export that names no object SHALL be allowed for a caller who holds a `read`
grant with a `match` condition, and the exported rows SHALL be read with the same
row condition applied, so the file holds only rows the caller can read. When the
schema declares an `export` grant whose only entries for the caller carry a
`match` condition, an export that names no object SHALL still be refused with
rule `export-right-missing`.

#### Scenario: an employee exports their own expense claims

- **GIVEN** a schema whose `read` grant includes `{"group": "authenticated", "match": {"userId": "$userId"}}` and no `export` grant
- **AND** two objects whose `userId` is the caller and one whose `userId` is someone else
- **WHEN** the caller exports the schema's list as CSV
- **THEN** the export is not refused
- **AND** the file holds the caller's two objects and not the third

#### Scenario: a declared conditional export grant still refuses a list export

- **GIVEN** a schema whose `export` grant is only `{"group": "authenticated", "match": {"userId": "$userId"}}`
- **WHEN** the caller exports the schema's list without naming an object
- **THEN** the export is refused with rule `export-right-missing`

#### Scenario: a caller outside every grant is refused

- **GIVEN** a schema with no `export` grant whose `read` grants do not name any group the caller is in
- **WHEN** the caller exports the schema's list
- **THEN** the export is refused with rule `export-right-missing`
