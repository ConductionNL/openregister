# instance-hardening Specification

## Purpose
Controls an information security officer asks for by name: a statement accepted
before use, a fresh authentication before administration, a second factor and
address binding per scope, content that does not leave to unverified addresses
or fetch remote references unasked, guarded privilege changes, and a report of
every control against a declared floor.

## Requirements

### Requirement: A published statement is accepted before use, per version (REQ-IHC-001)

An administrator SHALL be able to publish a statement carrying a version.
Before the application renders for a user who has not accepted the current
version, the statement SHALL be shown and acceptance SHALL be required.
The acceptance SHALL be recorded with the user, the version and the time.
Publishing a new version SHALL ask every user again.

#### Scenario: first use asks, and records the answer

- **GIVEN** a published statement at version 2 and a user who has accepted nothing
- **WHEN** the user opens the application
- **THEN** the statement is shown, and accepting it records the user, version 2 and the time
- @e2e exclude OpenRegister renders no hardening screen (REST under /api/hardening, read by the shell or an administrator's tooling; tests/e2e/ci/instance-hardening.spec.ts checks the routes are reachable); asserted by StatementServiceTest::testAPublishedStatementIsAskedOfAUserWhoAcceptedNothing, StatementServiceTest::testAnAcceptanceRecordsTheUserTheVersionAndTheTime and StatementAcceptGoldenTest::testTheVersionInForceIsStoredAndAuditedForTheUser

#### Scenario: a new version asks again

- **GIVEN** a user who accepted version 2
- **WHEN** version 3 is published and the user returns
- **THEN** the statement is shown again
- @e2e exclude OpenRegister renders no hardening screen (REST under /api/hardening, read by the shell or an administrator's tooling; tests/e2e/ci/instance-hardening.spec.ts checks the routes are reachable); asserted by StatementServiceTest::testANewVersionAsksAUserWhoAcceptedTheOldOne

### Requirement: Administration requires a fresh, expiring authentication (REQ-IHC-002)

Opening the administration surface SHALL require a fresh authentication of
the signed-in identity. The elevated session SHALL expire after an
administered period, after which an administration write SHALL be refused
and authentication SHALL be required again. No second account SHALL be
required, and elevation SHALL be written to the audit trail.

#### Scenario: administration asks again

- **GIVEN** a signed-in administrator with no elevated session
- **WHEN** they open the administration surface
- **THEN** they are asked to authenticate before it renders
- @e2e exclude OpenRegister renders no hardening screen (REST under /api/hardening, read by the shell or an administrator's tooling; tests/e2e/ci/instance-hardening.spec.ts checks the routes are reachable) (elevation is POST /api/hardening/elevation, no prompt in the app); asserted by ElevationServiceTest::testASignedInAdministratorIsNotElevatedUntilThePasswordIsConfirmed and ElevationAuditGoldenTest::testAConfirmedPasswordIsGrantedAndAudited

#### Scenario: the elevated session lapses

- **GIVEN** an elevated session older than the administered period
- **WHEN** an administration write is attempted
- **THEN** it is refused and a fresh authentication is required
- @e2e exclude {expiry over time, covered by unit tests with a clock fixture}

### Requirement: A scope may require a second factor, and a surface may be bound to addresses (REQ-IHC-003)

A register or a schema MAY declare that reading it requires a verified
second factor; a principal without one SHALL be refused. The
administration surface and the API MAY each carry an address allowlist; a
request from an address not on it SHALL be refused, and the refusal SHALL
name neither the allowlist nor its entries.

#### Scenario: a confidential register refuses a single factor

- **GIVEN** a register declaring that a second factor is required
- **WHEN** a user without a verified second factor reads it
- **THEN** the read is refused, naming the requirement
- @e2e exclude {a read gate with no screen of its own; asserted by phpunit:Service\Rbac\SecondFactorReadGateTest::testARegisterHoldingTheSchemaDeclaresIt (a single-factor reader is refused with "Reading register 'Register 2' requires a verified second factor") and ::testAVerifiedSecondFactorReads}

#### Scenario: an address outside the allowlist is refused blankly

- **GIVEN** an administration allowlist holding one address range
- **WHEN** a request arrives from outside it
- **THEN** it is refused and the response names no address and no range
- @e2e exclude a network-level refusal a browser test cannot originate from another address; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Middleware\AddressAllowlistMiddlewareTest::testARefusalIsBlankAndLogged and ::testTheAdministrationSurfaceRefusesFirst

### Requirement: Content does not leave to an unverified address or fetch remote references unasked (REQ-IHC-004)

A notification addressed to an unverified address SHALL carry a pointer to
the message and no case content. Remote references in an inbound message,
images included, SHALL NOT be fetched until the reader allows them, per
message, and the choice SHALL be recorded. A published surface SHALL
declare whether search engines may index it, and the instance SHALL answer
accordingly.

#### Scenario: an unverified recipient learns only that there is something to read

- **GIVEN** a party whose address is not verified
- **WHEN** a notification about their case is sent
- **THEN** it carries a link and no case data
- @e2e exclude a notification arriving in an outside inbox; asserted by PartyNotificationServiceTest::testAnUnverifiedAddressLearnsOnlyThatThereIsSomethingToRead

#### Scenario: a tracking pixel does not fire
@e2e exclude covered by tests/Unit/Files/Service/InboundMessage/InboundMessageViewTest.php::testATrackingPixelDoesNotFireOnOpening and ::testAllowingRecordsTheChoiceForThisMessage (phpunit)

- **GIVEN** an inbound message holding a remote image
- **WHEN** a handler opens it
- **THEN** the image is not fetched until the handler allows it, and the choice is recorded

#### Scenario: a sign-in page is not indexed

- **GIVEN** a published surface declaring that it may not be indexed
- **WHEN** a crawler reads the instance's robots answer
- **THEN** that surface is disallowed
- @e2e exclude a response header with no screen of its own (Nextcloud owns `/robots.txt`, so a public form page answers per response with `X-Robots-Tag`); covered by tests/Unit/Controller/PublicFormPageControllerShellTest.php::testTheRobotsHeaderFollowsTheDeclaration and tests/Unit/Controller/PublicFormPageControllerTest.php::testTheRobotsAnswerFollowsTheDeclaration (phpunit)

### Requirement: Privilege changes are guarded, and an expression reads only what is allowlisted (REQ-IHC-005)

Removing the last principal holding administration of a register, a schema
or an organisation SHALL be refused, naming what it would leave bare.
A grant over more than an administered share of a register in one act SHALL
be held for a second administrator, with attempt and outcome recorded. An
expression SHALL resolve only allowlisted environment variables; any other
resolves as absent and is logged. A principal MAY be barred, reversibly and
with a reason; what they wrote stays attributed.

#### Scenario: the last administrator stays

- **GIVEN** a register with one administrator
- **WHEN** that grant is removed
- **THEN** the removal is refused, naming the register
- @e2e exclude covered by tests/Unit/Kernel/Contracts/LastAdministratorGuardTest.php::testRemovingTheOnlyAdministratorIsRefusedNamingTheRegister (phpunit)

#### Scenario: a whole afdeling is a deliberate act

- **GIVEN** a share threshold of ten per cent and a grant covering forty
- **WHEN** an administrator makes the grant
- **THEN** it is held pending a second administrator's confirmation, and the attempt is recorded
- @e2e exclude covered by tests/Unit/Service/Hardening/GrantHoldTest.php::testAGrantOverTheThresholdIsHeldAndRecorded (phpunit)

#### Scenario: an unallowlisted variable is absent, not an error

- **GIVEN** an expression reading an environment variable that is not allowlisted
- **WHEN** it is evaluated
- **THEN** the value resolves as absent and the attempt is logged

#### Scenario: a barred person keeps their history

- **GIVEN** a principal who has written three notes and is then barred
- **WHEN** the object is read
- **THEN** the three notes are present and attributed, and no further write by that principal is accepted
- @e2e exclude OpenRegister renders no hardening screen (REST under /api/hardening, read by the shell or an administrator's tooling; tests/e2e/ci/instance-hardening.spec.ts checks the routes are reachable) (bars are PUT/DELETE /api/hardening/bars/{userId}); asserted by PrincipalBarsTest::testABarIsMadeWithAReasonAndLifted and PrincipalBarsTest::testABarNeedsAReasonAndAnotherAccount; gap: no test reads three notes back after a bar

### Requirement: The instance reports every control against a declared floor, and refuses a change that weakens one (REQ-IHC-006)

The instance SHALL publish a hardening report naming every security control
it knows: password and session policy, rate limits, brute-force state, public
read origins and the largest upload. Each control SHALL carry the value in
force, its enforcer, its declared floor and whether they agree; an unreadable
value SHALL be unknown and fail its floor. A change below a floor SHALL be
refused, no floor SHALL be weaker than the shipped baseline, and every change
and refusal SHALL be audited.

#### Scenario: an administrator reads what is on and what is not

- **GIVEN** an instance running without the password policy app
- **WHEN** an administrator reads the hardening report
- **THEN** the password controls read `unknown`, they are listed as failing their floor, and the session, rate-limit, brute-force, origin and upload controls each carry a value and a floor
- @e2e exclude OpenRegister renders no hardening screen (REST under /api/hardening, read by the shell or an administrator's tooling; tests/e2e/ci/instance-hardening.spec.ts checks the routes are reachable); asserted by HardeningReportServiceTest::testAPasswordPolicyThatIsNotRunningReadsUnknownAndFails, HardeningReportServiceGoldenTest::testControlsGolden and HardeningControlRowAndCarriersDirectTest::testAnUnreadControlIsUnknownAndBelowItsFloor

#### Scenario: a weakening is refused and recorded

- **GIVEN** a declared floor of at least 900 seconds on the inbound lockout
- **WHEN** an administrator sets the lockout to 60 seconds
- **THEN** the change is refused naming the control and the floor, the lockout stays at its old value, and the audit trail holds the refused attempt
- @e2e exclude OpenRegister renders no hardening screen (REST under /api/hardening, read by the shell or an administrator's tooling; tests/e2e/ci/instance-hardening.spec.ts checks the routes are reachable); asserted by HardeningSettingsServiceTest::testAWeakeningIsRefusedNeverStoredAndStillAudited and HardeningFloorGuardTest::testTheRefusalNamesTheControlTheFloorAndWhatWasAsked

#### Scenario: the floor cannot be lowered to make a control pass

- **GIVEN** a shipped baseline of at most 20 failed attempts per identity
- **WHEN** an administrator declares a floor of 200 for that control
- **THEN** the declaration is refused, naming the baseline
- @e2e exclude covered by tests/Unit/Service/Hardening/HardeningSettingsServiceTest.php::testAFloorWeakerThanTheBaselineIsRefusedAndAudited (phpunit)

#### Scenario: the published number is the enforced number

- **GIVEN** an administered inbound lockout of 1800 seconds
- **WHEN** the capabilities endpoint and the hardening report are both read
- **THEN** both name 1800, and a client locked out is locked out for 1800 seconds
- @e2e exclude a limiter with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\SecurityServiceEnforcedLockoutTest::testThePublishedLockoutIsTheEnforcedLockout (a real hardening policy administering 1800 seconds is published by the service and sets the lockout 1800 seconds out; seen red with a fixed 900 second lockout; the capabilities and report endpoints are covered by their own tests)

#### Scenario: an origin off the allowlist reads nothing

- **GIVEN** an allowlist holding one origin
- **WHEN** a browser on another origin reads a public answer
- **THEN** the response carries no allow-origin header, and it names neither the allowlist nor anything on it
- @e2e exclude {browser origin policy, covered by unit tests on PublicApiCorsMiddleware}
