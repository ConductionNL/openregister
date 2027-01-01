## MODIFIED Requirements

### Requirement: Audit Trail Integration for Interactions

#### Scenario: Note creation generates audit entry
- **GIVEN** user `behandelaar-1` creates a note on object `abc-123`
- **WHEN** the note is persisted
- **THEN** an audit trail entry SHOULD be created with `action: "note.created"` and the note id and content under `changed` (`noteId`, `message`)

#### Scenario: File upload generates audit entry
- **GIVEN** user `behandelaar-1` uploads file `contract.pdf` to object `abc-123`
- **WHEN** the file is persisted
- **THEN** an audit trail entry SHOULD be created with `action: "file.uploaded"`, the file id and the file name, size and MIME type under `changed.data`
