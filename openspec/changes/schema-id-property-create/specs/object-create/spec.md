## ADDED Requirements

### Requirement: A schema's own id property is data, not the object identifier

When a schema defines a property named `id`, creating or updating an object SHALL treat the top-level `id` as that property's value and SHALL NOT use it as the object's identifier or write the object's UUID into the property's column.

#### Scenario: A schema with an integer id property accepts a new object
- **GIVEN** a schema with a property `id` of type integer
- **WHEN** a client posts an object with an `id` value to `/objects/{register}/{schema}`
- **THEN** the object is created, `@self.id` is its UUID and `id` is the posted integer

#### Scenario: The same schema accepts an object without id
- **GIVEN** the same schema
- **WHEN** a client posts an object without an `id` field
- **THEN** the object is created without a database error

#### Scenario: A database error is not answered as 403
- **GIVEN** a create that fails in the database for a reason unrelated to access control
- **WHEN** the API answers
- **THEN** the status is not 403 and the body does not contain the SQL statement or its parameters
