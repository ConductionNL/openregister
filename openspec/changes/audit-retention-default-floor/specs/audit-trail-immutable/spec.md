## MODIFIED Requirements

### Requirement: Audit entries are kept at least ten years by default

Every finite audit expiry MUST be at least `audit.domainRetentionFloor` after the row's creation, `P10Y` unless an administrator lowered it with a recorded reason. Indefinite retention (legal hold, `bewaren`) and longer periods are unchanged.

#### Scenario: A one-year schema keeps its audit row ten years
- **GIVEN** a register without `auditRetention` and a schema whose retention is one year
- **WHEN** an audit row for its object is written
- **THEN** its expiry is at least ten years after its creation

#### Scenario: Legal hold stays indefinite
- **GIVEN** an object under legal hold or with `bewaren`
- **WHEN** an audit row is written
- **THEN** it stays indefinite

#### Scenario: A longer period still applies
- **GIVEN** a retention of twenty years
- **WHEN** an audit row is written
- **THEN** the twenty-year period applies

#### Scenario: Lowering the floor needs a reason
- **GIVEN** an administrator sets the floor below `P10Y` without a reason
- **WHEN** the setting is stored
- **THEN** it is refused
