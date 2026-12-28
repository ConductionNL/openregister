## MODIFIED Requirements

### Requirement: Audit Trail Integration for Interactions

#### Scenario: Note creation generates audit entry
- **GIVEN** user `behandelaar-1` creates a note on object `abc-123`
- **WHEN** the note is persisted
- **THEN** an audit trail entry SHOULD be created with `action: "note.created"` and the note id and content under `changed` (`noteId`, `message`)
