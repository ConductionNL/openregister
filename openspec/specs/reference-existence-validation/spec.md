---
status: done
---

# reference-existence-validation Specification

## Purpose

TBD - created by archiving change reference-existence-validation. Update Purpose after archive.
## Requirements
### Requirement: Schema properties MUST support a validateReference configuration
Schema property definitions MUST accept a `validateReference` boolean flag that controls whether referenced object existence is checked on save. When not specified, it MUST default to `false` (eventual consistency pattern). The flag MUST be supported on both scalar `$ref` properties and array properties with `items.$ref`.

#### Scenario: Property with validateReference enabled
@e2e exclude a server-side validation rule (save succeeds when a validateReference target exists); no screen exists yet for the validateReference property flag; asserted by PHPUnit
- GIVEN a schema `order` with property:
  ```json
  {
    "assignee": {
      "type": "string",
      "$ref": "person-schema-id",
      "validateReference": true
    }
  }
  ```
- WHEN an object is saved with `assignee` = `"existing-person-uuid"`
- AND a person object with UUID `"existing-person-uuid"` exists in the referenced schema
- THEN the save MUST succeed

#### Scenario: Property with validateReference disabled (default)
@e2e exclude a server-side validation rule (validateReference defaults to false, no existence check) with no screen of its own; asserted by PHPUnit
- GIVEN a schema `order` with property:
  ```json
  {
    "assignee": {
      "type": "string",
      "$ref": "person-schema-id"
    }
  }
  ```
- WHEN an object is saved with `assignee` = `"nonexistent-uuid"`
- THEN the save MUST succeed (no existence check performed)
- AND `validateReference` defaults to `false` when not specified

### Requirement: Save MUST reject objects with invalid references when validateReference is enabled
When `validateReference` is `true`, the save pipeline MUST verify that the referenced UUID exists in the target schema. The check MUST use `MagicMapper::find()` with `_rbac: false` and `_multitenancy: false` to ensure system-level validation regardless of the current user's permissions. Non-existence errors (database errors) MUST be logged as warnings but MUST NOT block the save.

#### Scenario: Single-value reference to nonexistent object
@e2e exclude an HTTP contract (422 with reference-not-found message on save of a dangling single $ref) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with `validateReference: true` on property `assignee` referencing schema `person`
- WHEN an object is saved with `assignee` = `"nonexistent-uuid"`
- AND no person object with UUID `"nonexistent-uuid"` exists
- THEN the save MUST fail with HTTP 422
- AND the error message MUST include the property name, the invalid UUID, and the target schema name
- AND the error message format MUST be: `"Referenced object 'nonexistent-uuid' not found in schema 'person' for property 'assignee'"`

#### Scenario: Array reference with one invalid UUID
@e2e exclude an HTTP contract (422 naming the invalid UUID in an items.$ref array) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with property:
  ```json
  {
    "members": {
      "type": "array",
      "items": {
        "type": "string",
        "$ref": "person-schema-id"
      },
      "validateReference": true
    }
  }
  ```
- WHEN an object is saved with `members` = `["valid-uuid-1", "nonexistent-uuid", "valid-uuid-2"]`
- AND `valid-uuid-1` and `valid-uuid-2` exist but `nonexistent-uuid` does not
- THEN the save MUST fail with HTTP 422
- AND the error message MUST identify `nonexistent-uuid` as the invalid reference

