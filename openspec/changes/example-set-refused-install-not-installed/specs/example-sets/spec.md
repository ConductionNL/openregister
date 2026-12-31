## ADDED Requirements

### Requirement: Only a set that wrote its own data reads as installed

`openregister:example-set:list` and the admin API's `loaded` flag SHALL read a set as installed only when its install
record holds something of the set's own (an account, group, object or any other part beyond its prerequisites). The
prerequisites an install makes ready before it checks the set (the required registers it imported and the cast's
organisations it created) SHALL NOT make a set read as installed; the list SHALL name them as kept.

#### Scenario: A refused install is not listed as installed
- **GIVEN** an example set whose install is refused because cast accounts already exist and are not adopted
- **AND** the install imported the set's required registers before the refusal
- **WHEN** the install command ends
- **THEN** it SHALL exit non-zero
- **AND** `example-set:list` SHALL NOT read the set as installed
- **AND** the list SHALL name the prerequisite registers the install kept
- @e2e exclude {no screen: the install and list run only as occ commands; asserted by ExampleSetListCommandBehaviourTest::testARefusedInstallThatKeptItsPrerequisitesIsNotInstalled and ExampleSetRecordInstalledTest}

#### Scenario: A set that installed reads installed
- **GIVEN** an example set that installed its accounts and objects
- **WHEN** I run `example-set:list`
- **THEN** it SHALL read "installed", as before
- @e2e exclude {no screen: the list runs only as an occ command; asserted by ExampleSetListCommandBehaviourTest::testEachSetIsListedWithItsStateAndApps and ExampleSetRecordInstalledTest}
