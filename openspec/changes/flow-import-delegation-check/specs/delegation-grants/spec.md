## MODIFIED Requirements

### Requirement: Naming another user's identity MUST require a live grant

Work that names an identity other than the author's own MUST be refused unless
the author holds a grant that is granted, unexpired, unrevoked, and whose scope
covers the work. A flow that arrives through a configuration import is authored
by the importing user for this purpose, and a delegation stamp it carries is
never trusted.

The check MUST happen at the moment the work runs, not only when it was
authored. A grant revoked after a flow was saved MUST stop that flow from
executing.

#### Scenario: An ungranted identity is refused

- **WHEN** work names an identity its author holds no grant for
- **THEN** the work is refused with a reason naming both the principal and the
  identity
- **AND** it does not execute with any other identity instead
- @e2e exclude {no screen: the DelegationResolver/DelegationService decide this when flow or API work runs as another identity, no page shows or drives it; asserted by DelegationResolverTest::testNoGrantRefuses and DelegationServiceTest::testARefusalThrowsAndTheOperationNeverRuns}

#### Scenario: A revoked grant stops work that previously ran

- **GIVEN** work that has been executing under a grant
- **WHEN** the grant is revoked
- **THEN** the next execution is refused
- **AND** the refusal names the revocation rather than reporting a permissions
  error against the acted-as user
- @e2e exclude {no screen: a revoked grant is re-resolved by FlowRunService/FlowDelegationCheck when a scheduled flow next fires, and the refusal is recorded on the flow's status message which no page shows; asserted by FlowRunAttributionTest::testARevokedDelegationStopsTheNextFiring and DelegationResolverTest::testARevokedGrantRefusesAsRevoked}

#### Scenario: An expired grant is not a live grant

- **WHEN** work runs under a grant whose expiry has passed
- **THEN** the work is refused
- **AND** the refusal is distinguishable from a grant that was denied or revoked
- @e2e exclude {no screen: the DelegationResolver/DelegationService decide this when flow or API work runs as another identity, no page shows or drives it; asserted by DelegationResolverTest::testAnExpiredGrantRefusesAsExpired and DelegationResolverTest::testARevokedGrantRefusesAsRevoked and DelegationResolverTest::testADenialRefusesAndSuppressesReRequesting}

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
