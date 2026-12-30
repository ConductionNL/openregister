## ADDED Requirements

### Requirement: A request body that is not valid JSON is refused

A write to an object whose body is declared as JSON but does not decode MUST be refused with HTTP 400 before anything is written. A required property missing from a valid body MUST be reported by validation, and a database error MUST NOT reach the client verbatim.

#### Scenario: A body that is not valid JSON is refused before anything is written
- GIVEN a schema with a required string property `slug`
- WHEN a client POSTs `{"slug": "the-slug", "link": "https://example.com",}` to `/api/objects/{register}/{schema}` with `Content-Type: application/json`
- THEN the answer is 400 with a message saying the body is not valid JSON
- AND no object is created

#### Scenario: The same holds for an update
- GIVEN an existing object
- WHEN a client sends a PUT or PATCH to it with a body that is not valid JSON
- THEN the answer is 400 with the same message, and the object is unchanged

#### Scenario: A missing required property is a validation error
- GIVEN the same schema, with hard validation on (the default)
- WHEN a client POSTs a valid JSON body without `slug`
- THEN the answer is the validation error that names `slug`, not a database error
- AND with hard validation off, the property is left to the column's NOT NULL, which answers through the database-error scenario below

#### Scenario: A database error is never returned verbatim
- GIVEN a write that fails in the database
- WHEN the controller answers
- THEN the body carries a generic message, the SQL text and row values go only to the log, and the status is not 403
