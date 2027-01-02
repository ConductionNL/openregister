## ADDED Requirements

### Requirement: An administrator MAY give a standing grant over a service account

An administrator MAY grant a delegation over a member of the service-account group
(app config `delegation_service_account_group`, default `service`) without that
account answering, because a service account has no person to answer. The grant
MUST have no expiry, MUST carry a scope like every other grant, MUST record the
administrator as `grantedBy`, and MUST be revocable through the same route as any
grant. A standing grant over any account outside that group MUST be refused, and
only an administrator MAY give one. A standing grant with an empty scope MUST be
refused, because an unscoped grant covers every action. Asking again for a standing
grant that is already live with the same principal, account and scope MUST return
that grant rather than store a second.

The facts a standing grant was given on MUST be checked again at every use: a grant
with no expiry permits only while its principal is an administrator AND its
acted-as account is a member of the service-account group. When either stops being
true the grant MUST refuse, without anyone revoking it. Creating and revoking a
standing grant MUST be written to the administrative audit log
(`CriticalActionPerformedEvent`) and logged at warning level, so a default
installation keeps the record.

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

#### Scenario: A demoted administrator's standing grant stops permitting

- **GIVEN** a standing grant from an administrator over `integriq-sync`
- **WHEN** that administrator is removed from the admin group
- **THEN** the next use is refused
- @e2e exclude {no screen: asserted by StandingGrantConditionsTest::testADemotedPrincipalIsRefused}

#### Scenario: An account that left the service group is no longer covered

- **GIVEN** a standing grant over `integriq-sync`
- **WHEN** `integriq-sync` leaves the service-account group, or the configured group changes
- **THEN** the next use is refused
- @e2e exclude {no screen: asserted by StandingGrantConditionsTest::testAnAccountThatLeftTheServiceGroupIsRefused}

#### Scenario: An unscoped standing grant is refused

- **WHEN** an administrator asks for a standing grant with an empty scope
- **THEN** it is refused with 403 and nothing is stored
- @e2e exclude {no screen: asserted by StandingGrantTest::testAnUnscopedStandingGrantIsRefused}

#### Scenario: A repeated standing grant reuses the live one

- **GIVEN** a live standing grant from an administrator over `integriq-sync` on a scope
- **WHEN** the same grant is asked for again
- **THEN** the existing grant is returned and no second one is stored
- @e2e exclude {no screen: asserted by StandingGrantTest::testARepeatedStandingGrantReusesTheLiveOne}

#### Scenario: A non-boolean standing flag is a bad request

- **WHEN** a delegation is posted with `standing` set to anything other than a JSON boolean
- **THEN** it is refused with 400, and no consent request is created
- @e2e exclude {no screen: asserted by DelegationControllerTest::testANonBooleanStandingIsABadRequest}
