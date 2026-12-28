## MODIFIED Requirements

### Requirement: Naming another user's identity MUST require a live grant

Work that names an identity other than the author's own MUST be refused unless
the author holds a grant that is granted, unexpired, unrevoked, and whose scope
covers the work. A flow that arrives through a configuration import is authored
by the importing user for this purpose, and a delegation stamp it carries is
never trusted.

#### Scenario: An imported trigger naming another user without a grant is refused

- **GIVEN** the importing administrator holds no delegation grant for `bob`
- **AND** a configuration bundle whose `components.flows` holds a schedule trigger with `runAs: "bob"`
- **WHEN** the bundle is imported
- **THEN** the flow is not stored and it is counted in `skipped.flows`
- @e2e exclude {no screen: a configuration import is an API call; asserted by ConfigurationFlowTransferTest::testAnImportedTriggerTheImporterMayNotDelegateIsRefused}

#### Scenario: An incoming delegation stamp is never trusted

- **GIVEN** the same bundle with `runAsDeclaredBy: "bob"` in the trigger's config
- **WHEN** the bundle is imported
- **THEN** the stamp is dropped before validation and the flow is refused as above
- @e2e exclude {no screen: a configuration import is an API call; asserted by ConfigurationFlowTransferTest::testAnIncomingDelegationStampIsDroppedBeforeValidation}

#### Scenario: An imported trigger with a grant is stamped by the server

- **GIVEN** the importing administrator holds a live grant to act as `bob`
- **WHEN** the bundle is imported
- **THEN** the flow is stored and published with `runAsDeclaredBy` set to the importing administrator
- @e2e exclude {no screen: a configuration import is an API call; asserted by ConfigurationFlowTransferTest::testAnImportedTriggerWithAGrantIsStampedByTheServer}
