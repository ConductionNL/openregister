---
status: done
---

# Platform share provider

## Purpose

Synced from change `platform-share-provider` (archived 2026-12-05).

## Requirements

### Requirement: An object share is a Nextcloud share (REQ-PSH-001)

The system SHALL make an object share a share the platform share
manager already knows: the core folder share on the object's folder. It
appears in shared with you and carries expiry and note. A share made on
that folder through the platform surface SHALL pass the object gate first.
No second share provider and no store of its own. A schema SHALL declare
whether its objects are shareable this way.

#### Scenario: a shared case appears where shares appear

- **GIVEN** a schema declaring its objects shareable and an object shared with a colleague
- **WHEN** the colleague opens their shares
- **THEN** the object is listed

#### Scenario: one model, one answer

- **GIVEN** a share created through the platform surface
- **WHEN** the object's own share list is read
- **THEN** the same share is there, once

#### Scenario: an opted-out schema is not offered

- **GIVEN** a schema declaring nothing
- **WHEN** a user opens the platform sharing surface for one of its objects
- **THEN** sharing is not offered
- @e2e exclude covered by tests/Unit/Listener/PlatformShareRoutingListenerTest.php::testAnOptedOutSchemaIsNotOffered (phpunit)

### Requirement: Permission bits map explicitly and an unmapped bit is refused (REQ-PSH-002)

The platform's permission bits SHALL map explicitly onto object verbs. A
bit with no meaning for an object SHALL be refused, naming the bit, rather
than being accepted and ignored.

#### Scenario: a read share grants reading and nothing else

- **GIVEN** a share created with the read bit
- **WHEN** the recipient attempts an update
- **THEN** it is refused
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Sharing\PlatformSharePermissionsTest::testTheReadBitGrantsReadingAndNothingElse

#### Scenario: a meaningless bit is refused loudly

- **GIVEN** a share request carrying a bit that maps to no object verb
- **WHEN** it is created
- **THEN** it is refused, naming the bit
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Sharing\PlatformSharePermissionsTest::testAMeaninglessBitIsRefusedNamingIt, phpunit:Service\Sharing\PlatformShareGateTest::testAnUnmappedBitIsRefusedBeforeAnythingIsWritten (refused before anything is written) and phpunit:Listener\PlatformShareRoutingListenerTest::testAnUnmappedBitIsRefusedNamingTheBit (the creation request is refused with the bit named)
