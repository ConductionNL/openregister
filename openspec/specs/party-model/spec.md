# party-model Specification

## Purpose
TBD - created by archiving change party-roles-beyond-the-requester. Update Purpose after archive.

## Requirements

Parties are the people and organisations an object involves, such as a requester, a contact or a third party. This spec sets who may write a party, which identity shapes each party kind accepts, and where a party lookup reads first.

### Requirement: A party write needs the update right on the object (REQ-PRM-005)

Giving a party a role on an object, replacing the object's primary party and taking a party off an object SHALL each
require the caller's `update` right on that object, as the object's schema (and a per-object authorization) grants
it. A caller without it SHALL get a 403 and nothing SHALL be written. Reading the parties SHALL need the read right
only.

#### Scenario: a reader cannot link a party

- **GIVEN** an organisation the caller may read but not update
- **WHEN** the caller gives a person a role on it
- **THEN** the answer is 403 and the organisation holds no new party
- @e2e exclude covered by tests/Unit/Controller/PartyControllerTest.php::testAReaderCannotLinkAParty (phpunit)

#### Scenario: a reader cannot unlink a party or replace the primary party

- **GIVEN** an organisation with a main contact, which the caller may read but not update
- **WHEN** the caller takes the main contact off, or names another primary party
- **THEN** each answer is 403 and the organisation's parties are unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\PartyControllerTest::testAReaderCannotUnlinkAParty and phpunit:Controller\PartyControllerTest::testAReaderCannotReplaceThePrimaryParty

#### Scenario: an editor links a party

- **GIVEN** an organisation the caller may update
- **WHEN** the caller gives a person the role `chair` on it
- **THEN** the answer is 201 with the link
- @e2e exclude covered by tests/Unit/Controller/PartyControllerTest.php::testTheUpdateRightIsAskedOnTheObject (phpunit)

### Requirement: A party kind names its identity shapes

A schema's `partyKinds` entry MAY carry `identityShapes`, a list of the identity shapes a party of that kind has in a
shared party-kind vocabulary. The schema SHALL keep the list as distinct, trimmed, non-empty strings, and SHALL return it
with the kind.

#### Scenario: A colleague is a natural person

- **GIVEN** a case schema whose `partyKinds` names `{ key: "colleague", identityShapes: ["naturalPerson"] }`
- **THEN** the party listing's kinds carry `identityShapes: ["naturalPerson"]` for `colleague`
- @e2e exclude covered by tests/Unit/Service/Party/PartyDeclarationTest.php::testAPartyKindKeepsItsIdentityShapes (phpunit)

### Requirement: A party is looked up in the party tables first

Looking up a party by id SHALL read the tables of the schemas that declare `x-openregister-party`, in every register
that carries them, before any instance-wide search. Only an id none of them holds SHALL be searched for across the
instance.

#### Scenario: A party in a party table
- **GIVEN** schema 7 declares `x-openregister-party` and register 3 carries it
- **WHEN** party `org-a`, stored in register 3 schema 7, is looked up
- **THEN** only the register 3 / schema 7 table is read
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Party\PartyServiceTest::testAPartyIsReadFromThePartyTable

#### Scenario: An id outside the party tables
- **WHEN** an id the party tables do not hold is looked up
- **THEN** the instance-wide lookup still answers it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Party\PartyServiceTest::testAnIdOutsideThePartyTablesFallsBackToTheInstance

### Requirement: A party holds a typed role on an object for a period (REQ-PRM-001)

The system SHALL record a party on an object as a row naming the object,
the party, the role and the period the role runs. More than one party
SHALL be able to hold the same role on one object, and one party SHALL be
able to hold more than one role. A schema SHALL be able to declare which
party kinds and roles it accepts, and a write naming a kind or a role the
schema does not accept SHALL be refused, naming the kind.

#### Scenario: two gemachtigden on one case

- **GIVEN** a schema that accepts the role `gemachtigde`
- **WHEN** two parties are given that role on one object
- **THEN** reading the object returns both, each with its own period
- @e2e exclude covered by tests/Unit/Service/Party/PartyRoleServiceTest.php::testTwoGemachtigdenOnOneCase (phpunit)

#### Scenario: an undeclared party kind is refused

- **GIVEN** a schema that accepts only the party kind `organisation`
- **WHEN** a party of kind `person` is added to one of its objects
- **THEN** the write is refused and the message names the kind
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Party\PartyRoleServiceTest::testAnUndeclaredPartyKindIsRefusedNamingTheKind

#### Scenario: the primary party is replaced and the change is recorded

- **GIVEN** an object whose primary party is party A
- **WHEN** an authorised user replaces the primary party with party B
- **THEN** the object names party B, and the audit trail holds one entry naming A, B and the actor
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Party\PartyRoleServiceTest::testReplacingThePrimaryPartyIsRecorded

### Requirement: A party without an account carries its own fields and is reachable (REQ-PRM-002)

A party SHALL be able to exist with no Nextcloud account, carrying its own
properties and one or more addresses, each address carrying a kind. The
notification engine SHALL resolve such a party's recipient from its
addresses. Inbound mail from any address a party holds SHALL resolve to
that party rather than creating a second party.

#### Scenario: a melder with no account is notified

- **GIVEN** a party with no account and one correspondence address
- **WHEN** an outbound message is addressed to that party
- **THEN** the message is delivered to the correspondence address
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notifications\Service\Party\PartyNotificationServiceTest::testAMelderWithNoAccountIsNotifiedAtTheCorrespondenceAddress

#### Scenario: a second address resolves to the same party

