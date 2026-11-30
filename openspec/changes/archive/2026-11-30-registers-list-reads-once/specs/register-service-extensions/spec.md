# register-service-extensions

## ADDED Requirements

### Requirement: The registers list with stats reads its schemas and audit totals once

A list of registers asked with `_extend[]=schemas` and `_extend[]=@self.stats`
SHALL read the schemas of its registers once per request, for the per-schema
object counts and the schema expansion alike. For an administrator it SHALL read
the audit totals of its registers with one grouped query. When that query fails,
each register SHALL be counted on its own. The answer SHALL be the same as before.

#### Scenario: the Registers page on a fleet install
- **GIVEN** 35 registers with 529 schemas
- **WHEN** an administrator lists the registers with schemas and stats
- **THEN** the schemas SHALL be read once, not twice
- **AND** the audit totals SHALL come from one statement, not one per register
- @e2e exclude {read counts have no screen; covered by RegisterSerializerWarmCacheTest, RegistersControllerTest and the live byte comparison}

#### Scenario: a non-admin lists the registers with stats
- **WHEN** a signed-in non-admin lists the registers with stats
- **THEN** no audit trail SHALL be read and each register's audit totals SHALL be zero
- @e2e exclude {covered by RegistersControllerTest}
