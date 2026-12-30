## MODIFIED Requirements

### Requirement: A seed object follows its shipped content, not only its version

The hash the app-level fast-skip compares SHALL cover the configuration's `components` and its `x-openregister.seedData`, so a change to the seed data alone is imported. A configuration unchanged in every part SHALL still take the fast skip.

#### Scenario: only the seed data changed
- **GIVEN** a configuration imported before, with the same version and the same `components`, whose `x-openregister.seedData` now holds one more object
- **WHEN** the configuration is imported again without `force`
- **THEN** the import is not skipped, and the new seed object is created

#### Scenario: nothing changed
- **GIVEN** the same configuration, unchanged in every part
- **WHEN** it is imported again without `force`
- **THEN** the fast skip still fires and no component or seed is written