- **GIVEN** a party holding two e-mail addresses
- **WHEN** mail arrives from the second address
- **THEN** it is linked to that party and no second party is created
- @e2e exclude covered by tests/Unit/Service/Party/PartyServiceTest.php::testASecondAddressResolvesToTheSameParty (phpunit)

#### Scenario: an organisation names a parent without a cycle

- **GIVEN** an organisation party A whose parent is organisation B
- **WHEN** B is given A as its parent
- **THEN** the write is refused naming the cycle
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Party\PartyServiceTest::testAParentThatWouldCloseACycleIsRefused and Listener\PartyTreeGuardListenerBehaviourTest::testARefusedParentVetoesTheUpdateUsingTheNewObject

### Requirement: An indicator on a party declares its effect and is honoured (REQ-PRM-003)

An indicator held on a party SHALL be readable on every object that party
holds a role on, and SHALL declare its effect: warn the reader, refuse
publication, or refuse an outbound message. The declared effect SHALL be
evaluated where the act happens, and a refusal SHALL name the indicator
and the party.

#### Scenario: a protected address refuses publication

- **GIVEN** a party carrying an indicator whose effect is refuse publication
- **WHEN** an object that party holds a role on is published
- **THEN** the publication is refused and the message names the indicator
- @e2e exclude covered by tests/Unit/Service/Party/PartyIndicatorGuardTest.php::testAProtectedAddressRefusesPublication (phpunit)

#### Scenario: an indicator reaches every case of that party

- **GIVEN** a party holding a role on three objects
- **WHEN** an indicator is set on the party
- **THEN** all three objects read the indicator without being written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Party\PartyIndicatorGuardTest::testAnIndicatorReachesEveryCaseOfThatParty

### Requirement: A person query over the administered cap is refused (REQ-PRM-004)

The system SHALL accept an administered maximum result count for a party
query. A query whose result set would exceed it SHALL be refused with a
message naming the cap, SHALL NOT return a truncated page, and SHALL write
the refused attempt to the audit trail with the actor and the query.

#### Scenario: a broad person search is refused, not truncated

- **GIVEN** an administered cap of ten and a query matching forty parties
- **WHEN** a user runs the query
- **THEN** the response is a refusal naming the cap and holds no party
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Party\PartySearchServiceTest::testABroadSearchIsRefusedNotTruncated

#### Scenario: the refused attempt is on the trail

- **GIVEN** the refusal above
- **WHEN** an administrator reads the audit trail
- **THEN** one entry names the actor, the query and the cap
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Party\PartySearchServiceTest::testTheRefusedAttemptIsOnTheTrail

### Requirement: A party schema may declare a shipped profile

OpenRegister SHALL ship named party profiles, each a set of optional JSON Schema properties, and SHALL ship the
profile `registered-organisation` with the properties `legalStatus`, `statutoryName`, `statutorySeat`,
`incorporatedOn`, `registeredOn`, `deregisteredOn`, `financialYearEnd`, `employees`, `activityCodes`,
`establishments`, `officers`, `beneficialOwners` and `relatedOrganisations`. No profile property SHALL be required.

A party schema MAY declare `x-openregister-party.profile` with a profile's name. When the schema is saved, OpenRegister
SHALL report every profile property the schema does not declare and every one it declares with another type, naming
the property by its path, including properties of array items and nested objects. It SHALL report a profile name it
does not ship. The report SHALL be a warning: the schema SHALL be saved and its party annotation SHALL stay in effect.

#### Scenario: A schema that carries the profile saves without a warning

- **GIVEN** a party schema of kind `organisation` declaring `profile: "registered-organisation"`
- **AND** the schema declares every property of the profile with the profile's types
- **WHEN** the schema is saved
- **THEN** the party annotation check reports nothing
- @e2e exclude a schema-save check with no screen of its own; asserted by phpunit:Service\Party\PartyProfileTest::testASchemaCarryingTheProfileHasNoDepartures (an organisation party schema declaring `profile: "registered-organisation"` with every profile property at its type validates with no error)

#### Scenario: A drifted officer field is named by its path

- **GIVEN** a party schema declaring `profile: "registered-organisation"`
- **AND** its `officers` items declare `since` as an integer
- **WHEN** the schema is saved
- **THEN** the check reports `party.profile-type-mismatch` naming `officers[].since`
- **AND** the schema is saved with its party annotation
- @e2e exclude covered by tests/Unit/Service/Party/PartyProfileTest.php::testDeparturesAreNamedByPath (phpunit), which asserts the check reports `party.profile-type-mismatch` naming `officers[].since`

#### Scenario: A missing profile property is named

- **GIVEN** a party schema declaring `profile: "registered-organisation"` without a `beneficialOwners` property
- **WHEN** the schema is saved
- **THEN** the check reports `party.profile-missing-property` naming `beneficialOwners`
- @e2e exclude covered by tests/Unit/Service/Party/PartyProfileTest.php::testDeparturesAreNamedByPath (phpunit)

#### Scenario: An unknown profile is named

- **GIVEN** a party schema declaring `profile: "chamber"`
- **WHEN** the schema is saved
- **THEN** the check reports `party.unknown-profile` naming `chamber`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Party\PartyProfileTest::testAnUnknownProfileIsNamed

#### Scenario: Adding the profile to an existing schema is compatible

- **GIVEN** a live party schema without the profile's properties
- **WHEN** an app adds the profile's properties to it
- **THEN** the schema diff classifies every change as compatible, because no profile property is required and no
  existing property changes
- @e2e exclude covered by tests/Unit/Service/Party/PartyProfileSchemaDiffTest.php::testAddingTheProfileToAnExistingSchemaIsCompatible (phpunit), which diffs a live schema against itself plus the shipped profile's properties and asserts the classification is compatible, every change an addition, and (in the second test) that requiring a profile property is what would make it breaking
