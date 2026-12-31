## ADDED Requirements

### Requirement: The read-back leaves a field to the change that wrote it (REQ-EXS-006a)

When the install reads back an object it created, it SHALL NOT compare a declared path (or a path below it) that a recorded change of the same install wrote on that object; the change's own read-back SHALL prove that path instead. Every other declared path SHALL still be compared.

#### Scenario: A field the set's own change wrote is not reported lost
@e2e exclude installer read-back with no screen; asserted by phpunit:Service\ExampleSet\ExampleSetInstallerTest::testAFieldTheSetsOwnChangeWroteIsNotReportedLost
- **GIVEN** a set that creates an object with `status: draft` and a change that sets its `status` to `active`
- **WHEN** the set is installed
- **THEN** `status` is not named as not kept and the install exits 0

#### Scenario: The change's value is still proven
@e2e exclude installer read-back with no screen; asserted by phpunit:Service\ExampleSet\ExampleSetInstallerTest::testAChangedFieldThatIsNotKeptIsStillReportedThroughTheChange
- **GIVEN** the same set, and the stored `status` is not the one the change wrote
- **WHEN** the install reads back
- **THEN** the change names `status` as not kept, and the object's own line does not repeat it

#### Scenario: Other declared fields are still checked
@e2e exclude installer read-back with no screen; asserted by phpunit:Service\ExampleSet\ExampleSetInstallerTest::testAFieldNoChangeTouchedIsStillReportedLost
- **GIVEN** the same set, and the stored `title` differs from the declared one
- **WHEN** the install reads back
- **THEN** `title` is named as not kept
