# federated-config-sharing

## ADDED Requirements

### Requirement: An installed configuration set is tracked on a Configuration of its own

Installing a bundle of the `openregister.configset` type SHALL create a
Configuration named after the bundle (its `info.title`, `info.description` and
`info.version`, and the app in `x-openregister.app`, `openregister` when
absent) with source type `store`, and SHALL import the bundle into that
Configuration. A configuration with source type `store` SHALL NOT be treated as
a remote source.

#### Scenario: a skill set from the store is installed

- **GIVEN** a trusted store source publishes a configuration set titled `Fantasy basisregels` at version `2.1.0` for the app `larpinq`
- **WHEN** an administrator installs it
- **THEN** a Configuration `Fantasy basisregels` version `2.1.0` with source type `store` exists
- **AND** the set's objects are imported into it

#### Scenario: a bundle without info still installs

- **GIVEN** a configuration-set bundle with no `info` block
- **WHEN** it is installed
- **THEN** it is tracked on a Configuration titled `Installed configuration set` at version `1.0.0`
