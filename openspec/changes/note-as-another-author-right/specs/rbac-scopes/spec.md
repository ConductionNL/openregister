## ADDED Requirements

### Requirement: noteAs is a canonical governed verb (REQ-NAA-002)

The permission catalogue SHALL carry `noteAs` ("File a note on an object under another account.")
among the canonical governed verbs, so a schema or object block MAY declare it and a schema save
naming it is accepted.

#### Scenario: A block naming noteAs is accepted
- **GIVEN** a schema block `{"noteAs": ["integriq-sync"]}`
- **WHEN** it is validated
- **THEN** it is accepted as a canonical verb
- @e2e exclude catalogue without UI of its own; covered by PHPUnit (PermissionCatalogueTest, SchemaAuthorizationGoldenTest)
