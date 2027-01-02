# platform-user-migration Specification

## Purpose

When a user moves to another Nextcloud instance, Nextcloud's user migration export carries their OpenRegister habits with them: saved views, watches, notification preferences and the metadata of their personal tokens. Objects and secrets stay with the organisation, and an import restores what the target can hold and reports the rest.

## Requirements

### Requirement: A user's personal state is exported and imported (REQ-PUM-001)

The system SHALL register a user migrator that exports, for one user,
their saved views, favourites and recents, watches, notification
preferences and overrides, personal token metadata without secret values,
and their own notes and timeline entries as a readable archive. Import
SHALL restore what the target instance can hold.

#### Scenario: a caseworker's habits move with them

- **GIVEN** a user with saved views, favourites and watches
- **WHEN** their account is exported and imported into another instance holding the same registers
- **THEN** the saved views, favourites and watches are present

#### Scenario: token values do not travel

- **GIVEN** a user holding personal API tokens
- **WHEN** their account is exported
- **THEN** the export names the tokens and carries no secret value
- @e2e exclude covered by tests/Unit/Service/UserMigration/PersonalStateMigratorTest.php::testFeedTokenDetailsAreExportedWithoutTheirValue (phpunit), which asserts the exported tokens are exactly their details, no secret value is written and `secretsIncluded` is false

### Requirement: Objects are not exported, and both ends say so (REQ-PUM-002)

The migrator SHALL NOT export objects. The export SHALL carry a manifest
naming what it contains and stating that objects were not included. The
import SHALL write a report naming anything it could not restore, and
SHALL NOT create a register or schema that the export referenced but the
target does not hold.

#### Scenario: a leaver's export is not a bulk extraction

- **GIVEN** a user who may read ten thousand objects
- **WHEN** their account is exported
- **THEN** the export holds no object, and its manifest says so
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\UserMigration\PersonalStateMigratorTest::testTheExportHoldsNoObjectAndItsManifestSaysSo

#### Scenario: an unrestorable view is reported, not invented

- **GIVEN** an export holding a saved view over a register the target does not have
- **WHEN** it is imported
- **THEN** the view is not created and the import report names it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\UserMigration\PersonalStateMigratorTest::testWhatTheTargetCannotHoldIsReportedAndNotCreated
