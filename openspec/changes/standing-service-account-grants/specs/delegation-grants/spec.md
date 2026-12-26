## ADDED Requirements

### Requirement: An administrator MAY give a standing grant over a service account

An administrator MAY grant a delegation over a member of the service-account group
(app config `delegation_service_account_group`, default `service`) without that
account answering, because a service account has no person to answer. The grant
MUST have no expiry, MUST carry a scope like every other grant, MUST record the
administrator as `grantedBy`, and MUST be revocable through the same route as any
grant. A standing grant over any account outside that group MUST be refused, and
only an administrator MAY give one.

#### Scenario: An administrator grants over a service account

- **GIVEN** `integriq-sync` is a member of the service-account group
- **WHEN** an administrator posts a delegation with `standing: true` over `integriq-sync`
- **THEN** the grant is stored as granted, with no expiry and the administrator as `grantedBy`
- **AND** the response reports `standing: true`
- @e2e exclude {no screen: the delegations API has no page; asserted by StandingGrantTest::testAnAdministratorGrantsOverAServiceAccount and DelegationControllerTest::testAStandingRequestIsGrantedThroughTheStandingPath}

#### Scenario: A standing grant over a person is refused

- **WHEN** an administrator asks for a standing grant over an account outside the service-account group
- **THEN** it is refused with 403 and nothing is stored
- @e2e exclude {no screen: asserted by StandingGrantTest::testAStandingGrantOverAPersonIsRefused}

#### Scenario: A non-administrator is refused

- **WHEN** a user who is not an administrator asks for a standing grant
- **THEN** it is refused with 403
- @e2e exclude {no screen: asserted by StandingGrantTest::testANonAdministratorIsRefused and DelegationControllerTest::testARefusedStandingGrantIsForbidden}

#### Scenario: Revoking a standing grant stops the next run

- **GIVEN** a flow that runs under a standing grant
- **WHEN** the grant is revoked
- **THEN** the next run finds no live grant and is refused
- @e2e exclude {no screen: asserted by StandingGrantTest::testRevokingAStandingGrantStopsTheNextRun}

#### Scenario: A person's grant keeps its 30-day default

- **WHEN** a person answers a consent request with allow and no expiry
- **THEN** the grant expires after 30 days and is not standing
- @e2e exclude {no screen: asserted by StandingGrantTest::testAPersonsGrantKeepsItsThirtyDayDefault}
