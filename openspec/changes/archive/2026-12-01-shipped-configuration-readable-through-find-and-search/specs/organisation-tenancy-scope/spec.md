## ADDED Requirements

### Requirement: REQ-OTS-004 Reads admit the Default Organisation's shipped configuration

An object read through the organisation filter (`ObjectService::find`, `findAll`/search, related-object
reads and native aggregations) MUST admit rows owned by the configured Default Organisation for a caller,
or code acting for an organisation, whose scope names one or more organisations, because an app's
shipped configuration is stamped with the organisation that imported it. Rows of every other
organisation MUST stay outside unless an existing tenant rule admits them. Writes MUST NOT follow this
widening: updates, bulk saves, deletes, reverts, locks, archives and freezes decide on the caller's own organisations.

#### Scenario: A case in another organisation reads its shipped case type
- **GIVEN** a case type owned by the Default Organisation
- **AND** code acting for organisation `zuiddrecht` that finds it with `_multitenancy: true`
- **WHEN** the find runs
- **THEN** the case type MUST be returned

#### Scenario: Another organisation's row stays hidden
- **GIVEN** an object owned by an organisation that is neither the Default Organisation nor in the caller's scope
- **WHEN** the caller searches its schema
- **THEN** the object MUST NOT be returned

#### Scenario: A delete stays with the Default Organisation
- **GIVEN** a caller of organisation `zuiddrecht` with delete rights on the schema
- **WHEN** it deletes a row owned by the Default Organisation
- **THEN** the delete MUST be refused

#### Scenario: A revert or lock stays with the Default Organisation
- **GIVEN** a caller of organisation `zuiddrecht` with update rights on the schema
- **WHEN** it reverts or locks a row owned by the Default Organisation
- **THEN** the revert or lock MUST be refused and the row MUST be unchanged

#### Scenario: An archive or freeze stays with the Default Organisation
- **GIVEN** a caller of organisation `zuiddrecht` with update rights on the schema
- **WHEN** it archives, unarchives, freezes or unfreezes a row owned by the Default Organisation
- **THEN** the call MUST be refused and the row MUST be unchanged

#### Scenario: No Default Organisation configured
- **GIVEN** no Default Organisation in the app configuration, or a configuration that cannot be read
- **WHEN** any read runs
- **THEN** the organisation scope MUST be what it was without this rule
