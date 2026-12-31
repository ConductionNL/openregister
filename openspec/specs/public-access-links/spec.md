# public-access-links Specification

## Purpose

TBD - created by archiving change access-by-link-not-by-account. Update Purpose after archive.

## Requirements

### Requirement: A publication link opens one object, view or file as its own principal (REQ-ABL-001)

The system SHALL mint a link that opens one object, one saved view or one
file without an account. The link SHALL carry a random anchor that cannot
be derived from the subject's identifier, and SHALL resolve a principal
that is the link itself rather than any user.

#### Scenario: a besluitenlijst is published from the record

- **GIVEN** a saved view of published decisions
- **WHEN** a link is minted for it and opened by somebody with no account
- **THEN** the view is served

#### Scenario: knowing the case number is not knowing the link

- **GIVEN** an object with a known identifier
- **WHEN** a link anchor is constructed from that identifier
- **THEN** it resolves to nothing
- @e2e exclude covered by tests/Unit/Service/Sharing/AccessLinkServiceTest.php::testAnAnchorConstructedFromTheSubjectResolvesToNothing and tests/Unit/Service/Sharing/AccessLinkServiceTest.php::testTheAnchorIsDrawnFromTheSecureRandomAndNotFromTheSubject (phpunit)

### Requirement: A link declares its capabilities, carries an expiry and may carry a password (REQ-ABL-002)

A link SHALL declare which capabilities its holder has, from read, comment
and upload, defaulting to read only. Anything not declared SHALL be
refused. A link SHALL carry an expiry and SHALL be refused without one. A
link MAY carry a password, checked at use.

#### Scenario: an adviser may read and comment, and not upload

- **GIVEN** a link declaring read and comment
- **WHEN** the holder tries to upload a file
- **THEN** it is refused
- @e2e exclude covered by tests/Unit/Controller/AccessLinkControllerTest.php::testAnAdviserWhoMayReadAndCommentMayNotUpload (phpunit)

#### Scenario: a link without an end date is not minted

- **GIVEN** a mint request carrying no expiry
- **WHEN** it is submitted
- **THEN** it is refused, naming the requirement
- @e2e exclude covered by tests/Unit/Service/Sharing/AccessLinkServiceTest.php::testAMintWithNoExpiryIsRefusedNamingTheRequirement and tests/Unit/Controller/AccessLinkControllerTest.php::testMintingRefusesAndNamesTheRequirementItRefusedOn (phpunit)

#### Scenario: a forwarded link still asks

- **GIVEN** a link carrying a password
- **WHEN** it is opened without the password
- **THEN** the content is not served
- @e2e exclude covered by tests/Unit/Controller/AccessLinkControllerTest.php::testAForwardedLinkStillAsksForItsPassword (phpunit)

### Requirement: A revoked or expired link answers 404, and every use is recorded (REQ-ABL-003)

A revoked, expired or disabled link SHALL answer 404 rather than a refusal
or a reduced page. Every use of a link SHALL be written to the audit trail
with the link, the act, the time and the calling address.

#### Scenario: revocation is immediate and silent

- **GIVEN** a link that is revoked
- **WHEN** it is opened
- **THEN** the response is 404 and reveals nothing about the record
- @e2e exclude covered by tests/Unit/Controller/AccessLinkControllerTest.php::testAnUnknownRevokedOrExpiredAnchorAnswersTheSame404, tests/Unit/Controller/AccessLinkControllerTest.php::testThe404RevealsNothingAboutTheRecord and tests/Unit/Service/Sharing/AccessLinkServiceTest.php::testARevokedAnchorResolvesToNothing (phpunit)

#### Scenario: a wrong publication can be reconstructed

- **GIVEN** a link used four times
- **WHEN** the audit trail is read
- **THEN** four entries name the link, the act, the time and the address
- @e2e exclude an audit write with no screen of its own; asserted by phpunit:Service\Audit\AccessLinkUseRecorderTest::testALinkUsedFourTimesLeavesFourEntriesNamingTheLinkTheActAndTheAddress (four uses write four entries, each naming the link, the act and the calling address; seen red with the address left out); the time is the audit entry's own created stamp, set when the entry is written

### Requirement: A link never sees past the object's own rules (REQ-ABL-004)

A link's reads SHALL apply the same property visibility, field-level rules
and timeline entry visibility as any other read. A hidden property, an
internal entry and a file the object does not carry SHALL NOT be served
through a link.

#### Scenario: an internal note stays internal

- **GIVEN** an object with one internal and one public timeline entry
- **WHEN** it is read through a publication link
- **THEN** only the public entry is served

#### Scenario: a hidden property stays hidden

- **GIVEN** a schema hiding a property
- **WHEN** the object is read through a link
- **THEN** the property is absent

### Requirement: Whoever may publish a subject sees and revokes every link on it (REQ-ABL-005)

A caller who may mint a link over a subject MUST be able to list every link on
that subject, whoever minted it, and revoke any of them. A caller who may not
mint over the subject MUST get the same 404 a mint would give. A link somebody
else minted MUST be listed without its anchor. Without a named subject, listing
and revoking MUST stay limited to the caller's own links.

#### Scenario: a manager sees and ends a member's link

- GIVEN a member minted a read link over a shared view
- AND the manager may publish that view
- WHEN the manager lists the links on the view
- THEN the member's link is listed with its creator and use count and without its anchor
- AND when the manager revokes it naming the view, the link answers 404 on its next use

#### Scenario: an outsider learns nothing

- GIVEN a caller who may not publish the view
- WHEN they list the links on it, or revoke one naming it
- THEN both answer 404
- @e2e exclude covered by tests/Unit/Controller/AccessLinkControllerTest.php::testACallerWhoMayNotPublishTheSubjectGets404ForItsListing and tests/Unit/Controller/AccessLinkControllerTest.php::testARevokeTheSubjectRefusesAnswers404 and tests/Unit/Service/Sharing/AccessLinkSubjectLinksTest.php::testACallerWhoMayNotPublishTheSubjectRevokesNothing (phpunit)

#### Scenario: a link on another subject stays out of reach

- GIVEN a manager who may publish view A
- WHEN they revoke a link on view B naming view A
- THEN the answer is 404 and the link stays live
- @e2e exclude {crafted API request no screen can send (the dialog names the view it lists); asserted in tests/Unit/Service/Sharing/AccessLinkSubjectLinksTest.php testALinkOnAnotherSubjectStaysLive and tests/Unit/Controller/AccessLinkControllerTest.php testARevokeTheSubjectRefusesAnswers404; API checks belong in Newman}
