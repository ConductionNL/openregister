# flow-expression-extensions (delta)

## ADDED Requirements

### Requirement: Mappings can read the e-mail address of an account

The mapping language SHALL offer `userEmail(id)`. It SHALL answer the e-mail address of the enabled account with that id. For an unknown id, a disabled account, an account without an e-mail address, or a value that is not an id, it SHALL answer null and SHALL NOT fail the mapping. The function SHALL be contributed through the mapping function seam, so the sandbox allowlists it. A mapping that does not call `userEmail` SHALL render as before.

#### Scenario: An account's address is read

- **GIVEN** an account `anna` with an e-mail address
- **WHEN** a mapping renders `{{ userEmail('anna') }}`
- **THEN** it renders that address
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (MappingUserResolverTest)

#### Scenario: No address or no account gives null

- **GIVEN** an account without an e-mail address, or no account by that id
- **WHEN** a mapping calls `userEmail(id)`
- **THEN** it gives null and the mapping does not fail
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (MappingUserResolverTest)

#### Scenario: A mapping without userEmail is unchanged

- **GIVEN** a mapping that does not use `userEmail`
- **WHEN** it runs
- **THEN** its output is unchanged
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (MappingUserResolverTest)