#### Scenario: Array reference with all valid UUIDs
@e2e exclude a server-side validation rule (array of existing UUIDs passes reference validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with `validateReference: true` on an array property
- WHEN an object is saved with an array of UUIDs that all exist in the target schema
- THEN the save MUST succeed

#### Scenario: Null or empty reference value
@e2e exclude a server-side validation rule (null or empty reference values are not validated) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with `validateReference: true` on a non-required property
- WHEN an object is saved with the property set to `null` or `""`
- THEN the save MUST succeed (null/empty references are not validated)

#### Scenario: Empty string UUID in array is skipped
@e2e exclude a server-side validation rule (empty strings in a reference array are skipped) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with `validateReference: true` on an array property
- WHEN an object is saved with `members` = `["valid-uuid", "", "another-valid-uuid"]`
- THEN only `"valid-uuid"` and `"another-valid-uuid"` MUST be validated
- AND empty string entries MUST be skipped without error

### Requirement: Reference validation MUST resolve target schema via existing $ref resolution
The validation MUST use the same `resolveSchemaReference()` mechanism that SaveObject already uses for `$ref` resolution. This method supports numeric IDs, UUIDs, slugs, JSON Schema paths (`#/components/schemas/Name`), and full URLs. Resolved schema IDs MUST be cached in `$schemaReferenceCache` for performance across multiple validations in the same request.

#### Scenario: $ref as schema ID
@e2e exclude a PHP service call (resolveSchemaReference by numeric ID) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref: "42"` and `validateReference: true`
- WHEN validation resolves the target schema
- THEN it MUST use `resolveSchemaReference("42")` to find the schema by numeric ID

#### Scenario: $ref as schema UUID
@e2e exclude a PHP service call (resolveSchemaReference by UUID) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref: "550e8400-e29b-41d4-a716-446655440000"` and `validateReference: true`
- WHEN validation resolves the target schema
- THEN it MUST use `resolveSchemaReference()` to find the schema by UUID

#### Scenario: $ref as schema slug
@e2e exclude a PHP service call (resolveSchemaReference by case-insensitive slug) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref: "person"` and `validateReference: true`
- WHEN validation resolves the target schema
- THEN it MUST resolve `"person"` to the schema by case-insensitive slug match

#### Scenario: $ref as JSON Schema path
@e2e exclude a PHP service call (resolveSchemaReference from a #/components/schemas path) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref: "#/components/schemas/Contactgegevens"` and `validateReference: true`
- WHEN validation resolves the target schema
- THEN it MUST extract `"Contactgegevens"` from the path and resolve by slug

#### Scenario: $ref as URL
@e2e exclude a PHP service call (resolveSchemaReference from a URL path) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref: "https://example.com/schemas/person"` and `validateReference: true`
- WHEN validation resolves the target schema
- THEN it MUST extract `"person"` from the URL path and resolve by slug

#### Scenario: Unresolvable $ref logs warning but does not block save
@e2e exclude a PHP service call (unresolvable $ref logs a warning and does not block save) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref: "nonexistent-schema"` and `validateReference: true`
- WHEN `resolveSchemaReference()` returns `null`
- THEN a warning MUST be logged with the property name and reference value
- AND the save MUST proceed without blocking (graceful degradation)

### Requirement: Reference validation MUST work with the object's register context
The existence check MUST look for the referenced object in the correct register. The target register is determined by: (1) the `register` property on the schema property definition (explicit cross-register), or (2) the object's own register (same-register default). When the target register cannot be resolved, a warning MUST be logged and validation MUST be skipped for that property.

#### Scenario: Same-register reference
@e2e exclude a server-side storage rule (existence check queries the object's own register) with no screen of its own; asserted by PHPUnit
- GIVEN an object in register `procest` with a `$ref` property pointing to schema `person`
- AND `person` schema exists in register `procest`
- WHEN the reference is validated
- THEN the existence check MUST query register `procest` for the person object

#### Scenario: Cross-register reference with explicit register
@e2e exclude a server-side storage rule (existence check queries the explicit cross-register target) with no screen of its own; asserted by PHPUnit
- GIVEN a property with:
  ```json
  {
    "owner": {
      "type": "string",
      "$ref": "person-schema-id",
      "register": "shared-register-id",
      "validateReference": true
    }
  }
  ```
- WHEN the reference is validated
- THEN the existence check MUST query the register specified in `register` config, not the object's own register

#### Scenario: Cross-register reference with unresolvable register
@e2e exclude a PHP service call (unresolvable register in getCachedRegister logs a warning and skips validation) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `register: "deleted-register-id"` and `validateReference: true`
- WHEN the register cannot be found via `getCachedRegister()`
- THEN a warning MUST be logged with the property name and register ID
- AND the reference validation MUST be skipped for that property (graceful degradation)

### Requirement: Reference validation MUST NOT impact update operations for unchanged references
On updates (PUT/PATCH), properties whose values have not changed MUST NOT be re-validated. This is critical for data consistency: if a referenced object has been soft-deleted after the initial save, an update that does not change the reference value MUST NOT fail. The comparison MUST use strict equality (`===`) between old and new values.

#### Scenario: Update with unchanged reference
@e2e exclude a server-side validation rule (unchanged reference on PUT/PATCH is not re-validated) with no screen of its own; asserted by PHPUnit
- GIVEN an existing object with `assignee` = `"person-uuid"` and `validateReference: true`
- AND the referenced person has since been deleted
- WHEN the object is updated with `assignee` = `"person-uuid"` (same value)
- THEN the save MUST succeed (unchanged values are not re-validated)

#### Scenario: Update with changed reference
@e2e exclude an HTTP contract (422 on PUT/PATCH changing a reference to a nonexistent UUID) with no screen of its own; asserted by PHPUnit
- GIVEN an existing object with `assignee` = `"old-person-uuid"`
- WHEN the object is updated with `assignee` = `"new-person-uuid"`
- AND `new-person-uuid` does not exist
- THEN the save MUST fail with HTTP 422

#### Scenario: Update with changed array reference
@e2e exclude a server-side validation rule (a changed reference array re-validates every UUID) with no screen of its own; asserted by PHPUnit
- GIVEN an existing object with `members` = `["uuid-1", "uuid-2"]` and `validateReference: true`
- WHEN the object is updated with `members` = `["uuid-1", "uuid-3"]`
- AND `["uuid-1", "uuid-2"]` !== `["uuid-1", "uuid-3"]` (array changed)
- THEN ALL UUIDs in the new array MUST be validated (including `uuid-1` which was already present)
- AND if `uuid-3` does not exist, the save MUST fail with HTTP 422

### Requirement: Soft-deleted references MUST be treated as nonexistent
When `validateReference` is `true` and the referenced object has been soft-deleted (has `deletedAt` metadata set), the reference MUST be treated as nonexistent. The `MagicMapper::find()` method used for validation MUST exclude soft-deleted objects from its results by default.

#### Scenario: Reference to soft-deleted object on create
@e2e exclude a server-side validation rule (soft-deleted target treated as nonexistent on create, 422) with no screen of its own; asserted by PHPUnit
- GIVEN a person object `person-1` that has been soft-deleted (has `deletedAt` in metadata)
- AND a schema with `validateReference: true` on property `assignee` referencing `person`
- WHEN a new order is created with `assignee` = `"person-1-uuid"`
- THEN the save MUST fail with HTTP 422
- AND the error message MUST indicate the referenced object was not found

#### Scenario: Reference to soft-deleted object on update with changed value
@e2e exclude a server-side validation rule (unchanged reference to a soft-deleted target passes on update) with no screen of its own; asserted by PHPUnit
- GIVEN an existing order with `assignee` = `"person-1-uuid"` (valid at creation time)
- AND person `person-1` has since been soft-deleted
- WHEN the order is updated with `assignee` = `"person-1-uuid"` (same value, unchanged)
- THEN the save MUST succeed (unchanged reference bypass)

#### Scenario: Reference to hard-deleted object
@e2e exclude a PHP service call (MagicMapper::find throws DoesNotExistException for a hard-deleted target, 422) with no screen of its own; asserted by PHPUnit
- GIVEN a person object that has been permanently removed from the database
- AND a schema with `validateReference: true` on property `assignee`
- WHEN a new order is created referencing that person's UUID
- THEN `MagicMapper::find()` MUST throw `DoesNotExistException`
- AND the save MUST fail with HTTP 422

### Requirement: Batch reference validation MUST be optimized for bulk imports
When objects are imported in bulk via `ImportService` or `SaveObjects` (bulk save pipeline), reference validation MUST be batched to avoid N+1 query patterns. The system MUST collect all unique reference UUIDs across all objects in the batch, validate them in a single pass per target schema, and cache results for the duration of the import operation.

#### Scenario: Bulk import with 100 objects referencing the same schema
@e2e exclude a server-side performance rule (bulk import batches reference lookups, at most 50 UUIDs per query) with no screen of its own; asserted by PHPUnit
- GIVEN 100 order objects being imported, each with `assignee` referencing the `person` schema
- AND the 100 objects reference 20 unique person UUIDs
- WHEN the bulk import processes reference validation
- THEN the system MUST collect all 20 unique UUIDs first
- AND MUST validate them in batched queries (batch size <= 50 per query)
- AND the total database queries for reference validation MUST NOT exceed ceil(20/50) = 1 query
- AND each UUID's existence result MUST be cached for reuse by subsequent objects in the batch

#### Scenario: Bulk import with mixed valid and invalid references
@e2e exclude a server-side validation rule (bulk import collects all reference errors and saves the valid objects) with no screen of its own; asserted by PHPUnit
- GIVEN 50 objects being imported with `validateReference: true`
- AND 5 of the 50 objects reference nonexistent UUIDs
- WHEN the bulk import processes reference validation
- THEN the system MUST collect all validation errors before reporting
- AND the error response MUST include all 5 failed objects with their respective invalid UUIDs
- AND the 45 valid objects MUST still be saved (partial success model for imports)

#### Scenario: Bulk import with cross-schema references in a single batch
@e2e exclude a server-side performance rule (one batched validation query per target schema) with no screen of its own; asserted by PHPUnit
- GIVEN a batch of 30 objects where 10 reference `person`, 10 reference `product`, and 10 reference `category`
- WHEN batch reference validation runs
- THEN the system MUST group UUIDs by target schema
- AND MUST execute at most 3 batched validation queries (one per target schema)

### Requirement: Validation error reporting MUST include structured diagnostic information
When reference validation fails, the error response MUST include machine-readable diagnostic information beyond the human-readable message. This enables API consumers to programmatically handle validation failures.

#### Scenario: Single validation error with structured response
@e2e exclude an HTTP contract (422 body with message, error and details for a reference failure) with no screen of its own; asserted by PHPUnit and Newman
- GIVEN a save that fails reference validation on property `assignee`
- WHEN the HTTP 422 response is returned
- THEN the response body MUST include:
  ```json
  {
    "message": "Referenced object 'nonexistent-uuid' not found in schema 'person' for property 'assignee'",
    "error": "validation_error",
    "details": {
      "property": "assignee",
      "referenceUuid": "nonexistent-uuid",
      "targetSchema": "person",
      "targetRegister": "procest",
      "validationType": "reference_existence"
    }
  }
  ```

#### Scenario: Multiple validation errors collected in a single response
@e2e exclude an HTTP contract (422 details array with one entry per failed reference property) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with `validateReference: true` on properties `assignee` and `reviewer`
- AND both properties reference nonexistent UUIDs
- WHEN the object is saved
- THEN the save MUST fail with HTTP 422
- AND the error response MUST include details for BOTH failed properties
- AND the `details` field MUST be an array with entries for each failed property

### Requirement: Circular reference chains MUST be detected during validation
When two or more schemas have mutual `$ref` properties with `validateReference: true`, the system MUST detect circular reference chains during validation to prevent infinite validation loops. A visited-set pattern MUST track which objects are currently being validated in the call stack.

#### Scenario: Two schemas with mutual references and cascade creation
@e2e exclude a server-side validation rule (cascade creation with mutual $refs validates against the current save context) with no screen of its own; asserted by PHPUnit
- GIVEN schema `incident` has property `notes` with `$ref: "note"`, `validateReference: true`, and `inversedBy: "incident"`
- AND schema `note` has property `incident` with `$ref: "incident"`, `validateReference: true`
- WHEN an incident is created with inline note objects (cascade creation)
- THEN the cascade creation handler MUST create the notes first
- AND reference validation on the notes' `incident` property MUST detect the parent is being created in the same transaction
- AND the validation MUST succeed (parent object is in the current save context)

#### Scenario: Self-referencing schema
@e2e exclude a server-side validation rule (self-referencing schema validates without looping) with no screen of its own; asserted by PHPUnit
- GIVEN schema `category` has property `parentCategory` with `$ref: "category"` and `validateReference: true`
- WHEN a category is created with `parentCategory` pointing to an existing category
- THEN the validation MUST succeed
- AND the system MUST NOT enter an infinite loop checking references

#### Scenario: Deeply nested circular chain
@e2e exclude a server-side validation rule (circular reference depth bounded at 10 with a warning) with no screen of its own; asserted by PHPUnit
- GIVEN schemas A -> B -> C -> A, each with mutual `$ref` and `validateReference: true`
- WHEN object A is created with inline cascade creation of B and C
- THEN the validation depth MUST be bounded (maximum 10 levels, consistent with `ReferentialIntegrityService::MAX_DEPTH`)
- AND a warning MUST be logged if the depth limit is reached

### Requirement: External URL references MUST support configurable validation
When a `$ref` property contains a full URL pointing to an external system, the system MUST support optional HTTP-based existence validation. This MUST be controlled by a `validateExternalReference` boolean flag (separate from `validateReference`) and MUST respect timeout and retry configuration.

#### Scenario: External URL reference with validation enabled
@e2e exclude an external system (HTTP HEAD to a validateExternalReference URL, fail-open on timeout) with no screen of its own; asserted by PHPUnit
- GIVEN a property with:
  ```json
  {
    "sourceDocument": {
      "type": "string",
      "$ref": "https://api.example.com/documents",
      "validateExternalReference": true,
      "externalValidationTimeout": 5000
    }
  }
  ```
- WHEN an object is saved with `sourceDocument` = `"https://api.example.com/documents/doc-123"`
- THEN the system MUST perform an HTTP HEAD request to the URL
- AND if the response status is 200-299, the validation MUST succeed
- AND if the response status is 404, the validation MUST fail with HTTP 422
- AND if the request times out (> 5000ms), the validation MUST log a warning and succeed (fail-open)

#### Scenario: External URL reference with validation disabled (default)
@e2e exclude an external system rule (no HTTP request without validateExternalReference) with no screen of its own; asserted by PHPUnit
- GIVEN a property with `$ref` pointing to an external URL and no `validateExternalReference` flag
- WHEN an object is saved with a URL value
- THEN no HTTP request MUST be made to validate the URL
- AND the save MUST succeed regardless of the URL's validity

#### Scenario: External reference validation respects Nextcloud proxy settings
@e2e exclude an external system (outbound reference check uses the Nextcloud proxy from IConfig) with no screen of its own; asserted by PHPUnit
- GIVEN a Nextcloud instance configured with an HTTP proxy
- WHEN external reference validation performs an HTTP request
- THEN the request MUST use the proxy configuration from Nextcloud's `IConfig` (`proxy`, `proxyuserpwd`)

### Requirement: Validation results MUST be cached within a request scope
To avoid repeated database lookups when multiple objects reference the same target, validation results MUST be cached for the duration of the HTTP request. The `$schemaReferenceCache` in `SaveObject` MUST be extended to cache existence check results alongside schema resolution results.

#### Scenario: Two objects referencing the same UUID in a single request
@e2e exclude a server-side performance rule (one existence query per UUID per request, cached) with no screen of its own; asserted by PHPUnit
- GIVEN two objects are saved in the same HTTP request (e.g., cascade creation)
- AND both reference `person-uuid` with `validateReference: true`
- WHEN the first object validates `person-uuid` and confirms it exists
- THEN the second object's validation of `person-uuid` MUST use the cached result
- AND only 1 database query MUST be executed for the existence check (not 2)

#### Scenario: Cache invalidation on object creation within the same request
@e2e exclude a server-side cache rule (existence cache updated after cascade-created child) with no screen of its own; asserted by PHPUnit
- GIVEN a cascade creation that first creates a child object, then validates a parent's reference to that child
- WHEN the child object is created successfully
- THEN the existence cache MUST be updated to include the newly created child's UUID
- AND subsequent validation of references to that child MUST succeed

#### Scenario: Cache scope limited to current request
@e2e exclude a server-side cache rule (existence cache does not persist across HTTP requests) with no screen of its own; asserted by PHPUnit
- GIVEN a validated reference from a previous HTTP request
- WHEN a new HTTP request begins
- THEN the existence cache MUST be empty (no cross-request caching)
- AND all references MUST be re-validated against the database

### Requirement: Admin users MUST be able to bypass reference validation
System administrators MUST be able to bypass reference validation when performing data maintenance operations (e.g., restoring backups, migrating data between registers). This MUST be controlled via a `_skipValidation` parameter on the API, restricted to admin users only.

#### Scenario: Admin bypasses validation via API parameter
@e2e exclude an HTTP contract (POST with _skipValidation by an admin bypasses reference validation) with no screen of its own; asserted by PHPUnit
- GIVEN an admin user making a POST request with `_skipValidation: true`
- AND the object references a nonexistent UUID with `validateReference: true`
- WHEN the save is processed
- THEN reference validation MUST be skipped entirely
- AND the save MUST succeed with the invalid reference stored

#### Scenario: Non-admin user attempts to bypass validation
@e2e exclude an authorisation rule (_skipValidation ignored for non-admins, 422 on invalid reference) with no screen of its own; asserted by PHPUnit
- GIVEN a non-admin user making a POST request with `_skipValidation: true`
- WHEN the save is processed
- THEN the `_skipValidation` parameter MUST be ignored
- AND reference validation MUST proceed normally
- AND if the reference is invalid, the save MUST fail with HTTP 422

#### Scenario: Admin bypass logged for audit trail
@e2e exclude a server-side audit rule (reference_validation_bypassed audit entry on admin _skipValidation) with no screen of its own; asserted by PHPUnit
- GIVEN an admin uses `_skipValidation: true` to save an object with invalid references
- WHEN the save succeeds
- THEN an audit trail entry MUST be created with `action: reference_validation_bypassed`
- AND the entry MUST include the admin user ID, property names, and invalid UUIDs

### Requirement: Reference validation MUST work in GraphQL mutations
GraphQL create and update mutations that flow through `ObjectService::saveObject()` MUST trigger the same reference validation as REST API saves. Validation errors MUST be surfaced as GraphQL errors with the `VALIDATION_ERROR` code via `GraphQLResolver::resolveCreate()` and `GraphQLResolver::resolveUpdate()`.

#### Scenario: GraphQL create mutation with invalid reference
@e2e exclude an HTTP contract (GraphQL create mutation returns VALIDATION_ERROR for an invalid reference) with no screen of its own; asserted by PHPUnit
- GIVEN a GraphQL mutation:
  ```graphql
  mutation {
    createOrder(input: { assignee: "nonexistent-uuid", title: "Test" }) {
      id
      assignee
    }
  }
  ```
- AND the `order` schema has `validateReference: true` on `assignee`
- WHEN the mutation is executed
- THEN `ObjectService::saveObject()` MUST throw `ValidationException`
- AND `GraphQLResolver::resolveCreate()` MUST catch the exception
- AND MUST return a GraphQL error with `extensions.code: "VALIDATION_ERROR"`
- AND the error message MUST include the property name and invalid UUID

#### Scenario: GraphQL update mutation with changed invalid reference
@e2e exclude an HTTP contract (GraphQL update mutation returns VALIDATION_ERROR for a changed invalid reference) with no screen of its own; asserted by PHPUnit
- GIVEN an existing order with `assignee: "valid-uuid"`
- AND a GraphQL mutation updating `assignee` to `"nonexistent-uuid"`
- WHEN the mutation is executed
- THEN the same validation and error handling MUST apply as for create mutations

#### Scenario: GraphQL batch mutation with partial failures
@e2e exclude an HTTP contract (GraphQL batch mutation returns partial results with VALIDATION_ERROR) with no screen of its own; asserted by PHPUnit
- GIVEN a GraphQL mutation that creates multiple objects in sequence
- AND one object has an invalid reference while others are valid
- WHEN the mutation is executed
- THEN the valid objects MUST be created successfully
- AND the invalid object MUST return a GraphQL error with `VALIDATION_ERROR`
- AND partial results MUST be returned per the GraphQL specification

### Requirement: Async validation MUST be supported for large batch operations
For batch operations exceeding a configurable threshold (default: 500 objects), the system MUST support asynchronous reference validation via a Nextcloud background job. The initial save MUST proceed with a `validationStatus: pending` flag, and the background job MUST validate references post-save and flag invalid objects.

#### Scenario: Batch import exceeding async threshold
@e2e exclude a background job (BackgroundValidationJob queued for imports above the async threshold, validationStatus pending) with no screen of its own; asserted by PHPUnit
- GIVEN 1000 objects being imported with `validateReference: true`
- AND the async validation threshold is set to 500
- WHEN the import processes reference validation
- THEN the system MUST save all objects immediately with `_validationStatus: "pending"` in metadata
- AND a `BackgroundValidationJob` MUST be queued via `IJobList::add()`
- AND the API response MUST include `validationJobId` for status polling

#### Scenario: Background validation job completes successfully
@e2e exclude a background job (BackgroundValidationJob sets _validationStatus and sends a notification) with no screen of its own; asserted by PHPUnit
- GIVEN a `BackgroundValidationJob` processes 1000 objects
- AND 50 objects have invalid references
- WHEN the job completes
- THEN the 50 invalid objects MUST have `_validationStatus: "failed"` set in metadata
- AND the 950 valid objects MUST have `_validationStatus: "valid"` set
- AND a notification MUST be sent to the importing user via Nextcloud's `INotificationManager`

#### Scenario: Background validation job with transient errors
@e2e exclude a background job (BackgroundValidationJob retries transient database errors with backoff) with no screen of its own; asserted by PHPUnit
- GIVEN the database is temporarily unavailable during background validation
- WHEN the job encounters a connection error
- THEN the job MUST be retried up to 3 times with exponential backoff
- AND objects that could not be validated MUST have `_validationStatus: "retry_pending"`

### Requirement: Validation events MUST be dispatched for notification and extensibility
The reference validation pipeline MUST dispatch Nextcloud events via `IEventDispatcher` at key points, allowing other apps and listeners to react to validation outcomes. The dispatched event value-objects (`ReferenceValidatedEvent`, `ReferenceValidationFailedEvent`) MUST expose the validated reference context — property name, referenced UUID, target schema slug, and target register — via getters so listeners can route on it without re-deriving it from the object data.

#### Scenario: Validation failure event dispatched
@e2e exclude a background event (ReferenceValidationFailedEvent dispatched before ValidationException) with no screen of its own; asserted by PHPUnit
- GIVEN a save that fails reference validation
- WHEN the `ValidationException` is about to be thrown
- THEN a `ReferenceValidationFailedEvent` MUST be dispatched with:
  - The object data that was being saved
  - The property name, invalid UUID, and target schema
  - The register and schema context
- AND other apps MAY listen to this event for custom notification or logging

#### Scenario: Validation success event dispatched for monitored schemas
@e2e exclude a background event (ReferenceValidationSucceededEvent dispatched only with emitValidationEvents) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with `configuration.emitValidationEvents: true`
- AND a save succeeds with all references validated
- WHEN the save completes
- THEN a `ReferenceValidationSucceededEvent` MUST be dispatched with the validated property names and UUIDs
- AND this event MUST only be dispatched when `emitValidationEvents` is enabled (performance optimization)

#### Scenario: Event listeners do not block the save pipeline
@e2e exclude a background listener rule (a throwing listener does not affect the save pipeline) with no screen of its own; asserted by PHPUnit
- GIVEN a registered listener for `ReferenceValidationFailedEvent`
- AND the listener throws an exception
- WHEN the event is dispatched
- THEN the exception MUST be caught and logged
- AND the original validation error MUST still be returned to the client
- AND the save pipeline MUST NOT be affected by listener failures

#### Scenario: Validation event value-objects expose the reference context via getters
@e2e exclude a PHP event value-object contract (reference context getters on ReferenceValidated/FailedEvent) with no screen of its own; asserted by PHPUnit
- GIVEN a `ReferenceValidatedEvent` or `ReferenceValidationFailedEvent` is dispatched for property `assignee` referencing UUID `person-uuid` in target schema slug `person` within register `procest`
- WHEN a listener reads the event
- THEN `getPropertyName()` MUST return `"assignee"`
- AND `getReferencedUuid()` MUST return `"person-uuid"`
- AND `getTargetSchemaSlug()` MUST return `"person"` (the slug or raw `$ref`)
- AND `getTargetRegister()` MUST return `"procest"`, or `null` when no register context applied to the lookup

### Requirement: Schema-configurable validation strictness levels MUST be supported
Schemas MUST support a `validationStrictness` configuration that controls the severity of reference validation failures. Three levels MUST be supported: `strict` (fail on invalid reference, default when `validateReference: true`), `warn` (log warning but allow save), and `off` (no validation).

#### Scenario: Strict validation (default)
@e2e exclude a server-side validation rule (strict strictness is the default, 422 on a dangling reference); no screen exists yet for validationStrictness; asserted by PHPUnit
- GIVEN a schema property with `validateReference: true` and no `validationStrictness` set
- WHEN an object is saved with a nonexistent reference
- THEN the save MUST fail with HTTP 422 (same as current behavior)

#### Scenario: Warn-level validation
@e2e exclude a server-side validation rule (warn strictness saves with _warnings and _validationStatus warnings); no screen exists yet for validationStrictness; asserted by PHPUnit
- GIVEN a schema property with:
  ```json
  {
    "assignee": {
      "type": "string",
      "$ref": "person",
      "validateReference": true,
      "validationStrictness": "warn"
    }
  }
  ```
- WHEN an object is saved with `assignee` = `"nonexistent-uuid"`
- THEN the save MUST succeed
- AND a warning MUST be logged: `"[SaveObject] Reference validation warning: Referenced object 'nonexistent-uuid' not found in schema 'person' for property 'assignee'"`
- AND the response MUST include a `_warnings` array with the validation warning
- AND `_validationStatus` in metadata MUST be set to `"warnings"`

#### Scenario: Off-level validation overrides validateReference
@e2e exclude a server-side validation rule (off strictness skips validation); no screen exists yet for validationStrictness; asserted by PHPUnit
- GIVEN a schema property with `validateReference: true` and `validationStrictness: "off"`
- WHEN an object is saved with a nonexistent reference
- THEN no validation check MUST be performed
- AND the save MUST succeed silently

### Requirement: Reference-validation exceptions MUST expose a structured diagnostic payload
The two `ValidationException` subclasses raised on the reference-existence path (`ReferenceValidationException`, `CircularReferenceException`) MUST expose their diagnostic data as a structured `toArray()` payload and via individual getters, so that controllers can surface a machine-readable error without re-parsing the human-readable message. Both subclasses MUST default the HTTP code to 422 and MUST build a structured default message from their fields when no explicit message is supplied.

This is the exception-level contract that the HTTP 422 `details` envelope (see
"Validation error reporting MUST include structured diagnostic information") is
mapped from; the key names differ deliberately because `toArray()` is the
internal diagnostic shape and `details` is the public API envelope.

#### Scenario: ReferenceValidationException toArray shape

- GIVEN a `ReferenceValidationException` constructed with
  `propertyName = "assignee"`, `referencedUuid = "nonexistent-uuid"`,
  `targetSchemaSlug = "person"`, `targetRegister = "procest"`
- WHEN `toArray()` is called
- THEN it MUST return exactly the keys `propertyName`, `referencedUuid`,
  `targetSchemaSlug`, `targetRegister`, `message`, `code`
- AND `code` MUST be `422`
- AND `message` MUST be
  `"Referenced object 'nonexistent-uuid' not found in schema 'person' for property 'assignee'"`
  when no explicit message was supplied
- AND `getPropertyName()`, `getReferencedUuid()`, `getTargetSchemaSlug()`, and
  `getTargetRegister()` MUST each return the corresponding constructor value
  unchanged
- @e2e exclude covered by tests/Unit/Exception/ReferenceExceptionsShapeTest.php::testReferenceValidationExceptionToArrayShape (phpunit)

#### Scenario: CircularReferenceException toArray shape

- GIVEN a `CircularReferenceException` constructed with
  `referencedUuid = "obj-a"`, `targetSchemaSlug = "incident"`, and a non-empty
  `cycle` array of `(register, schema, uuid)` entries
- WHEN `toArray()` is called
- THEN it MUST return exactly the keys `referencedUuid`, `targetSchemaSlug`,
  `cycle`, `message`, `code`
- AND `code` MUST be `422`
- AND `cycle` MUST contain the visited chain that triggered detection
- AND `getReferencedUuid()`, `getTargetSchemaSlug()`, and `getCycle()` MUST each
  return the corresponding constructor value unchanged
- @e2e exclude covered by tests/Unit/Exception/ReferenceExceptionsShapeTest.php::testCircularReferenceExceptionToArrayShape (phpunit)

#### Scenario: Default message built from fields

- GIVEN a `CircularReferenceException` constructed with no `message` argument
- WHEN the exception is inspected
- THEN `getMessage()` MUST be
  `"Circular reference detected for object '<referencedUuid>' in schema '<targetSchemaSlug>'"`
- @e2e exclude covered by tests/Unit/Exception/ReferenceExceptionsShapeTest.php::testCircularReferenceDefaultMessageIsBuiltFromFields (phpunit)
