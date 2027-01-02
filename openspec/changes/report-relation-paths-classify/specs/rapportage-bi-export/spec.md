# Delta: rapportage-bi-export

## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates
A condition, a `classify` rule and a `rows` section MUST be able to read a field of a related object as `<relation>.<field>`. The related objects MUST be read once per section with the reader's own rights, before the rules run.

#### Scenario: Target from a related object
- **GIVEN** cases that relate through `caseType` to a case type holding `normDays`
- **WHEN** a classify rule compares `days` with `caseType.normDays`
- **THEN** each case MUST be judged against the `normDays` of its own case type

#### Scenario: Missing relation in a rule
- **GIVEN** a case whose `caseType` is empty, missing or not readable by the user
- **WHEN** a classify rule reads `caseType.normDays`
- **THEN** the comparison MUST be false for that case
- **AND** no field of the related object MUST appear in any output
