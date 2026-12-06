## MODIFIED Requirements

### Requirement: An install proves what arrived (REQ-EXS-006)

After writing, the loader SHALL read every object it created in this run back from the instance and compare it with what it sent, and SHALL check that every recorded account, group and membership exists. The command SHALL exit 0 when everything declared is on the instance, 1 when nothing was written (refused set, check failure, foreign account) and 2 when something is missing or was not kept, naming each. An object whose read back failed (anything but "it does not exist") SHALL be named as missing together with the read's error.

#### Scenario: A key the schema drops is named
- **GIVEN** an object whose declared key the schema does not keep
- **WHEN** the install reads it back
- **THEN** the output SHALL name the object and the key, and the command SHALL exit 2

#### Scenario: A failed read back names its error
- **GIVEN** an object the install wrote whose read back fails with an error
- **WHEN** the install proves what arrived
- **THEN** the output SHALL name the object as missing with the read's error, and the command SHALL exit 2
