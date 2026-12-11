# party-model Delta

## ADDED Requirements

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
- @e2e exclude {save-time validator, covered by unit tests}

#### Scenario: A drifted officer field is named by its path

- **GIVEN** a party schema declaring `profile: "registered-organisation"`
- **AND** its `officers` items declare `since` as an integer
- **WHEN** the schema is saved
- **THEN** the check reports `party.profile-type-mismatch` naming `officers[].since`
- **AND** the schema is saved with its party annotation
- @e2e exclude {save-time validator, covered by unit tests}

#### Scenario: A missing profile property is named

- **GIVEN** a party schema declaring `profile: "registered-organisation"` without a `beneficialOwners` property
- **WHEN** the schema is saved
- **THEN** the check reports `party.profile-missing-property` naming `beneficialOwners`
- @e2e exclude {save-time validator, covered by unit tests}

#### Scenario: An unknown profile is named

- **GIVEN** a party schema declaring `profile: "chamber"`
- **WHEN** the schema is saved
- **THEN** the check reports `party.unknown-profile` naming `chamber`
- @e2e exclude {save-time validator, covered by unit tests}

#### Scenario: Adding the profile to an existing schema is compatible

- **GIVEN** a live party schema without the profile's properties
- **WHEN** an app adds the profile's properties to it
- **THEN** the schema diff classifies every change as compatible, because no profile property is required and no
  existing property changes
- @e2e exclude {schema diff behaviour, covered by the profile's own test that it requires nothing}
