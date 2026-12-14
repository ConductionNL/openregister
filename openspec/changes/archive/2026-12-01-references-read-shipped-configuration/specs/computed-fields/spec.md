## ADDED Requirements

### Requirement: Reference reads admit the Default Organisation's shipped configuration

A `relatedObject` or `lookup` reference resolved during a save MUST admit a referenced object owned
by the configured Default Organisation, whatever organisation the saving object is in, because an
app's shipped configuration is stamped with the organisation that imported it. Objects owned by any
other organisation MUST stay refused unless an existing tenant rule (same organisation, parent
organisation, shared master data) admits them.

#### Scenario: A case in another organisation reads a shipped case type
- **GIVEN** a case type owned by the Default Organisation
- **AND** a case saved in organisation `zuiddrecht` whose lifecycle initial state reads `caseType.initialStatus`
- **WHEN** the reference is resolved
- **THEN** the case type MUST be admitted and its `initialStatus` read

#### Scenario: Another organisation's row stays refused
- **GIVEN** a referenced object owned by an organisation that is neither the Default Organisation nor in the saving organisation's scope
- **WHEN** the reference is resolved
- **THEN** it MUST resolve to `null` and the refusal MUST be logged

#### Scenario: No Default Organisation configured
- **GIVEN** no Default Organisation in the app configuration, or a configuration that cannot be read
- **WHEN** a reference is resolved
- **THEN** no object MUST be admitted beyond the existing tenant rules
