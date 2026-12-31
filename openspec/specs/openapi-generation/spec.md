---
status: done
---

# OpenAPI Generation

## Purpose

Auto-generate OpenAPI 3.1.0 specifications from register and schema definitions stored in OpenRegister, producing complete API documentation that covers every CRUD endpoint, query parameter, authentication scheme, and response model. The generated spec MUST be downloadable in JSON and YAML formats, serveable via an interactive Swagger UI, and MUST regenerate automatically when schemas change so that documentation never drifts from the live API surface. The generation pipeline MUST also support NL API Design Rules compliance markers for Dutch government API interoperability.

**Source**: Gap identified in cross-platform analysis; developer experience improvement. Competitors Strapi (`@strapi/openapi`) and Directus both auto-generate OpenAPI specs from their data models. NocoDB exposes a Swagger endpoint per base.

## Requirements

### Requirement: The system MUST auto-generate OpenAPI 3.1.0 specs from register/schema definitions
Each register MUST have an automatically generated OpenAPI 3.1.0 specification reflecting all schemas belonging to that register, their properties, and all available CRUD operations. The generation MUST be driven by `OasService::createOas()` reading from `RegisterMapper` and `SchemaMapper`, using `BaseOas.json` as the foundation template.

#### Scenario: Generate OpenAPI spec for a single register
@e2e exclude an HTTP contract (OpenAPI 3.1.0 JSON from GET /api/registers/{id}/oas: info, servers, paths, components) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` (id=1) exists with schemas `meldingen` and `vergunningen`
- **WHEN** `GET /api/registers/1/oas` is requested
- **THEN** the response MUST return a valid OpenAPI 3.1.0 JSON document containing:
  - `openapi`: `"3.1.0"`
  - `info.title`: `"zaken API"` (register title + " API")
  - `info.version`: the register's version string from `Register::getVersion()`
  - `info.contact` and `info.license` preserved from `BaseOas.json`
  - Paths for each schema: `GET /objects/zaken/meldingen`, `POST /objects/zaken/meldingen`, `GET /objects/zaken/meldingen/{id}`, `PUT /objects/zaken/meldingen/{id}`, `DELETE /objects/zaken/meldingen/{id}`
  - Matching paths for `vergunningen`
  - Schema definitions under `components.schemas` derived from each schema's property definitions

#### Scenario: Generate combined OpenAPI spec for all registers
@e2e exclude an HTTP contract (combined OpenAPI JSON from GET /api/registers/oas) with no screen of its own; asserted by PHPUnit
- **GIVEN** registers `zaken` and `burgerzaken` both exist with schemas
- **WHEN** `GET /api/registers/oas` is requested (no register ID)
- **THEN** the response MUST return a single OpenAPI document covering all registers
- **AND** `operationId` values MUST be prefixed with the PascalCase register title (e.g., `ZakenGetAllMeldingen`, `BurgerzakenGetAllAdressen`) to ensure uniqueness across registers

#### Scenario: Register without schemas produces minimal valid spec
@e2e exclude an HTTP contract (empty paths and base components in GET /api/registers/{id}/oas for a schema-less register) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `leeg` exists but has zero schemas assigned
- **WHEN** `GET /api/registers/{leeg-id}/oas` is requested
- **THEN** the response MUST be a valid OpenAPI 3.1.0 document with empty `paths: {}` and only the base `components.schemas` (Error, PaginatedResponse, _self)

#### Scenario: Schema with empty title is excluded
@e2e exclude an OAS document-shape rule (a schema with an empty title gets no path, component or tag) in the generated OpenAPI JSON with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema exists with `title = ""` or `title = null`
- **WHEN** OAS is generated
- **THEN** that schema MUST be silently skipped (no paths, no component definition, no tag)

### Requirement: Schema property definitions MUST map correctly to OpenAPI types
Every property defined in an OpenRegister schema MUST be translated to a valid OpenAPI 3.1.0 schema definition. The mapping MUST handle all JSON Schema types, format annotations, enumerations, composition keywords, and nested structures. Property sanitization is performed by `OasService::sanitizePropertyDefinition()`.

#### Scenario: Basic property type mapping
@e2e exclude an OAS document-shape rule (schema property types mapped to OpenAPI component types) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with properties:
  - `title` (type: string, required: true)
  - `count` (type: integer)
  - `active` (type: boolean)
  - `tags` (type: array, items: {type: string})
  - `metadata` (type: object)
  - `score` (type: number)
- **THEN** the OpenAPI component schema MUST define:
  - `title`: `{type: "string"}`
  - `count`: `{type: "integer"}`
  - `active`: `{type: "boolean"}`
  - `tags`: `{type: "array", items: {type: "string"}}`
  - `metadata`: `{type: "object"}`
  - `score`: `{type: "number"}`

#### Scenario: Properties with format, enum, and constraints
@e2e exclude an OAS document-shape rule (format, enum and constraint keywords kept in OpenAPI components) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property `email` with `{type: "string", format: "email", maxLength: 255}`
- **AND** a property `status` with `{type: "string", enum: ["open", "closed", "pending"]}`
- **THEN** the OpenAPI output MUST preserve `format`, `enum`, `maxLength`, `minLength`, `pattern`, `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf`, `minItems`, `maxItems`, `uniqueItems`, `default`, `const`, `example`

#### Scenario: Non-array property without type gets default
@e2e exclude an OAS document-shape rule (a non-array property definition rendered as type string) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property definition that is not an array (e.g., a plain string value)
- **WHEN** OAS is generated
- **THEN** the property MUST be rendered as `{type: "string", description: "Property value"}`

#### Scenario: Internal fields are stripped from output
@e2e exclude an OAS document-shape rule (internal property keys removed by the OAS keyword whitelist) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property definition containing internal keys: `objectConfiguration`, `inversedBy`, `authorization`, `defaultBehavior`, `cascadeDelete`
- **WHEN** OAS is generated
- **THEN** only standard OpenAPI schema keywords (type, format, description, enum, $ref, allOf, etc.) MUST appear in the output
- **AND** all internal/non-OAS keys MUST be removed by the allowed-keywords whitelist

#### Scenario: System properties _self and id are injected
@e2e exclude an OAS document-shape rule (_self and id injected into every OpenAPI component schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** any schema
- **WHEN** OAS is generated
- **THEN** the component schema MUST include:
  - `_self`: `{$ref: "#/components/schemas/_self", readOnly: true}` (metadata with uuid, uri, version, register, schema, owner, updated, created)
  - `id`: `{type: "string", format: "uuid", readOnly: true}`

### Requirement: The OpenAPI spec MUST document all CRUD endpoints accurately
Every API endpoint for each register/schema combination MUST be documented with correct HTTP methods, path parameters, query parameters, request bodies, and response schemas. Endpoint generation is handled by `OasService::addCrudPaths()`.

#### Scenario: Collection endpoint (GET list)
@e2e exclude an OAS document-shape rule (query parameters and 200/400/403 responses of the generated collection GET path) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` in register `zaken`
- **THEN** the OpenAPI spec MUST document `GET /objects/zaken/meldingen` with:
  - Query parameters: `_extend`, `_filter`, `_unset`, `_search` (collection-specific), plus dynamic filter parameters for each schema property (e.g., `title`, `status`, `count`)
  - Response 200: `allOf` composing `PaginatedResponse` with `results` array of `$ref: #/components/schemas/Meldingen`
  - Response 400: Error schema for invalid query parameters
  - Response 403: Error for RBAC authorization failures (added by `applyRbacToOperation()`)

