## MODIFIED Requirements

### Requirement: Naming another user's identity MUST require a live grant

Work that names an identity other than the author's own MUST be refused unless
the author holds a grant that is granted, unexpired, unrevoked, and whose scope
covers the work. A flow that arrives through a configuration import without a
user session has no author whose grant could be checked, so a trigger in it that
names a user MUST NOT go live until someone with a grant publishes it.

#### Scenario: A sessionless import of a delegating trigger does not run as that user

- **GIVEN** a configuration is imported by a background job (no user session)
- **AND** its bundle holds a schedule trigger with `runAs: "bob"`
- **WHEN** the import runs
- **THEN** the flow is stored as an unpublished draft with `runAs` kept, the other components are still imported, and the log names the trigger
- @e2e exclude {no screen: a sessionless import runs in a background job; asserted by ConfigurationFlowTransferTest::testASessionlessImportOfADelegatingTriggerStaysADraft and ImportedDelegationHoldTest}
