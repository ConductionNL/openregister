# graphql-api Specification (delta)

## MODIFIED Requirements

### Requirement: Custom scalar types MUST map to OpenRegister property formats

GraphQL MUST expose custom scalars matching the JSON Schema format annotations that `TypeMapperHandler.mapPropertyToGraphQLType()` uses for type resolution. Six custom scalar classes MUST be implemented in `lib/Search/Service/GraphQL/Scalar/`.

#### Scenario: DateTime scalar
@e2e exclude a pure data rule (DateTime scalar ISO 8601 serialisation and accepted parse formats) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property with `type: "string", format: "date-time"` or `format: "date"`
- **WHEN** the GraphQL type is generated
- **THEN** the field MUST use the `DateTimeType` scalar (name: `DateTime`)
- **AND** serialization MUST output ISO 8601 format via `DateTimeInterface::ATOM`
- **AND** parsing MUST accept three formats: `ATOM` (`2025-01-15T10:30:00+00:00`), `Y-m-d\TH:i:s`, and `Y-m-d`
- **AND** invalid date strings MUST throw a `GraphQL\Error\Error`

#### Scenario: UUID scalar
@e2e exclude a pure data rule (UUID scalar mapping and v4 validation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property with `type: "string", format: "uuid"`
- **WHEN** the GraphQL type is generated
- **THEN** the field MUST use the `UuidType` scalar that validates UUID v4 format
- **AND** the `id` argument on single-object queries MUST accept UUID values

#### Scenario: Email scalar
@e2e exclude a pure data rule (Email scalar mapping and RFC 5321 validation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property with `type: "string", format: "email"`
- **WHEN** the GraphQL type is generated
- **THEN** the field MUST use the `EmailType` scalar that validates RFC 5321 format
- **AND** invalid email values in mutations MUST produce a validation error

#### Scenario: URI scalar
@e2e exclude a pure data rule (URI scalar mapping for uri/url formats) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property with `type: "string", format: "uri"` or `format: "url"`
- **WHEN** the GraphQL type is generated
- **THEN** the field MUST use the `UriType` scalar

#### Scenario: JSON scalar for unstructured data
@e2e exclude a pure data rule (JSON scalar mapping for generic objects and mixed arrays) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property with `type: "object"` without `$ref` (generic object)
- **OR** a schema property with `type: "array"` containing mixed items
- **WHEN** the GraphQL type is generated
- **THEN** the field MUST use the `JsonType` scalar that accepts arbitrary JSON

#### Scenario: File fields are typed as strings
@e2e exclude a pure data rule (a property without a listed format maps to String on output and input) with no screen of its own; asserted by PHPUnit (`TypeMappingGoldenTest`, the `string` and `unknown format` cases)
- **GIVEN** a schema property that holds a file, typed `type: "string"` without a format the mapper lists
- **WHEN** the GraphQL type is generated
- **THEN** the field MUST use the built-in `String` type for output and for input, carrying the file reference
- **AND** no `UploadType` scalar exists; GraphQL does not upload file content, which goes through the REST file endpoints

### Requirement: The GraphQL endpoint MUST include an interactive GraphiQL explorer

A GraphiQL IDE MUST be served at `/api/graphql/explorer` for developers to explore the schema and test queries. `GraphQLController.explorer()` MUST answer the `graphqlExplorer` template, which mounts the GraphiQL bundle shipped with the app.

#### Scenario: Access GraphQL IDE
@e2e tests/e2e/ci/api-explorer.spec.ts
- **GIVEN** an administrator navigates to `/api/graphql/explorer`
- **WHEN** `GraphQLController.explorer()` is called
- **THEN** a `TemplateResponse` for the app's `graphqlExplorer` template MUST be returned with no parameters
- **AND** the template MUST load the bundled `graphqlExplorer` entry script and MUST NOT contain a `<script>` tag or an `https://` address
- **AND** GraphiQL, React and the editor workers MUST all come from the app's own bundle, so no request leaves the instance

#### Scenario: Content Security Policy for explorer
@e2e exclude a policy header (the directives of the explorer response) with no screen of its own; asserted by PHPUnit (`GraphQLControllerExplorerTest::testThePolicyAllowsNoOutsideOrInlineScript`), and the e2e run shows the page works under it
- **GIVEN** the explorer is bundled with the app
- **WHEN** `explorer()` sets the Content Security Policy
- **THEN** the policy MUST be Nextcloud's default plus `worker-src 'self'` for the editor workers
- **AND** it MUST NOT name `unpkg.com`, allow `'unsafe-inline'` in `script-src`, or allow `'unsafe-eval'`

#### Scenario: Explorer endpoint security
@e2e exclude a security property (explorer requires login while POST /api/graphql is public with CORS) with no screen of its own; asserted by PHPUnit
- **GIVEN** the explorer serves a full HTML page
- **THEN** the endpoint MUST require an administrator (no `@NoAdminRequired`, no `@PublicPage`), because the explorer runs any query the administrator types
- **AND** the GraphQL execution endpoint (`POST /api/graphql`) MUST be public (`@PublicPage`, `@CORS`) to support both authenticated and anonymous queries based on schema permissions
