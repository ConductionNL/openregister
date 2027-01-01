## ADDED Requirements

### Requirement: A demo import onto installed registers MUST fill their own schemas

A configuration whose `x-openregister.type` is `mock` and whose registers all already exist MUST resolve each schema it ships among those registers' own schemas by slug. It MUST NOT create or update a schema and MUST NOT write the registers. A schema slug the registers do not hold MUST be reported as skipped and its objects MUST NOT be imported. A `mock` configuration naming a register that does not exist MUST import as any other configuration.

#### Scenario: Demo data under the app's demo id
- **GIVEN** app `filinq` installed register `filinq` with schemas `template` and `document`
- **WHEN** its mock configuration for register `filinq` is imported under app id `filinq.demo`
- **THEN** no schema MUST be created, the register's schema list and version MUST be unchanged, and its objects MUST be saved in the app's own `template` and `document` schemas
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerMockImportTargetTest}

#### Scenario: A slug the register does not hold
- **GIVEN** the same register and a mock configuration that also ships schema `unknownThing`
- **WHEN** it is imported
- **THEN** `unknownThing` MUST NOT be created, MUST count as one skipped schema, and its objects MUST NOT be imported
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerMockImportTargetTest}

#### Scenario: Demo data with a register of its own
- **GIVEN** no register `petstore-demo` exists
- **WHEN** a mock configuration for register `petstore-demo` is imported
- **THEN** the register and its schemas MUST be created as for any configuration
- @e2e exclude {backend import path with no screen of its own; covered by ImportHandlerMockImportTargetTest}
