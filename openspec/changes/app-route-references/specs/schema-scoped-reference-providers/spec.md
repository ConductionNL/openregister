## MODIFIED Requirements

### Requirement: AbstractSchemaReferenceProvider MUST only match and resolve references belonging to its configured schema

`matchReference()` and `resolveReference()` SHALL reuse OpenRegister's existing URL-parsing and rich-preview-building logic for hash-routed, API, and direct-route object URLs, and for the app routes declared under the `app-route-references` capability. After parsing a candidate URL, the parsed register id and schema id MUST be compared against the instance's configured pair. When they do not match, `matchReference()` SHALL return `false` and `resolveReference()` SHALL return `null`, even though the URL is a syntactically valid OpenRegister object reference. When they match but the caller may not read the object, or the object does not exist, `resolveReference()` SHALL return the `conduction-no-access` card defined by `app-route-references`, identical for both cases.

#### Scenario: URL for the configured schema matches
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema-scoped provider configured for register 5, schema 12
- **WHEN** `matchReference()` receives an OpenRegister object URL parsing to register 5, schema 12
- **THEN** it SHALL return `true`

#### Scenario: URL for a different schema does not match
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema-scoped provider configured for register 5, schema 12
- **WHEN** `matchReference()` receives a syntactically valid OpenRegister object URL parsing to register 5, schema 20
- **THEN** it SHALL return `false`
- **AND** `resolveReference()` for the same URL SHALL return `null`

#### Scenario: Resolved reference reuses the shared preview-formatting behavior
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema-scoped provider configured for register 5, schema 12, and a matching object URL for an object the caller may read
- **WHEN** `resolveReference()` is called
- **THEN** the returned `IReference` SHALL carry the same rich-object shape (title, description, schema, register, url, icon_url, updated, properties) that the generic `ObjectReferenceProvider` produces for the same object
- **AND** an object the caller may not read (RBAC failure) SHALL cause `resolveReference()` to return the `conduction-no-access` card without leaking object metadata, matching the generic provider's behavior