#### Scenario: Single resource endpoint (GET by ID)
@e2e exclude an OAS document-shape rule (id path parameter and 200/404 responses of the generated item GET path) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen`
- **THEN** the OpenAPI spec MUST document `GET /objects/zaken/meldingen/{id}` with:
  - Path parameter `id` (string, format: uuid, required: true)
  - Query parameters: `_extend`, `_filter`, `_unset`
  - Response 200: `$ref: #/components/schemas/Meldingen`
  - Response 404: Error schema

#### Scenario: Create endpoint (POST)
@e2e exclude an OAS document-shape rule (request body and 201/400/403 responses of the generated POST path) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen`
- **THEN** the OpenAPI spec MUST document `POST /objects/zaken/meldingen` with:
  - Request body: `application/json` referencing the schema component
  - Response 201: created object with `$ref` to schema component
  - Response 400: validation error
  - Response 403: RBAC authorization failure

#### Scenario: Update endpoint (PUT)
@e2e exclude an OAS document-shape rule (request body and 200/404/403 responses of the generated PUT path) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen`
- **THEN** the OpenAPI spec MUST document `PUT /objects/zaken/meldingen/{id}` with:
  - Path parameter `id` (string, format: uuid)
  - Request body: `application/json` referencing the schema component
  - Response 200: updated object
  - Response 404: not found
  - Response 403: RBAC authorization failure

#### Scenario: Delete endpoint (DELETE)
@e2e exclude an OAS document-shape rule (204/404/403 responses of the generated DELETE path) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen`
- **THEN** the OpenAPI spec MUST document `DELETE /objects/zaken/meldingen/{id}` with:
  - Path parameter `id` (string, format: uuid)
  - Response 204: no content
  - Response 404: not found
  - Response 403: RBAC authorization failure

### Requirement: The spec MUST document authentication and RBAC authorization
The generated spec MUST describe all supported authentication methods and dynamically map Nextcloud group-based RBAC rules to OAuth2 scopes. Implementation: `OasService::extractSchemaGroups()`, `extractGroupFromRule()`, `applyRbacToOperation()`.

#### Scenario: Security schemes from BaseOas.json
@e2e exclude an OAS document-shape rule (basicAuth and oauth2 securitySchemes from BaseOas.json) with no screen of its own; asserted by PHPUnit
- **THEN** the OpenAPI spec MUST include `components.securitySchemes` with:
  - `basicAuth`: `{type: "http", scheme: "basic"}` for Nextcloud username/password
  - `oauth2`: authorization code flow with `authorizationUrl: "/apps/oauth2/authorize"`, `tokenUrl: "/apps/oauth2/api/v1/token"`, and dynamically populated scopes

#### Scenario: RBAC groups mapped to OAuth2 scopes
@e2e exclude an OAS document-shape rule (schema RBAC groups emitted as oauth2 scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with authorization rules: `{create: ["medewerkers"], read: ["public"], update: ["medewerkers"], delete: ["admin"]}`
- **WHEN** OAS is generated
- **THEN** `components.securitySchemes.oauth2.flows.authorizationCode.scopes` MUST include:
  - `admin`: `"Full administrative access"`
  - `medewerkers`: `"Access for medewerkers group"`
  - `public`: `"Public (unauthenticated) access"`

#### Scenario: RBAC info appended to operation descriptions
@e2e exclude an OAS document-shape rule (required scopes and a 403 response added to restricted operations) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with `create` restricted to group `medewerkers`
- **WHEN** the POST operation is generated
- **THEN** the operation description MUST end with `**Required scopes:** \`admin\`, \`medewerkers\``
- **AND** a 403 response MUST be added with description `"Forbidden -- user does not have the required group membership for this action"`

#### Scenario: Property-level authorization groups are extracted
@e2e exclude an OAS document-shape rule (property-level authorization groups merged into the oauth2 scope list) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property `bsn` with `authorization: {read: ["medewerkers"], update: ["admin"]}`
- **WHEN** OAS scopes are generated
- **THEN** the `medewerkers` and `admin` groups from property-level rules MUST be merged into the global scope list

### Requirement: The system MUST include example payloads in the generated spec
Each endpoint MUST include example request and response payloads to help developers understand the expected data structures. Examples SHOULD be generated from existing object data when available, falling back to synthetic examples derived from schema property definitions.

#### Scenario: Example for create endpoint
@e2e exclude an OAS document-shape rule (synthetic request and response examples in the generated OpenAPI JSON, not yet implemented) with no screen of its own
- **GIVEN** schema `meldingen` with properties: `title` (string, required), `description` (string), `status` (string, enum: ["open", "closed"])
- **WHEN** OAS is generated
- **THEN** the POST request body MUST include an `example` value like:
  ```json
  {"title": "Geluidsoverlast", "description": "Overlast na middernacht", "status": "open"}
  ```
- **AND** the 201 response MUST include an example with `_self` metadata (uuid, created, updated) populated

#### Scenario: Example from existing objects
@e2e exclude an OAS document-shape rule (examples taken from stored objects with sensitive fields masked, not yet implemented) with no screen of its own
- **GIVEN** schema `meldingen` has 5 existing objects in the register
- **WHEN** OAS is generated with example generation enabled
- **THEN** the system SHOULD use field values from the first existing object as examples
- **AND** sensitive fields (marked `writeOnly` or with restricted RBAC) MUST be masked or omitted from examples

#### Scenario: Array and nested object examples
@e2e exclude an OAS document-shape rule (nested array and object example values, not yet implemented) with no screen of its own
- **GIVEN** a property `tags` with type `array` and items of type `string`
- **AND** a property `address` with type `object` and sub-properties `street`, `city`, `zipcode`
- **THEN** the example MUST include realistic nested values: `tags: ["urgent", "geluid"]`, `address: {street: "Keizersgracht 1", city: "Amsterdam", zipcode: "1015AA"}`

### Requirement: The system MUST serve a Swagger UI for interactive exploration
An interactive API explorer MUST be available for each register, allowing developers to browse endpoints, view schemas, and execute test requests directly from the browser.

#### Scenario: Access Swagger UI for a specific register
- **GIVEN** register `zaken` has a generated OpenAPI spec
- **WHEN** a user navigates to `/api/docs/zaken`
- **THEN** a Swagger UI MUST be displayed with:
  - All endpoints grouped by schema tag (Meldingen, Vergunningen)
  - Try-it-out functionality for authenticated users
  - Schema model browser showing all component definitions
  - The spec URL pre-configured to `/api/registers/{id}/oas`

#### Scenario: Access combined Swagger UI for all registers
- **WHEN** a user navigates to `/api/docs`
- **THEN** a Swagger UI MUST be displayed with all registers combined
- **AND** operations MUST be grouped by schema tags

#### Scenario: Swagger UI authentication pass-through
- **GIVEN** a user is logged into Nextcloud
- **WHEN** they use Swagger UI try-it-out on a protected endpoint
- **THEN** the Nextcloud session cookie MUST be forwarded
- **AND** basic auth credentials MUST be configurable in the Swagger UI authorize dialog

