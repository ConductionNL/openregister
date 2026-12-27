## ADDED Requirements

### Requirement: An update cannot clear a required property that has a default
An update that sends null or an empty string for a property that is in the schema's `required` list and declares a `default` SHALL be refused with a validation error that names the property. A create SHALL still treat an empty value as "use the default", as `defaultBehavior` says.

#### Scenario: Empty string on update is refused
- **GIVEN** a schema whose `required` names a property that also has a `default`
- **WHEN** an existing object is updated with that property sent as an empty string
- **THEN** the save is refused and the error names the property

#### Scenario: Null on update is refused
- **GIVEN** the same schema
- **WHEN** an existing object is updated with that property sent as null
- **THEN** the save is refused and the error names the property

#### Scenario: Left out on update keeps the value
- **GIVEN** the same schema
- **WHEN** an update leaves the property out
- **THEN** the save is not refused for that property
