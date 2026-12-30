## ADDED Requirements

### Requirement: A schema update that echoes the stored version does not pin it

A schema update MUST treat a `version` in its body as pinned only when that version differs from the stored version. When the body carries the stored version, or no version, the next version MUST be computed from the classified change: major for a breaking change, minor for an added optional property, patch otherwise.

#### Scenario: An acknowledged breaking change raises the major version
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a schema at version 0.0.11
- WHEN it is updated with a breaking change and `acknowledgeBreaking=true`, without a `version` in the body
- THEN the stored version MUST be 1.0.0

#### Scenario: A body that echoes the stored version still raises the major version
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a schema at version 0.0.11
- WHEN a client sends back the full schema it read, including `version: "0.0.11"`, with an acknowledged breaking change
- THEN the stored version MUST be 1.0.0

#### Scenario: A different version in the body is kept
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a schema at version 0.0.11
- WHEN an update carries `version: "3.0.0"`
- THEN the stored version MUST be 3.0.0