### Requirement: The OpenAPI spec MUST be downloadable in JSON and YAML formats
The generated specification MUST be available in both JSON and YAML formats to support different toolchains (Swagger Codegen, OpenAPI Generator, Postman, Insomnia).

#### Scenario: Download as JSON (default)
@e2e exclude an HTTP contract (application/json Content-Type of GET /api/registers/{id}/oas) with no screen of its own; asserted by PHPUnit
- **GIVEN** `GET /api/registers/{id}/oas` or `GET /api/registers/{id}/oas?format=json`
- **THEN** the response MUST have `Content-Type: application/json`
- **AND** the body MUST be valid JSON conforming to OpenAPI 3.1.0

#### Scenario: Download as YAML
@e2e exclude an HTTP contract (application/x-yaml from GET /api/registers/{id}/oas?format=yaml, not yet implemented) with no screen of its own
- **GIVEN** `GET /api/registers/{id}/oas?format=yaml`
- **THEN** the response MUST have `Content-Type: application/x-yaml`
- **AND** the body MUST be valid YAML conforming to OpenAPI 3.1.0
- **AND** the YAML output MUST be semantically identical to the JSON output

#### Scenario: Content negotiation via Accept header
@e2e exclude an HTTP contract (Accept header choosing YAML or JSON on GET /api/registers/{id}/oas, not yet implemented) with no screen of its own
- **GIVEN** `GET /api/registers/{id}/oas` with header `Accept: application/x-yaml`
- **THEN** the response MUST be in YAML format
- **AND** if `Accept: application/json` or no Accept header, the response MUST be JSON

### Requirement: The OpenAPI spec MUST be versioned and track schema changes
Spec versions MUST track schema changes to enable API change detection, backwards-compatibility analysis, and changelog generation. The version MUST be derived from the register's version field and schema modification timestamps.

#### Scenario: Spec version reflects register version
@e2e exclude an OAS document-shape rule (info.version taken from the register version) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` has `version = "2.1.0"`
- **WHEN** OAS is generated
- **THEN** `info.version` MUST be `"2.1.0"`

#### Scenario: Schema change detection via hash
@e2e exclude an OAS document-shape rule (an x-spec-hash that changes when a schema changes, not yet implemented) with no screen of its own
- **GIVEN** the OAS spec was generated with a content hash `abc123`
- **WHEN** a property is added to schema `meldingen`
- **THEN** the next OAS generation MUST produce a different content hash
- **AND** the response SHOULD include an `x-spec-hash` extension field for change detection

#### Scenario: ETag-based caching for spec consumers
@e2e exclude an HTTP contract (ETag and 304 on If-None-Match for GET /api/registers/{id}/oas, not yet implemented) with no screen of its own
- **GIVEN** a client requests `GET /api/registers/{id}/oas`
- **WHEN** the spec has not changed since the last request
- **THEN** the response SHOULD include an `ETag` header derived from the spec content hash
- **AND** subsequent requests with `If-None-Match` matching the ETag SHOULD return 304 Not Modified

### Requirement: The spec MUST regenerate in real-time when schemas change
The generated OpenAPI specification MUST always reflect the current state of register and schema definitions. There SHALL be no stale cache serving outdated specs after schema modifications.

#### Scenario: New property added to schema
@e2e exclude an OAS document-shape rule (a newly added schema property appears in the next generated component and filter parameters) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has properties `title` and `status`
- **WHEN** an admin adds property `priority` (type: string, enum: ["low", "medium", "high"])
- **THEN** the next `GET /api/registers/{id}/oas` MUST include `priority` in the component schema AND as a query filter parameter on the collection endpoint

#### Scenario: Schema added to register
@e2e exclude an OAS document-shape rule (a schema added to a register gets CRUD paths in the next generated OpenAPI JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` has schema `meldingen`
- **WHEN** schema `klachten` is added to the register
- **THEN** the next OAS generation MUST include full CRUD paths for `klachten` and a new component schema definition

#### Scenario: Schema removed from register
@e2e exclude an OAS document-shape rule (a schema removed from a register drops out of the next generated OpenAPI JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` has schemas `meldingen` and `klachten`
- **WHEN** `klachten` is removed from the register
- **THEN** the next OAS generation MUST NOT include paths or component schemas for `klachten`

### Requirement: The server URL MUST be absolute and instance-specific
The `servers[0].url` field MUST be an absolute URL pointing to the actual Nextcloud instance, not a relative path. This is generated by `IURLGenerator::getAbsoluteURL()`.

#### Scenario: Server URL uses instance base URL
@e2e exclude an OAS document-shape rule (servers[0].url built from the instance absolute URL) with no screen of its own; asserted by PHPUnit
- **GIVEN** the Nextcloud instance is running at `https://gemeente.example.nl`
- **WHEN** OAS is generated
- **THEN** `servers[0].url` MUST be `https://gemeente.example.nl/apps/openregister/api`
- **AND** `servers[0].description` MUST be `"OpenRegister API Server"`

#### Scenario: Local development URL
@e2e exclude an OAS document-shape rule (servers[0].url for a localhost instance) with no screen of its own; asserted by PHPUnit
- **GIVEN** the Nextcloud instance is running at `http://localhost:8080`
- **WHEN** OAS is generated
- **THEN** `servers[0].url` MUST be `http://localhost:8080/apps/openregister/api`

### Requirement: The spec MUST comply with NL API Design Rules markers
For Dutch government deployments, the generated OpenAPI spec MUST include extension fields that mark compliance with the NL API Design Rules (API Designrules, formerly known as the "NLGov API Design Rules" from Forum Standaardisatie).

#### Scenario: NLGov extension markers present
@e2e exclude an OAS document-shape rule (x-nl-api-design-rules root extension, not yet implemented) with no screen of its own
- **WHEN** OAS is generated for a register with NLGov compliance enabled
- **THEN** the spec MUST include `x-nl-api-design-rules` extension at the root level
- **AND** it MUST declare compliance with applicable rules:
  - `API-01`: Operations MUST use standard HTTP methods
  - `API-03`: Only standard HTTP status codes SHALL be used
  - `API-05`: Document API in OpenAPI 3.x specification
  - `API-16`: Use OAS 3.x for documentation
  - `API-20`: Include `Content-Type` in response headers
  - `API-48`: Leave MSB UUID ordering to client
  - `API-51`: Publish OAS at a standard location

#### Scenario: Pagination follows NL API Design Rules
@e2e exclude an OAS document-shape rule (page, pages, total, limit and offset in the paginated response schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** a collection endpoint for schema `meldingen`
- **THEN** the paginated response MUST document `page`, `pages`, `total`, `limit`, `offset` fields conforming to the `API-42` pagination rule

#### Scenario: Error responses follow NL API problem details
@e2e exclude an OAS document-shape rule (RFC 7807 members in the generated error schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** an error response (400, 404, 403)
- **THEN** the error schema SHOULD include `type`, `title`, `status`, `detail`, `instance` per RFC 7807 / `API-46`

### Requirement: Multi-register specs MUST be organized with unique operation IDs and prefixed tags
When generating a combined spec for multiple registers, operations MUST be uniquely identifiable and grouped logically. Implemented via `$useRegisterPrefix` and `pascalCase()` prefixing in `OasService::createOas()`.

#### Scenario: Two registers with same-named schema
@e2e exclude an HTTP contract (register-prefixed operationIds and paths in GET /api/registers/oas) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` has schema `documenten` AND register `archief` has schema `documenten`
- **WHEN** combined OAS is generated via `GET /api/registers/oas`
- **THEN** operationIds MUST be unique: `ZakenGetAllDocumenten` vs `ArchiefGetAllDocumenten`
- **AND** paths MUST be unique: `/objects/zaken/documenten` vs `/objects/archief/documenten`

#### Scenario: Tags are defined for every schema
@e2e exclude an OAS document-shape rule (a top-level tag with description per schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register with schemas `Meldingen` and `Vergunningen`
- **WHEN** OAS is generated
- **THEN** the top-level `tags` array MUST contain entries with `name` matching each schema title
- **AND** each tag MUST have a `description` (from schema description or auto-generated)

#### Scenario: Shared schemas across registers are deduplicated in components
@e2e exclude an OAS document-shape rule (one component per schema shared by several registers in the combined OpenAPI JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** registers `zaken` and `burgerzaken` both reference schema ID 5
- **WHEN** combined OAS is generated
- **THEN** `components.schemas` MUST contain exactly one definition for schema 5 (not duplicated)

### Requirement: Extended endpoints MUST be controllable via whitelist
The system MUST support extended endpoints (audit-trails, files, lock/unlock) controlled by the `INCLUDED_EXTENDED_ENDPOINTS` constant in `OasService`. Only whitelisted endpoints SHALL appear in the generated spec.

#### Scenario: No extended endpoints by default
@e2e exclude an OAS document-shape rule (no audit-trail, file or lock paths while INCLUDED_EXTENDED_ENDPOINTS is empty) with no screen of its own; asserted by PHPUnit
- **GIVEN** `INCLUDED_EXTENDED_ENDPOINTS` is an empty array (current default)
- **WHEN** OAS is generated
- **THEN** only standard CRUD paths (`GET`, `POST`, `PUT`, `DELETE`) SHALL appear
- **AND** audit-trail, file, lock, and unlock endpoints SHALL NOT be present

#### Scenario: Audit trail endpoint whitelisted
@e2e exclude an OAS document-shape rule (audit-trails path emitted when whitelisted in a PHP constant) with no screen of its own; asserted by PHPUnit
- **GIVEN** `INCLUDED_EXTENDED_ENDPOINTS` contains `"audit-trails"`
- **WHEN** OAS is generated
- **THEN** `GET /objects/{register}/{schema}/{id}/audit-trails` MUST appear with:
  - Response 200: array of `AuditTrail` references
  - Response 404: not found

#### Scenario: File endpoints whitelisted
@e2e exclude an OAS document-shape rule (files paths with a multipart body emitted when whitelisted in a PHP constant) with no screen of its own; asserted by PHPUnit
- **GIVEN** `INCLUDED_EXTENDED_ENDPOINTS` contains `"files"`
- **WHEN** OAS is generated
- **THEN** `GET /objects/{register}/{schema}/{id}/files` and `POST /objects/{register}/{schema}/{id}/files` MUST appear
- **AND** the POST endpoint MUST document `multipart/form-data` request body with `file` field of format `binary`

### Requirement: Schema names MUST be sanitized for OpenAPI compliance
Schema component names MUST match the pattern `^[a-zA-Z0-9._-]+$`. The sanitization is performed by `OasService::sanitizeSchemaName()`.

#### Scenario: Schema with spaces in title
@e2e exclude an OAS document-shape rule (spaces in a schema title become underscores in the component name) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with title `"Module Versie"`
- **WHEN** OAS is generated
- **THEN** the component name MUST be `"Module_Versie"` (spaces replaced with underscores)
- **AND** all `$ref` references MUST use `#/components/schemas/Module_Versie`

#### Scenario: Schema with special characters
@e2e exclude an OAS document-shape rule (invalid characters in a schema title replaced in the component name) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with title `"Zaak (type 2) #1"`
- **WHEN** OAS is generated
- **THEN** invalid characters MUST be replaced: `"Zaak_type_2_1"`

#### Scenario: Schema title starting with number
@e2e exclude an OAS document-shape rule (a number-led schema title prefixed with Schema_ in the component name) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with title `"123test"`
- **WHEN** OAS is generated
- **THEN** the component name MUST be prefixed: `"Schema_123test"`

#### Scenario: Bare $ref values are normalized
@e2e exclude a PHP service call (sanitizePropertyDefinition() turning a bare $ref into #/components/schemas/<name>) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property definition with `"$ref": "vestiging"` (bare name, not a full path)
- **WHEN** `sanitizePropertyDefinition()` processes it
- **THEN** the `$ref` MUST be normalized to `"#/components/schemas/vestiging"`

### Requirement: Composition keywords MUST be validated and cleaned
The system MUST ensure that composition keywords (`allOf`, `anyOf`, `oneOf`) are valid OpenAPI constructs. Empty arrays, invalid items, and empty `$ref` strings MUST be removed or corrected.

#### Scenario: Empty allOf array is removed
@e2e exclude an OAS document-shape rule (an empty allOf removed from a generated property) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `"allOf": []`
- **WHEN** OAS is generated
- **THEN** the `allOf` key MUST NOT appear in the output

#### Scenario: Invalid allOf items are filtered
@e2e exclude an OAS document-shape rule (empty $ref items dropped from allOf in a generated property) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `"allOf": [{"$ref": ""}, {"type": "object", "properties": {"name": {"type": "string"}}}]`
- **WHEN** OAS is generated
- **THEN** the empty `$ref` item MUST be removed
- **AND** the valid `type: object` item MUST be preserved

#### Scenario: Boolean required field is stripped
@e2e exclude an OAS document-shape rule (a boolean required removed from a generated property) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `"required": true` (boolean instead of array)
- **WHEN** OAS is generated
- **THEN** the `required` field MUST be removed (OpenAPI requires `required` to be an array of property names at the object level)

#### Scenario: Invalid type is corrected
@e2e exclude an OAS document-shape rule (an invalid property type such as datetime corrected to string) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `"type": "datetime"` (not a valid OpenAPI type)
- **WHEN** OAS is generated
- **THEN** the type MUST be corrected to `"string"`

### Requirement: API descriptions MUST support i18n
The generated OpenAPI spec MUST support internationalized descriptions for endpoints, parameters, and schema properties to serve multilingual developer communities (minimum: Dutch and English).

#### Scenario: Default language is English
@e2e exclude an OAS document-shape rule (English operation summaries and descriptions in the generated OpenAPI JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** no language preference is specified
- **WHEN** OAS is generated
- **THEN** all summaries, descriptions, and parameter descriptions MUST be in English

#### Scenario: Dutch language requested
@e2e exclude an HTTP contract (Dutch descriptions for ?lang=nl or Accept-Language: nl on GET /api/registers/{id}/oas, not yet implemented) with no screen of its own
- **GIVEN** `GET /api/registers/{id}/oas?lang=nl` or `Accept-Language: nl`
- **WHEN** OAS is generated
- **THEN** all auto-generated descriptions MUST be in Dutch:
  - `"Haal alle {schema} objecten op"` instead of `"Get all {schema} objects"`
  - `"Maak een nieuw {schema} object aan"` instead of `"Create a new {schema} object"`

#### Scenario: Schema-defined descriptions preserved as-is
@e2e exclude an OAS document-shape rule (a schema's own description copied verbatim into the generated OpenAPI JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `description: "Register voor het opslaan van meldingen"`
- **WHEN** OAS is generated in any language
- **THEN** the schema's own description MUST be preserved verbatim (not translated)

### Requirement: Schema Authoring Sub-Resources and Meta-Entity Operational Endpoints

The system MUST expose schema-authoring sub-resources and registry
meta-entity operational endpoints beyond the uniform resource-CRUD contract.

`SchemasController` MUST provide:

- `download` (`GET /api/schemas/{id}/download`) — return the schema as a JSON
  document (`404` when the schema does not exist);
- `upload` (`POST /api/schemas/upload`) and `uploadUpdate`
  (`PUT /api/schemas/{id}/upload`) — create or update a schema from a JSON
  document supplied by `file`, `url`, or inline `json`;
- `related` (`GET /api/schemas/{id}/related`) — return the incoming and
  outgoing `$ref` relationships of the schema as `{incoming, outgoing, total}`;
- `explore` (`GET /api/schemas/{id}/explore`) — analyse all objects of the
  schema to discover properties present in object data but absent from the
  schema definition; and
- `updateFromExploration` (`POST /api/schemas/{id}/update-from-exploration`) —
  apply selected discovered properties back onto the schema.

`RegistersController` MUST provide the register sub-resource lookups
`schemas` (`GET /api/registers/{id}/schemas`, returning `{results, total}`)
and `objects` (`GET /api/registers/{id}/objects`).

`EndpointsController::test` (`POST /api/endpoints/{id}/test`) and
`MappingsController::test` (`POST /api/mappings/test`) MUST execute a dry-run
of the endpoint or mapping against supplied sample input and return the
execution result (status code, transformed output, or structured error)
WITHOUT persisting any side effect.

All of these endpoints MUST return `404` with an `{error}` body for an unknown
id and MUST respect the same RBAC + multi-tenancy filters as the underlying
mapper/service.

#### Scenario: Download a schema as JSON
- **GIVEN** a schema with a known id
- **WHEN** `GET /api/schemas/{id}/download` is called
- **THEN** the response MUST return HTTP 200 with the schema's JSON document
- **AND** an unknown id MUST return HTTP 404 with `{error: "Schema not found"}`
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testDownloadReturnsSchema (200 with the schema as the body) and Controller\SchemasControllerTest::testDownloadReturns404WhenNotFound (404 with error "Schema not found")

#### Scenario: An upload to an unknown schema id answers 404
- **GIVEN** no schema with id 999
- **WHEN** a client calls `PUT /api/schemas/999/upload` with a schema document
- **THEN** the response MUST return HTTP 404 with `{error: "Schema not found"}`
- **AND** no schema MUST be written
- @e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testUploadToAnUnknownSchemaIdAnswers404 (404 with error "Schema not found" and the mapper's update never called)

#### Scenario: Explore discovers undeclared properties
- **GIVEN** a schema whose objects carry properties not present in the schema definition
- **WHEN** `GET /api/schemas/{id}/explore` is called
- **THEN** the response MUST list the discovered properties
- **AND** `POST /api/schemas/{id}/update-from-exploration` MUST be able to apply selected discovered properties onto the schema
- @e2e exclude {an HTTP contract with no screen of its own; asserted by phpunit:Service\SchemaServiceTest::testExploreSchemaPropertiesDiscoversProperties (properties carried by objects but not declared are listed under discovered_properties) and testUpdateSchemaFromExplorationMergesAndSaves, plus newman:openregister-resource-routes 'Explore schema' and 'Update from exploration adds a property' (the selected property lands on the schema; Newman API Test Suite green on main 51701139)}

#### Scenario: Related returns incoming and outgoing references
@e2e exclude an HTTP contract (incoming, outgoing and total from GET /api/schemas/{id}/related) with no screen of its own; no screen exists yet for a schema's related schemas
- **GIVEN** schema A is `$ref`-referenced by schema B and itself references schema C
- **WHEN** `GET /api/schemas/{idA}/related` is called
- **THEN** the response MUST include B under `incoming` and C under `outgoing` with a `total` count

#### Scenario: Dry-run test does not persist
@e2e exclude an HTTP contract (POST /api/endpoints/{id}/test and POST /api/mappings/test persist no entity or audit row) with no screen of its own; non-persistence is not observable in a page
- **GIVEN** an endpoint or mapping with a known id
- **WHEN** its `test` endpoint is called with sample input
- **THEN** the response MUST return the execution result
- **AND** no entity or audit side effect MUST be persisted

### Requirement: Registry meta-entity controllers MUST expose a uniform resource-CRUD HTTP contract
Each registry meta-entity controller MUST expose the same five-verb REST resource contract,
registered via the `resources` block (plus an explicit `PATCH` route) in `appinfo/routes.php`:
`index` (GET collection), `show` (GET item), `create` (POST), `update` (PUT), `patch` (PATCH),
and `destroy` (DELETE). This applies to `RegistersController`, `SchemasController`,
`SourcesController`, `MappingsController`, `ApplicationsController`, `AgentsController`,
`EndpointsController`, and `ConsumersController`. The controllers MUST delegate persistence to
their respective `*Mapper` (`findAll`, `find`, `createFromArray`, `updateFromArray`, `delete`).
This requirement covers ONLY the resource-CRUD verbs; resource-specific operational methods
(export, import, publish, stats, test, schemas, objects, logs) are governed by their own
capability specs.

#### Scenario: List a meta-entity collection
@e2e exclude an HTTP contract (results array, stripped _-params and _page/_limit offset on GET /api/{resource}) with no screen of its own; asserted by PHPUnit
- **GIVEN** any of the eight registry meta-entity resources (e.g. `sources`)
- **WHEN** `GET /api/sources` is called
- **THEN** the response MUST return HTTP 200 with a JSON body containing a `results` array of the matching entities
- **AND** the controller MUST strip the internal query params (`_limit`, `_offset`, `_page`, `_search`, `_route`) from the filter set before querying
- **AND** when `_page` and `_limit` are both provided, the offset MUST be computed as `(_page - 1) * _limit`

#### Scenario: Collection responses MAY include a total count
@e2e exclude an HTTP contract (optional total beside results on meta-entity collection GETs) with no screen of its own; asserted by PHPUnit
- **GIVEN** a resource whose controller exposes a count (e.g. `consumers`, `webhooks`-style controllers, `views`)
- **WHEN** the collection endpoint is called
- **THEN** the response MAY include a `total` field alongside `results`
- **AND** controllers that do not compute a count (e.g. `sources`) MUST still return a `results` array

#### Scenario: Fetch a single meta-entity by ID
@e2e exclude an HTTP contract (200 or 404 with an error body on GET /api/{resource}/{id}) with no screen of its own; asserted by PHPUnit
- **GIVEN** a source with ID `5` exists
- **WHEN** `GET /api/sources/5` is called
- **THEN** the response MUST return HTTP 200 with the entity's JSON serialization
- **AND** if no entity matches the ID, the response MUST return HTTP 404 with an `{ "error": ... }` body (mapped from `DoesNotExistException`)

#### Scenario: Create a new meta-entity
@e2e exclude an HTTP contract (stripped _-params and id, 200 or 201 on POST /api/{resource}) with no screen of its own; asserted by PHPUnit
- **GIVEN** a POST body of entity properties
- **WHEN** `POST /api/{resource}` is called
- **THEN** the controller MUST strip framework-injected and internal params (keys starting with `_`, and any supplied `id`) before persisting
- **AND** the entity MUST be created via the mapper's `createFromArray()`
- **AND** the response MUST return the persisted entity (HTTP 201 where the controller sets it explicitly, e.g. `ConsumersController`, otherwise HTTP 200)

#### Scenario: Update a meta-entity (PUT)
@e2e exclude an HTTP contract (stripped immutable fields and 404 on PUT /api/{resource}/{id}) with no screen of its own; asserted by PHPUnit
- **GIVEN** a source with ID `5` exists
- **WHEN** `PUT /api/sources/5` is called with updated properties
- **THEN** the controller MUST strip internal `_`-prefixed params and immutable fields (`id`, and where applicable `organisation`, `owner`, `created`) from the body
- **AND** the entity MUST be updated via `updateFromArray()` and returned
- **AND** updating a non-existent ID MUST return HTTP 404 for controllers that catch `DoesNotExistException`

#### Scenario: Patch delegates to update
@e2e exclude an HTTP contract (PATCH /api/{resource}/{id} delegating to update()) with no screen of its own; asserted by PHPUnit
- **GIVEN** any registry meta-entity controller
- **WHEN** `PATCH /api/{resource}/{id}` is called
- **THEN** the `patch()` method MUST delegate to `update($id)` (partial update via the same mapper write path)

#### Scenario: Delete a meta-entity
@e2e exclude an HTTP contract (empty body or 404 on DELETE /api/{resource}/{id}) with no screen of its own; asserted by PHPUnit
- **GIVEN** a source with ID `5` exists
- **WHEN** `DELETE /api/sources/5` is called
- **THEN** the entity MUST be deleted via the mapper and the response MUST return an empty JSON body
- **AND** deleting a non-existent ID MUST return HTTP 404 for controllers that catch `DoesNotExistException`

### Requirement: Two contract versions are served at once, with a declared lifecycle (REQ-AVS-005)

An API version SHALL carry a status of supported, deprecated with an end
date, or withdrawn. A supported and a deprecated version SHALL be served
at the same time, each described by its own generated OpenAPI document. A
deprecated version SHALL answer normally and SHALL carry its end date in
the response. A withdrawn version SHALL answer 410 naming its successor.

#### Scenario: five suppliers move at their own pace
@e2e exclude an HTTP contract (a deprecated API version answers and names its end date) with no screen of its own; asserted by PHPUnit

- **GIVEN** version 1 deprecated with an end date and version 2 supported
- **WHEN** a client calls version 1
- **THEN** the call succeeds and the response names the end date

#### Scenario: a withdrawn version says where to go
@e2e exclude an HTTP contract (410 naming the successor on a withdrawn API version) with no screen of its own; asserted by PHPUnit

- **GIVEN** version 1 withdrawn with version 2 as its successor
- **WHEN** a client calls version 1
- **THEN** the response is 410 and names version 2

#### Scenario: each version has its own description
@e2e exclude an OAS document-shape rule (one OpenAPI document per served API version, each with only its own routes) with no screen of its own; asserted by PHPUnit

- **GIVEN** two versions served at once
- **WHEN** the OpenAPI documents are fetched
- **THEN** each describes only its own routes

### Requirement: The root OpenAPI document is published by the API itself (REQ-OAS-PUB-001)

`GET /index.php/apps/openregister/api/openapi.json` MUST return the OpenAPI document at `openapi.json` in the repository root without authentication, with `Access-Control-Allow-Origin: *` and with `info.version` set to the installed app version (NL API Design Rules, /core/publish-openapi). When the document is not installed it MUST answer 404. The document MUST pass the Spectral ruleset of the NL API Design Rules (`https://static.developer.overheid.nl/adr/ruleset.yaml`) apart from findings that need a change to existing URLs or error formats.

#### Scenario: anyone can read the root API description
@e2e exclude an HTTP contract (anonymous 200 with Access-Control-Allow-Origin: * on GET /api/openapi.json) with no screen of its own; asserted by PHPUnit


- GIVEN a client that is not logged in
- WHEN it requests `/index.php/apps/openregister/api/openapi.json`
- THEN it MUST receive the OpenAPI document with status 200
- AND the response MUST carry `Access-Control-Allow-Origin: *`

### Requirement: API errors are RFC 9457 problem details (REQ-OAS-ERR-001)

A 4xx or 5xx JSON response under the app's `/api/` MUST be served as `application/problem+json` with `type`, `title` and `status`, plus `detail` when the body carries a `message` or `error` text and `instance` set to the request path without its query string. Every member the body already had MUST be kept with its value unchanged. A list body, a body already served as problem details and a response that is not JSON MUST be left as they are. Paths that speak a protocol defined elsewhere MUST be left as they are: MCP, GraphQL, OGC WFS, iCalendar feeds, Prometheus metrics, the health check and federation between instances (`StandardProtocolPaths`). The root OpenAPI document MUST describe every error response with the `Problem` schema.

#### Scenario: a file action that fails answers with problem details

@e2e exclude a response header and body shape, not browser behaviour; covered by PHPUnit ProblemDetailsMiddlewareTest.

- GIVEN an object without the requested file
- WHEN a client requests the file and the controller answers 404 with `{"error": "File not found"}`
- THEN the response MUST carry `Content-Type: application/problem+json`
- AND the body MUST be `{"type": "about:blank", "title": "Not Found", "status": 404, "detail": "File not found", "instance": "<request path>", "error": "File not found"}`

#### Scenario: a protocol endpoint keeps its own error format

@e2e exclude a response header and body shape, not browser behaviour; covered by PHPUnit ProblemDetailsMiddlewareTest.

- GIVEN a JSON-RPC request to `/api/mcp` that the server rejects
- WHEN the controller answers with a JSON-RPC error object
- THEN the response MUST keep its body and its `application/json` content type

### Requirement: API paths are versioned, and the unversioned paths are deprecated aliases (REQ-OAS-PATH-001)

Every route under `/api/` MUST also be served under `/api/v1/` with the same controller, requirements and defaults, after the original routes so their precedence is unchanged. Routes that already carry a version and standard protocol paths (`StandardProtocolPaths`) MUST get no alias. The unversioned paths MUST keep working; their responses MUST carry the RFC 9745 `Deprecation` header, a `Link` with `rel="successor-version"` naming the `/api/v1/` path, and the RFC 8594 `Sunset` header `Mon, 01 Mar 2027 00:00:00 GMT`, the date they stop answering (perf-K2 decision (a), 28 November 2026); a `Sunset` the controller set itself is kept. `/api/objects/{register}/{schema}/{id}/files-multipart` MUST serve the multipart upload, and `filesMultipart` MUST remain as its deprecated name. The root OpenAPI document MUST name `/api/v1` in its server URL and list each unversioned path as a deprecated twin. It MUST NOT list `filesMultipart`, whose camelCase spelling breaks the kebab-case path rule of the NL API Design Rules.

#### Scenario: an existing integration keeps working and learns the new path

@e2e exclude response headers on an API call, not browser behaviour; covered by PHPUnit UnversionedPathDeprecationMiddlewareTest and ApiPathAliasesTest.

- GIVEN a client that uploads with `POST /api/objects/zaken/zaak/42/filesMultipart`
- WHEN the upload succeeds
- THEN the response MUST be the same as before
- AND it MUST carry `Deprecation` and `Link: </index.php/apps/openregister/api/v1/objects/zaken/zaak/42/files-multipart>; rel="successor-version"`
- AND it MUST carry `Sunset: Mon, 01 Mar 2027 00:00:00 GMT`

#### Scenario: a versioned path answers without a deprecation

@e2e exclude response headers on an API call, not browser behaviour; covered by PHPUnit UnversionedPathDeprecationMiddlewareTest.

- GIVEN a client that calls `GET /api/v1/objects/zaken/zaak`
- WHEN the call succeeds
- THEN it MUST receive the same result as `GET /api/objects/zaken/zaak`
- AND the response MUST NOT carry a `Deprecation` or `Sunset` header

### Requirement: Clients can learn the versioned API prefix, and OpenRegister's own frontend uses it (REQ-OAS-PATH-002)

The public platform capability MUST publish `apiPath` under
`openregister.platform`, the app-relative prefix of the versioned API paths
(`/api/v1`). OpenRegister's own frontend MUST call the `/api/v1/` path of every
API route that has one, and MUST keep the unversioned path for routes that get
no alias (standard protocol paths and already versioned paths).

#### Scenario: a client sees the versioned prefix

- **GIVEN** any page or capabilities request
- **WHEN** the client reads `openregister.platform`
- **THEN** it SHALL find `apiPath: "/api/v1"`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Capabilities\PlatformCapabilityTest::testTheVersionedApiPrefixIsPublished

#### Scenario: an OpenRegister page calls no deprecated path

- **GIVEN** the registers page of OpenRegister
- **WHEN** it loads its data
- **THEN** its requests SHALL go to `/api/v1/` paths
- **AND** no response SHALL carry a `Deprecation` header

### Requirement: Paths the server hands out are versioned, and object paths are recognised on both (REQ-OAS-PATH-003)

Every API path OpenRegister hands out in a response or a stored item (flow
node `optionsFrom`, flow webhook addresses, task and calendar event `LINK`s,
collaboration and URN object URLs) MUST name the `/api/v1/` path. Every place
that recognises an object API path (CloudEvent subjects, object references,
URN resolution, the schema breaking-change caller count) MUST accept the
`/api/v1/` path as well as the unversioned one until the sunset.

#### Scenario: a webhook address survives the sunset
@e2e exclude a stored flow trigger address under /api/v1/flows/hooks/ with no screen of its own; no screen exists yet for a flow's incoming webhook address

- **GIVEN** a flow with an incoming webhook trigger
- **WHEN** the administrator reads its address
- **THEN** the address SHALL be under `/index.php/apps/openregister/api/v1/flows/hooks/`

#### Scenario: a write through the versioned path has a CloudEvent subject
@e2e exclude a background event (CloudEvent subject object:{register}/{schema}/{id} for a /api/v1/ write) with no screen of its own; asserted by PHPUnit

- **GIVEN** a request to `/api/v1/objects/{register}/{schema}/{id}`
- **WHEN** its CloudEvent is formatted
- **THEN** its subject SHALL be `object:{register}/{schema}/{id}`

#### Scenario: a versioned object link gets a preview
@e2e exclude a Nextcloud reference-provider match of an /api/v1/objects/ link, rendered by other apps' link previews, with no OpenRegister screen of its own; asserted by PHPUnit

- **GIVEN** a link `/apps/openregister/api/v1/objects/{registerId}/{schemaId}/{uuid}`
- **WHEN** the reference provider is asked to match it
- **THEN** it SHALL match and resolve to that object

### Requirement: Error responses never echo a secret-bearing path

An address that is itself the credential (a flow webhook trigger, a run
signal, a public case token, a calendar feed, a share link, an import
progress token) MUST NOT be repeated in any error answer. The problem details
of such a request SHALL have no `instance` member, and no member of the answer
SHALL contain the token, under the unversioned and the `/api/v1/` path alike.

#### Scenario: a webhook delivery with a bad signature
@e2e exclude a machine-to-machine webhook answer with no screen; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a flow with an incoming webhook trigger
- **WHEN** a delivery to `/api/v1/flows/hooks/{token}` fails its signature check and is answered 401
- **THEN** the answer SHALL be problem details without an `instance`
- **AND** no member of the answer SHALL contain the token

#### Scenario: the other refusals of a hook address
@e2e exclude a machine-to-machine webhook answer with no screen; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a request to a flow webhook address
- **WHEN** it is answered 404 or 413
- **THEN** the answer SHALL NOT contain the token

#### Scenario: a share link that is gone
@e2e exclude an error answer of a token address with no screen of its own; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a share link under `/api/shared/{token}`
- **WHEN** it is answered with an error
- **THEN** the answer SHALL have no `instance` and SHALL NOT contain the token

## Current Implementation Status
- **Fully implemented -- OAS generation from schemas**: `OasService` (`lib/Service/OasService.php`) generates OpenAPI specs from register/schema definitions via `createOas()`. It maps schema properties to OpenAPI types, generates paths for CRUD operations, and handles multi-register generation with operationId prefixing.
- **Fully implemented -- controller and endpoints**: `OasController` (`lib/Controller/OasController.php`) exposes endpoints at `/api/registers/{id}/oas` (single register) and `/api/registers/oas` (all registers). Both are annotated `@PublicPage` and `@NoCSRFRequired` for unauthenticated access. `RegistersController` also provides OAS access and GitHub publishing of generated specs.
- **Fully implemented -- base template**: `BaseOas.json` (`lib/Service/Resources/BaseOas.json`) provides the foundation with `openapi: "3.1.0"`, `info`, `servers`, `securitySchemes` (Basic Auth and OAuth2), common schema components (Error, PaginatedResponse, _self).
- **Fully implemented -- authentication documentation**: The base template includes `securitySchemes` for Basic Auth and OAuth2. RBAC groups from schema authorization rules (both schema-level and property-level) are dynamically mapped to OAuth2 scopes via `extractSchemaGroups()` and `extractGroupFromRule()`. Operations include 403 responses with RBAC scope requirements in descriptions.
- **Fully implemented -- schema property sanitization**: `sanitizePropertyDefinition()` strips internal fields, validates types, cleans composition keywords (allOf/anyOf/oneOf), normalizes bare `$ref` values, enforces array items on array types, and falls back to `type: "string"` for unknown types.
- **Fully implemented -- schema name sanitization**: `sanitizeSchemaName()` replaces invalid characters, removes consecutive underscores, handles number-prefixed names, and falls back to `"UnknownSchema"`.
- **Fully implemented -- OAS integrity validation**: `validateOasIntegrity()` recursively validates `$ref` references and `allOf` constructs in both component schemas and path response schemas.
- **Fully implemented -- dynamic query parameters**: `createCommonQueryParameters()` generates `_extend`, `_filter`, `_unset`, `_search` (collection-only), plus dynamic filter parameters derived from each schema's property definitions.
- **Fully implemented -- extended endpoint whitelist**: `INCLUDED_EXTENDED_ENDPOINTS` constant controls which extended endpoints (audit-trails, files, lock, unlock) appear in the generated spec. Currently all are excluded by default.
- **Fully implemented -- server URL from Nextcloud**: `IURLGenerator::getAbsoluteURL()` generates the absolute server URL pointing to the actual Nextcloud instance.
- **Fully implemented -- GitHub publishing**: `RegistersController::publishToGitHub()` generates OAS via `OasService::createOas()` and publishes the JSON to a configurable GitHub repository, branch, and path.
- **Not implemented -- Swagger UI**: No interactive Swagger UI endpoint exists. The OAS is generated as JSON but not served with an interactive explorer.
- **Not implemented -- YAML format**: Only JSON output is supported; YAML export is not implemented.
- **Not implemented -- spec versioning/hashing**: No content hash, ETag, or version tracking tied to schema changes exists.
- **Not implemented -- example payloads**: The generated OAS does not include example request/response bodies for endpoints (though individual properties may carry `example` from schema definitions).
- **Not implemented -- NL API Design Rules markers**: No `x-nl-api-design-rules` extension.
- **Fully implemented -- problem details**: `ProblemDetailsMiddleware` serves the API's JSON errors as RFC 9457 `application/problem+json` (REQ-OAS-ERR-001), and the root `openapi.json` describes them with its `Problem` schema.
- **Not implemented -- i18n of API descriptions**: All descriptions are English-only; no language parameter or Accept-Language support.

## Standards & References
- OpenAPI Specification 3.1.0 (https://spec.openapis.org/oas/v3.1.0)
- JSON Schema Draft 2020-12 (referenced by OAS 3.1.0 for schema validation)
- Swagger UI (https://swagger.io/tools/swagger-ui/) for interactive API exploration
- OAuth 2.0 Authorization Code Flow (RFC 6749) for security scheme definitions
- NL API Design Rules (https://docs.geostandaarden.nl/api/API-Designrules/) for Dutch government API compliance
- RFC 7807 Problem Details for HTTP APIs (for standardized error responses)
- Redocly CLI (https://redocly.com/docs/cli/) for OAS validation (see `oas-validation` spec)

## Cross-References
- **oas-validation**: Validates that the generated OAS output passes `redocly lint` with zero errors. Covers `$ref` resolution, composition cleanup, server URL absoluteness, operationId uniqueness, and tag integrity. This spec focuses on generation features; `oas-validation` focuses on output correctness.
- **mcp-discovery**: The MCP discovery endpoint (`/api/mcp/v1/discover`) provides a complementary API discovery mechanism optimized for AI agents. The OpenAPI spec serves human developers and code generation tools; MCP discovery serves LLM-based integrations.
- **api-test-coverage**: (referenced in `unit-test-coverage` spec) Test coverage for the OAS generation endpoints should verify that generated specs are valid and complete.
- **auth-system**: The RBAC authorization model documented in the auth-system spec drives the OAuth2 scope generation in OAS output.

## Specificity Assessment
- **Highly specific and implementable**: The spec provides 14 requirements with 40+ scenarios covering all aspects of OAS generation: auto-generation, property mapping, CRUD documentation, authentication, examples, Swagger UI, YAML export, versioning, real-time regeneration, server URLs, NLGov compliance, multi-register organization, extended endpoints, schema name sanitization, composition validation, and i18n.
- **Grounded in implementation**: Requirements reference specific classes (`OasService`, `OasController`, `RegistersController`), methods (`createOas()`, `sanitizePropertyDefinition()`, `extractSchemaGroups()`), and files (`BaseOas.json`, `routes.php`).
- **Competitor-informed**: Strapi's dual-purpose Zod validation + spec generation pattern, Directus's auto-generated REST API per collection, and NocoDB's per-base Swagger endpoint informed the feature scope.
- **Clear separation from oas-validation**: This spec covers generation features; `oas-validation` covers output correctness. No overlap.

## Nextcloud Integration Analysis

**Status**: Partially implemented (core generation pipeline is production-ready; Swagger UI, YAML, versioning, examples, NLGov markers, and i18n are not yet implemented)

**Existing Implementation**: `OasService::createOas()` generates OpenAPI 3.1.0 specs from register/schema definitions using `RegisterMapper` and `SchemaMapper`. The service reads from `BaseOas.json`, populates paths via `addCrudPaths()` and `addExtendedPaths()`, maps properties via `sanitizePropertyDefinition()`, extracts RBAC groups to OAuth2 scopes, and validates integrity via `validateOasIntegrity()`. `OasController` serves the generated spec at two routes (`/api/registers/{id}/oas` for single register, `/api/registers/oas` for all registers), both as `@PublicPage` endpoints. `RegistersController::publishToGitHub()` enables publishing generated OAS to GitHub repositories.

**Nextcloud Core Integration**: The auto-generation pipeline is tightly integrated with Nextcloud's infrastructure. Register and schema metadata stored in Nextcloud's database (via `OCP\AppFramework\Db\Entity` mappers) drives the generation. Server URLs are derived from `IURLGenerator::getAbsoluteURL()`. The security schemes include Nextcloud-native Basic Auth and OAuth2 with scopes derived from Nextcloud group memberships. Routes are registered via `appinfo/routes.php` using Nextcloud's standard routing system. The generated spec is compatible with Nextcloud's own OpenAPI tooling initiative (attribute annotations on controllers).

**Recommendation**: The core generation pipeline is production-ready. Priority enhancements: (1) Swagger UI -- bundle a static HTML page using swagger-ui-dist that loads the generated JSON; serve at `/api/docs/{register}`. (2) YAML format -- use Symfony's YAML component (already a Nextcloud dependency) for JSON-to-YAML conversion. (3) Example payloads -- generate from schema defaults and existing object data via `ObjectMapper::findAll()`. (4) NLGov markers -- add `x-nl-api-design-rules` extension and RFC 7807 error schema. (5) i18n -- leverage Nextcloud's `IL10N` service for auto-generated descriptions. (6) Versioning -- compute SHA-256 hash of generated spec for ETag support.

### Requirement: Error responses never echo a secret-bearing path

An address that is itself the credential (a flow webhook trigger, a run
signal, a public case token, a calendar feed, a share link, an import
progress token) MUST NOT be repeated in any error answer. The problem details
of such a request SHALL have no `instance` member, and no member of the answer
SHALL contain the token, under the unversioned and the `/api/v1/` path alike.

#### Scenario: a webhook delivery with a bad signature
@e2e exclude a machine-to-machine webhook answer with no screen; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a flow with an incoming webhook trigger
- **WHEN** a delivery to `/api/v1/flows/hooks/{token}` fails its signature check and is answered 401
- **THEN** the answer SHALL be problem details without an `instance`
- **AND** no member of the answer SHALL contain the token

#### Scenario: the other refusals of a hook address
@e2e exclude a machine-to-machine webhook answer with no screen; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a request to a flow webhook address
- **WHEN** it is answered 404 or 413
- **THEN** the answer SHALL NOT contain the token

#### Scenario: a share link that is gone
@e2e exclude an error answer of a token address with no screen of its own; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a share link under `/api/shared/{token}`
- **WHEN** it is answered with an error
- **THEN** the answer SHALL have no `instance` and SHALL NOT contain the token
