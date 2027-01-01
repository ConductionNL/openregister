---
status: done
retrofit: true
---

# Object Lifecycle

**Status**: in-progress

**OpenSpec changes**:
- `tighten-relation-detection-heuristic` (active) — relation detection records a string in `@self.relations` only when it is a UUID/prefixed-UUID/URL or a schema-declared reference property; removes the loose "8+ chars with hyphen/underscore" heuristic that polluted the map with dates, enum values, and business identifiers. Correctness fix to a derived field; no schema/lifecycle/aggregation/notification change.
- `fk-graph-lifecycle-transitions` — adds declarative FK-scoped graph transition mode (in-progress)
- `lifecycle-declarative-conditions` — adds an optional declarative JSONLogic `condition` (plus a `message`) on a lifecycle transition, refusing the save with `lifecycle-condition-unmet` when it does not hold; malformed conditions are rejected at schema-save time (in-progress)
- `lifecycle-auto-transitions`: lets a transition declare `autoWhen` (a JSONLogic rule) and `executionMode` (`sync` by default, or `async`), so OpenRegister fires it through the named-transition engine after a write, bounded by a loop cap; malformed or graph-mode declarations are refused at schema-save time (in-progress)
- `object-slugs-configurable-and-unique` — `objectSlugField` / `objectSlugSuffix` persist through schema save, import and the schema editor; object slugs are unique per register + schema (a collision saves the object without a slug and logs both uuids, or appends a UTC date-time suffix when opted in), frozen once set, applied identically in bulk save; a duplicated slug answers 409 on lookup; `occ openregister:backfill-slugs` fills missing slugs (a set slug is never rewritten) and reports existing duplicates (archived 2026-11-05: `openspec/changes/archive/2026-11-05-object-slugs-configurable-and-unique/`)

## Purpose


Describes the internal pipeline that governs how OpenRegister objects are created, read, updated, and deleted. This capability covers the layered handler pattern used to decompose the save, validate, cache, metadata-hydration, and bulk processing concerns, and is the foundation on which all higher-level capabilities (schema hooks, RBAC, retention, audit trail) attach their side effects.

## Requirements

### REQ-001: The system MUST process object mutations through a layered save pipeline

Every create or update operation on an object MUST be processed through a layered handler pipeline before persisting. For a single object the entry point is `SaveObject::saveObject()`, which invokes validation, metadata hydration, computed field resolution, and relation cascade handlers in sequence before calling the mapper's insert/update. For bulk operations the entry point is `SaveObjects::saveObjects()`, which delegates to `SaveObject::saveObject()` per item after preparation and chunking. The pipeline MUST be deterministic: the same input object with the same schema MUST always produce the same persisted state and version increment.

#### Scenario: Single object create flows through full pipeline
@e2e exclude a PHP service call (SaveObject::saveObject() runs validation, hydration, computed fields and relation cascade before insert) with no screen of its own; asserted by PHPUnit
- **GIVEN** a valid object payload for schema `meldingen` in register `gemeente`
- **WHEN** `SaveObject::saveObject()` is invoked
- **THEN** the pipeline MUST invoke validation, metadata hydration, computed field resolution, and relation cascade handlers in order before calling the mapper's insert/update
- **AND** the resulting entity MUST have a non-null `uuid`, `version`, and `created` timestamp

#### Scenario: Pipeline short-circuits on validation failure
@e2e exclude a server-side rule (the save pipeline returns a validation error before any database write) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object payload that fails schema validation (missing required field)
- **WHEN** the save pipeline is invoked
- **THEN** the pipeline MUST return a validation error response before reaching the persistence step
- **AND** no database write MUST occur

### REQ-002: Object validation MUST enforce schema constraints before persistence

The `ValidateObject` and `ValidationHandler` MUST check all object field values against the schema's property definitions (type, format, required, enum, pattern) before the object is persisted. Validation errors MUST be collected and returned as a structured array, not as exceptions.

#### Scenario: Required field missing
@e2e exclude a server-side rule (ValidationHandler reports a missing required field) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has a required property `omschrijving`
- **WHEN** an object without `omschrijving` is validated
- **THEN** `ValidationHandler` MUST return `["omschrijving" => "Field is required"]`

#### Scenario: Bulk validation collects all errors
@e2e exclude a PHP service call (BulkValidationHandler passes valid rows and returns per-field errors for invalid ones) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bulk import payload of 50 objects, 5 of which have type mismatches
- **WHEN** `BulkValidationHandler` validates the batch
- **THEN** the 45 valid objects MUST proceed and the 5 invalid ones MUST be returned as failed with per-field error details
- **AND** the successful objects MUST NOT be blocked by the failures

### REQ-003: Object reads MUST be served from cache when available

`CacheHandler` MUST cache retrieved objects by their UUID key. A cache hit MUST bypass the database query entirely. Cache MUST be invalidated on any successful save or delete of the same UUID. The cache strategy MUST be transparent to callers of the object service layer.

#### Scenario: Cache hit bypasses database
@e2e exclude an HTTP contract (a second GET of a cached object within the TTL skips the database) with no screen of its own; the API check is Newman's job
- **GIVEN** object `abc-123` was previously fetched and cached
- **WHEN** a second request for `abc-123` arrives within the cache TTL
- **THEN** the response MUST be served from cache without a database query

#### Scenario: Save invalidates cache
@e2e exclude a PHP service call (CrudHandler evicts the cache entry on update) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `abc-123` is in cache
- **WHEN** `CrudHandler` persists an update to `abc-123`
- **THEN** the cache entry for `abc-123` MUST be evicted before the updated object is returned

### REQ-004: Bulk object operations MUST use chunked processing

When handling batches of objects, `SaveObjects` (assisted by its sub-handler `PreparationHandler`) MUST split the batch into configurable chunks to limit memory consumption and enable partial-success reporting. Chunk processing is implemented by `SaveObjects`' internal `processObjectsChunk()` — the former standalone `ChunkProcessingHandler` was an uncalled duplicate and has been removed. Each chunk MUST be processed independently so that a failure in one chunk does not roll back already-persisted chunks.

#### Scenario: Large import is chunked
@e2e exclude a server-side rule (SaveObjects processes a large import in chunks of 100) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bulk import of 5000 objects with chunk size 100
- **WHEN** `SaveObjects` processes the import
- **THEN** objects MUST be processed in groups of 100
- **AND** the response MUST include a `processed`, `failed`, and `skipped` count per chunk
- **AND** a failure in chunk 30 MUST NOT roll back objects from chunks 1–29

### REQ-005: Object metadata MUST be hydrated before persistence

`MetadataHydrationHandler` MUST populate system-managed fields (uuid, created, updated, version, organisationId, application) on every object before it is inserted or updated. Computed fields MUST be evaluated after user-provided data is set, so computations can reference other field values.

#### Scenario: UUID assigned on first save
@e2e exclude a PHP service call (MetadataHydrationHandler assigns a UUIDv4 on first save) with no screen of its own; asserted by PHPUnit
- **GIVEN** a new object is submitted without a uuid
- **WHEN** `MetadataHydrationHandler` processes it
- **THEN** a UUIDv4 MUST be assigned to the `uuid` field
- **AND** `created` and `updated` MUST both be set to the current UTC timestamp

#### Scenario: Computed field references sibling field
@e2e exclude a server-side rule (ComputedFieldHandler derives a field from sibling fields after hydration) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has a computed field `volledigeNaam` that concatenates `voornaam` and `achternaam`
- **WHEN** an object with `voornaam: "Jan"` and `achternaam: "Janssen"` is saved
- **THEN** `ComputedFieldHandler` MUST set `volledigeNaam: "Jan Janssen"` after hydration

### Requirement: Declared initial lifecycle state applied on create

`LifecycleInitialStateListener::handle()` MUST, on `ObjectCreatingEvent`, force-set the schema's declared initial lifecycle value when the caller did not supply one. The listener reads the `x-openregister-lifecycle` annotation from the object's schema, takes the annotation's `field` and `initial` keys, and writes `initial` into the object payload under `field` ONLY when that field is currently absent, null, or an empty string. A caller-supplied non-empty value MUST be left untouched (its validity is the validator's / update-guard's concern). The listener MUST be a no-op when the event is not an `ObjectCreatingEvent`, when the schema cannot be resolved, when the schema declares no lifecycle annotation, or when the annotation's `field`/`initial` are empty.

Apps therefore never need to know the starting state — lifecycle is a declarative property of the schema.

#### Scenario: Initial state applied when caller omits it
@e2e exclude a background listener (LifecycleInitialStateListener sets the declared initial state on ObjectCreatingEvent) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema declaring `x-openregister-lifecycle` with `field: "status"` and `initial: "draft"`
- **AND** an object being created whose `status` field is absent
- **WHEN** `ObjectCreatingEvent` fires and `LifecycleInitialStateListener::handle()` runs
- **THEN** the object payload MUST have `status` set to `"draft"` before persistence

#### Scenario: Caller-supplied value is preserved
@e2e exclude a background listener (LifecycleInitialStateListener keeps a caller-supplied lifecycle value) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and an object being created with `status: "open"`
- **WHEN** the listener runs
- **THEN** the `status` value MUST remain `"open"` (the listener MUST NOT overwrite it)

#### Scenario: Empty string is treated as missing
@e2e exclude a background listener (LifecycleInitialStateListener treats an empty string as missing) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and an object being created with `status: ""`
- **WHEN** the listener runs
- **THEN** `status` MUST be set to the declared `initial` value `"draft"`

#### Scenario: No-op without a lifecycle annotation
@e2e exclude a background listener (LifecycleInitialStateListener leaves a schema without a lifecycle annotation alone) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with no `x-openregister-lifecycle` annotation
- **WHEN** the listener runs on an object of that schema
- **THEN** the payload MUST be left unchanged

#### Notes
- `loadSchema()` resolves the object's schema via `SchemaMapper::find($ref, _multitenancy: false)` — a system-level lookup because the listener is not user-scoped. An unresolvable or empty schema reference yields a null schema and the listener returns early after logging a warning. See the change Notes for the multitenancy-boundary follow-up.
- This is the create-time complement to REQ-006's annotation validator; it relies on the annotation already being shape-valid.

### Requirement: Direct lifecycle-field edits guarded on update

`LifecycleValidationListener::handle()` MUST, on `ObjectUpdatingEvent`, reject lifecycle-field edits made through the ordinary save path (`ObjectService::saveObject()`) that no declared transition allows. This is the complement to REQ-007's named-action `TransitionEngine`: it guards the case where a caller edits the lifecycle field value directly rather than invoking a named action. When the old and new value of the annotation's `field` differ, the listener MUST:

1. require the new value to be a non-empty string (else reject with code `lifecycle-invalid-value`);
2. find a declared transition whose `to` equals the new value AND whose `from` array contains the old value (else reject with code `lifecycle-invalid-transition`);
3. when the matched transition declares a non-empty `requires` tag, resolve the guard via `LifecycleGuardRegistry` and run `check()` with the new data, the action name, and the caller's uid — rejecting with code `lifecycle-guard-denied` when the verdict is not allowed.

Each rejection MUST stamp a structured error onto the event and stop propagation, so the controller surfaces it (HTTP 422 for invalid value/transition, 403 for guard denial). The listener MUST be a no-op when the event is not an `ObjectUpdatingEvent`, when there is no prior object state (initial state is REQ-010's concern), when the schema or its lifecycle annotation is absent, or when the lifecycle field value is unchanged.

#### Scenario: Allowed transition passes
@e2e exclude a background listener (the ObjectUpdatingEvent lifecycle guard lets an allowed transition through) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema declaring a transition `open` with `from: ["draft"], to: "open"`
- **AND** an object whose `status` changes from `"draft"` to `"open"`
- **WHEN** `ObjectUpdatingEvent` fires and the listener runs
- **THEN** propagation MUST continue and no error MUST be stamped on the event

#### Scenario: Disallowed transition is rejected
@e2e exclude a background listener (the ObjectUpdatingEvent lifecycle guard stamps lifecycle-invalid-transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and an object whose `status` changes from `"closed"` to `"open"` (no transition allows that pair)
- **WHEN** the listener runs
- **THEN** the event MUST carry a structured error with code `lifecycle-invalid-transition` naming the from/attempted values
- **AND** propagation MUST be stopped

#### Scenario: Non-string lifecycle value is rejected
@e2e exclude a background listener (the ObjectUpdatingEvent lifecycle guard stamps lifecycle-invalid-value) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose lifecycle field is changed to a null or empty value
- **WHEN** the listener runs
- **THEN** the event MUST carry an error with code `lifecycle-invalid-value`
- **AND** propagation MUST be stopped

#### Scenario: Guard denial maps to 403
@e2e exclude a background listener (the ObjectUpdatingEvent lifecycle guard stamps lifecycle-guard-denied) with no screen of its own; asserted by PHPUnit
- **GIVEN** a matched transition declaring `requires: "decidesk.meeting.openGuard"` whose guard returns a deny verdict
- **WHEN** the listener runs
- **THEN** the event MUST carry an error with code `lifecycle-guard-denied` and the guard's message
- **AND** propagation MUST be stopped

#### Scenario: Unchanged lifecycle value is a no-op
@e2e exclude a background listener (the ObjectUpdatingEvent lifecycle guard skips an unchanged lifecycle value) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object update where the lifecycle field value is identical between old and new
- **WHEN** the listener runs
- **THEN** no validation MUST be performed and propagation MUST continue

#### Notes
- Trust contract: this listener only fires on `ObjectUpdatingEvent`, dispatched by `ObjectService::saveObject()`. Code paths that mutate an object outside `saveObject()` (direct `MagicMapper::update`, raw SQL, import bypass) skip the listener and can persist an invalid lifecycle value. Callers MUST go through `saveObject()` for the guarantee to hold; a DB-level CHECK constraint is a future hardening step.
- `loadSchema()` uses `_multitenancy: false` (system-level lookup). The guard receives the loaded object payload, the action name, and the caller's uid via `IUserSession`.

### Requirement: Objects MUST expose an expiry-aware lock-state contract
MUST report whether an object is currently locked, treating an expired lock as unlocked, and MUST expose the lock's metadata (who locked it, when, optional process identifier, and expiry) when a live lock is present.

`LockHandler::isLocked()` MUST resolve the object by id or UUID, read its `locked` metadata, and return `false` when no lock metadata is present. When lock metadata carries an `expiresAt` timestamp that is in the past, `isLocked()` MUST treat the lock as expired and return `false`. `getLockInfo()` MUST return `null` when the object is not locked and otherwise MUST return a normalized array exposing `locked_at`, `locked_by`, `process`, and `expires_at`. Both reads MUST be defensive: a lookup failure MUST be logged and degrade to "not locked" (`false` / `null`) rather than propagating an exception, so a read-side lock probe never breaks the calling flow.

#### Scenario: Active lock is reported as locked
@e2e exclude a PHP service call (isLocked() reports an active lock) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose `locked` metadata has no `expiresAt` or an `expiresAt` in the future
- **WHEN** `isLocked()` is called with its identifier
- **THEN** it MUST return `true`
- **AND** `getLockInfo()` MUST return an array with `locked_by`, `locked_at`, `process`, and `expires_at` keys sourced from the metadata

#### Scenario: Expired lock is reported as unlocked
@e2e exclude a PHP service call (isLocked() reports an expired lock as unlocked) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose `locked.expiresAt` is in the past
- **WHEN** `isLocked()` is called
- **THEN** it MUST return `false`

#### Scenario: Lookup failure degrades to not-locked
@e2e exclude a PHP service call (isLocked() and getLockInfo() log and degrade to not-locked on a lookup failure) with no screen of its own; asserted by PHPUnit
- **GIVEN** the object cannot be resolved (lookup throws)
- **WHEN** `isLocked()` or `getLockInfo()` is called
- **THEN** the failure MUST be logged
- **AND** `isLocked()` MUST return `false` and `getLockInfo()` MUST return `null` rather than throwing

### Requirement: The system MUST support merging a duplicate object into a target within the same register and schema
MUST merge a source object into a target object — applying property overrides, transferring or deleting the source's files, transferring or dropping its relations, updating inbound references from other objects, and soft-deleting the source — while rejecting merges across mismatched register or schema, and MUST return a structured report of the actions taken.

`MergeHandler::mergeObjects()` MUST require a non-empty target identifier and MUST throw an `InvalidArgumentException` when it is missing. It MUST resolve both source and target across all magic-table sources, throwing a not-found exception when either cannot be located. It MUST reject the merge with an `InvalidArgumentException` when the source and target belong to a different register or a different schema. Merge behavior MUST be configurable per call: `fileAction` of `transfer` (default) or `delete`, `relationAction` of `transfer` (default) or `drop`, and a reference action governing how inbound references to the source are rewritten to the target. After applying property overrides and the configured file/relation/reference handling, the source object MUST be soft-deleted. The method MUST return a merge report containing the original source and target, the merged result, the per-category actions taken, aggregate statistics (properties changed, files transferred/deleted, relations transferred/dropped, references updated), and any warnings or errors — rather than throwing on partial, recoverable problems.

#### Scenario: Merge requires a target
@e2e exclude a PHP service call (mergeObjects() throws InvalidArgumentException without a target) with no screen of its own; asserted by PHPUnit
- **GIVEN** a merge request with no `target`
- **WHEN** `mergeObjects()` is called
- **THEN** it MUST throw an `InvalidArgumentException` before resolving any object

#### Scenario: Cross-register or cross-schema merge is rejected
@e2e exclude a PHP service call (mergeObjects() refuses a cross-register or cross-schema merge) with no screen of its own; asserted by PHPUnit
- **GIVEN** a source and target object that belong to different registers (or different schemas)
- **WHEN** `mergeObjects()` is called
- **THEN** it MUST throw an `InvalidArgumentException` and MUST NOT soft-delete the source

#### Scenario: Successful merge transfers and soft-deletes the source
@e2e exclude a PHP service call (mergeObjects() transfers files, relations and inbound references and soft-deletes the source) with no screen of its own; asserted by PHPUnit
- **GIVEN** a source and target in the same register and schema, with `fileAction: transfer` and `relationAction: transfer`
- **WHEN** `mergeObjects()` is called with property overrides
- **THEN** the target MUST receive the property overrides, the source's files and relations MUST be transferred, inbound references MUST be rewritten to the target, and the source MUST be soft-deleted
- **AND** the returned report MUST include the merged object and statistics for the actions taken

### Requirement: The object collection endpoint MUST serve a paginated, source-routed list

`ObjectsController::objects()` MUST resolve the target register/schema from
either path-style (`register`/`schema`) or underscore-prefixed
(`_register`/`_schema`) query parameters, and route the read to the optimal
source: a cross-table search when more than one register or schema is supplied,
the `MagicMapper` table when magic mapping is enabled for the resolved
register+schema, or `ObjectService::searchObjectsPaginated()` otherwise. Unless
`_empty=true` is supplied, empty values MUST be stripped from each result row.

#### Scenario: Single register+schema served via paginated search
- @e2e exclude controller routing with no screen of its own; asserted by phpunit:Controller\ObjectsControllerTest::testOneRegisterAndSchemaAnswerThePaginatedEnvelopeWithEmptyValuesStripped and phpunit:Controller\ObjectsControllerTest::testObjectsPreservesEmptyValuesWhenRequested
- **GIVEN** a request to the objects endpoint with `register` and `schema` query parameters and no magic mapping configured
- **WHEN** `ObjectsController::objects()` processes the request
- **THEN** the response MUST be the `searchObjectsPaginated()` envelope (`results`, `total`, `pages`, `page`, `limit`)
- **AND** empty values in each result row MUST be stripped unless `_empty=true` was supplied

#### Scenario: Multiple schemas trigger cross-table search
@e2e exclude a PHP service call (objects() delegates a multi-schema request to crossTableSearch()) with no screen of its own; asserted by PHPUnit
- **GIVEN** a request supplying a `schemas` parameter with more than one schema
- **WHEN** `objects()` parses the multi-value parameter
- **THEN** the request MUST be delegated to `crossTableSearch()`

#### Scenario: Unresolvable register or schema returns 404
@e2e exclude a PHP service call (objects() answers 404 for an unresolvable register or schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** a request whose `register` or `schema` cannot be resolved
- **WHEN** `objects()` calls `resolveRegisterSchemaIds()`
- **THEN** the response MUST be HTTP 404 with a `message` body

### Requirement: The object read endpoint MUST resolve slugs and return a 404 envelope on miss

`ObjectsController::show()` MUST accept a register and schema as slug or numeric
ID, resolve them to entities via `resolveRegisterSchemaIds()`, and return the
single object honoring the request's extend and field-filter parameters. If the
register or schema cannot be resolved, the response MUST be HTTP 404 with a
`message` body. If the object identifier matches more than one object in the
resolved register and schema (an ambiguous slug), the response MUST be HTTP 409
with a JSON body naming the identifier as ambiguous, and neither object MUST be
returned.

#### Scenario: Show resolves slugs and returns the object
@e2e exclude a PHP service call (show() resolves register and schema slugs before the read) with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing object addressed by `{register}/{schema}/{id}` using slugs
- **WHEN** `show()` is called
- **THEN** the register and schema slugs MUST be resolved to entities before the read
- **AND** the response MUST be the rendered object honoring any `_extend` / field-filter parameters

#### Scenario: Show on unknown register/schema returns 404
@e2e exclude a PHP service call (show() answers 404 for an unknown register or schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** a request whose register or schema does not exist
- **WHEN** `resolveRegisterSchemaIds()` throws `RegisterNotFoundException` or `SchemaNotFoundException`
- **THEN** the response MUST be HTTP 404 with a `message` body

#### Scenario: Show on an ambiguous object slug returns 409
@e2e exclude a PHP service call (show() answers 409 for an ambiguous object slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** two objects in the resolved register and schema that both hold the requested slug
- **WHEN** `show()` is called with that slug as `{id}`
- **THEN** the response MUST be HTTP 409 with a JSON body naming the identifier as ambiguous
- **AND** the response MUST NOT contain either object or their uuids

### Requirement: The object patch endpoint MUST merge with stored data and map domain errors to status codes

`ObjectsController::patch()` MUST filter out reserved/underscore-prefixed and
`@`-prefixed keys (except `@self`) and `uuid`/`register`/`schema` from the
payload, normalize multipart form-data values, read the existing object via
`findSilent` (RBAC and multitenancy disabled for the internal read), and merge
the patch over the stored object data before saving. RBAC and multitenancy on
the save MUST be enabled only for non-admin callers. The object MUST be unlocked
after a successful save. Domain errors MUST map to: append-only → HTTP 405,
validation → HTTP 422, missing object → HTTP 404, other → HTTP 500.

#### Scenario: Patch merges over existing data
@e2e exclude an HTTP contract (PATCH merges the payload over the stored object data) with no screen of its own; the API check is Newman's job
- **GIVEN** an existing object and a patch payload containing a subset of fields
- **WHEN** `patch()` processes the request
- **THEN** the patch MUST be merged over the stored object data (`array_merge(existing, patch)`) before `saveObject()`
- **AND** reserved keys (underscore- and `@`-prefixed except `@self`, plus `uuid`/`register`/`schema`) MUST be filtered out of the payload

#### Scenario: Append-only schema rejects patch with 405
@e2e exclude a server-side rule (PATCH on an append-only schema answers 405) with no screen of its own; asserted by PHPUnit
- **GIVEN** the target schema is append-only
- **WHEN** the save raises `AppendOnlyException`
- **THEN** the response MUST be HTTP 405 with the exception's response body

#### Scenario: Validation failure returns 422
@e2e exclude a PHP service call (patch() maps ValidationException to a 422 envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** a patch that fails schema validation
- **WHEN** `saveObject()` raises `ValidationException` or `CustomValidationException`
- **THEN** the response MUST be the validation-exception envelope (HTTP 422)

#### Scenario: Missing object returns 404
@e2e exclude a server-side rule (PATCH of a missing object answers 404) with no screen of its own; asserted by PHPUnit
- **GIVEN** a patch addressed to a non-existent object id
- **WHEN** `findSilent` cannot locate the object
- **THEN** the response MUST be HTTP 404 with `error: "Object not found"`

### Requirement: The object lock and unlock endpoints MUST manage optimistic locks with a status flag

`ObjectsController::lock()` MUST accept optional `process` and `duration`
parameters, delegate to `ObjectService::lockObject()`, and return the lock
result merged with `locked: true`. A non-existent object MUST return HTTP 404
and other failures HTTP 500. `ObjectsController::unlock()` MUST delegate to
`ObjectService::unlockObject()` and return `{message, locked: false, uuid}`.

#### Scenario: Lock returns the locked status
@e2e exclude a PHP service call (lock() returns the lock result with locked: true) with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing object and an optional `duration`
- **WHEN** `lock()` is called
- **THEN** the response MUST be the lock result merged with `locked: true`

#### Scenario: Lock on missing object returns 404
@e2e exclude a PHP service call (lock() answers 404 for a missing object) with no screen of its own; asserted by PHPUnit
- **GIVEN** a lock request for a non-existent object
- **WHEN** `lockObject()` raises `DoesNotExistException`
- **THEN** the response MUST be HTTP 404 with `error: "Object not found"`

#### Scenario: Unlock clears the lock
@e2e exclude a PHP service call (unlock() returns locked: false with a success message) with no screen of its own; asserted by PHPUnit
- **GIVEN** a locked object
- **WHEN** `unlock()` is called
- **THEN** the response MUST be `{message: "Object unlocked successfully", locked: false, uuid}`

### Requirement: The object merge endpoint MUST validate the merge payload and map errors to status codes

`ObjectsController::merge()` MUST require both a `target` object id and a
non-empty `object` payload in the request body, returning HTTP 400 if either is
missing, and delegate to `ObjectService::mergeObjects()`. A missing object MUST
return HTTP 404, an invalid argument HTTP 400, and any other failure HTTP 500.
The execution time limit MUST be disabled (`set_time_limit(0)`) because merging
objects with many references can be long-running.

#### Scenario: Merge requires target and object payload
@e2e exclude an HTTP contract (POST merge without target or object answers 400) with no screen of its own; the API check is Newman's job
- **GIVEN** a merge request missing the `target` id or with an empty `object` payload
- **WHEN** `merge()` validates the request
- **THEN** the response MUST be HTTP 400 with a descriptive `error`

#### Scenario: Merge of a non-existent source returns 404
@e2e exclude a PHP service call (merge() answers 404 when the source does not exist) with no screen of its own; asserted by PHPUnit
- **GIVEN** a merge whose source object id does not exist
- **WHEN** `mergeObjects()` raises `DoesNotExistException`
- **THEN** the response MUST be HTTP 404 with `error: "Object not found"`

### Requirement: The relation sub-resource endpoints MUST return paginated forward and inverse references

`ObjectsController::contracts()`, `uses()`, and `used()` MUST set the
register/schema context on the object service and return relation traversals for
the addressed object. `uses()` MUST return objects this object references
(A→B); `used()` MUST return objects that reference this object (B→A);
`contracts()` MUST return the object's contracts as a paginated envelope. RBAC
and multitenancy MUST be enforced on `uses()` and `used()`.

#### Scenario: uses returns forward references
@e2e exclude a PHP service call (uses() returns an object's forward references) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A that references objects B and C
- **WHEN** `uses()` is called for A
- **THEN** the response MUST contain B and C (the objects A uses)
- **AND** RBAC and multitenancy MUST be enforced

#### Scenario: used returns inverse references
@e2e exclude a PHP service call (used() returns an object's inverse references) with no screen of its own; asserted by PHPUnit
- **GIVEN** objects B and C that reference object A
- **WHEN** `used()` is called for A
- **THEN** the response MUST contain B and C (the objects that use A)

#### Scenario: contracts returns a paginated envelope
@e2e exclude a PHP service call (contracts() returns a paginated envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with contracts and `limit`/`offset` query parameters
- **WHEN** `contracts()` is called
- **THEN** the response MUST be a paginated envelope (`results`, `total`, `limit`, `offset`, `page`)

### Requirement: The object audit-log sub-resource MUST enforce register/schema ownership before returning logs

`ObjectsController::logs()` MUST fetch the object by id, return HTTP 404 if it is
not found, and verify that the object's register AND schema match the addressed
`{register}/{schema}` (by id or slug). On a mismatch the response MUST be HTTP
404 with `message: "Object does not belong to specified register/schema"`. On a
match the audit logs MUST be returned as a paginated envelope.

#### Scenario: Logs returned for a matching object
@e2e exclude a PHP service call (logs() returns a paginated envelope of the object's audit logs) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose register and schema match the addressed path
- **WHEN** `logs()` is called
- **THEN** the response MUST be a paginated envelope of the object's audit logs

#### Scenario: Mismatched register/schema returns 404
@e2e exclude a PHP service call (logs() answers 404 when the object is not in the path's register and schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing object addressed under the wrong register or schema
- **WHEN** `logs()` compares the object's register/schema to the path
- **THEN** the response MUST be HTTP 404 with `message: "Object does not belong to specified register/schema"`

#### Scenario: Unknown object id returns 404
@e2e exclude a server-side rule (the audit-log sub-resource answers 404 for an unknown object id) with no screen of its own; asserted by PHPUnit
- **GIVEN** a logs request for a non-existent object id
- **WHEN** the object cannot be found
- **THEN** the response MUST be HTTP 404 with `message: "Object not found"`

### Requirement: The bulk-validation trigger and retired blob endpoint MUST expose stable contracts

`ObjectsController::validate()` MUST require `register` and `schema` parameters
(HTTP 400 if absent), accept optional `limit`/`offset` for chunked processing,
delegate to `ObjectService::validateAndSaveTable()`, and return a
`{success, message, statistics, pagination, errors}` envelope. Failures MUST
return HTTP 500 with `success: false`. `ObjectsController::clearBlob()` is a
retired endpoint that MUST return a static success envelope reporting zero
deletions and that blob storage has been retired in favor of magic tables.

#### Scenario: Bulk validation requires register and schema
@e2e exclude a PHP service call (validate() answers 400 without register and schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** a validate request missing `register` or `schema`
- **WHEN** `validate()` checks the parameters
- **THEN** the response MUST be HTTP 400 with `success: false`

#### Scenario: Bulk validation returns a statistics envelope
@e2e exclude a PHP service call (validate() returns the bulk-validation statistics envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** a valid `register`/`schema` with optional `limit`/`offset`
- **WHEN** `validate()` completes
- **THEN** the response MUST include `success: true`, a `statistics` object (`processed`, `updated`, `failed`, `total`), `pagination`, and an `errors` array

#### Scenario: clearBlob returns the retired-endpoint envelope
@e2e exclude a PHP service call (clearBlob() returns the retired-endpoint envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** any call to the blob-clear endpoint
- **WHEN** `clearBlob()` runs
- **THEN** the response MUST be `{success: true, deleted: 0, message: "Blob storage has been retired. All objects now use magic tables."}`

### Requirement: REQ-006 The facade MUST resolve register, schema, and object context with cached lookup
MUST resolve register, schema, and object context from an entity, numeric ID, UUID, or slug into request-scoped state, using cached-entity lookup for numeric IDs and bypassing access checks when deriving context from an already-accessible object.

`ObjectService::setRegister()`, `setSchema()`, and `setObject()` MUST accept an entity, a numeric ID, a UUID, or a slug and resolve it to the corresponding entity stored as request-scoped context. Numeric-ID lookups MUST go through the cached-entity path with a direct mapper `find()` fallback when the cache misses. When context is being derived from an already-accessible object, resolution MUST bypass RBAC and multi-tenancy checks (`_rbac: false`, `_multitenancy: false`), because access to the object already implies access to its register and schema. A `setSchema()` lookup that fails MUST propagate the `DoesNotExistException` unwrapped so the framework returns a 404 rather than a generic 500. `setObject()` MUST route through the magic-table mapper when register and schema context are already set.

#### Scenario: Numeric register ID resolved via cache
@e2e exclude a server-side rule (the facade resolves a numeric register id through the cached-entity lookup) with no screen of its own; asserted by PHPUnit
- **GIVEN** `setRegister(42)` is called with a numeric ID
- **WHEN** the register is resolved
- **THEN** resolution MUST use the cached-entity lookup with `_rbac: false` and `_multitenancy: false`
- **AND** the resolved `Register` entity MUST be stored as the current register context

#### Scenario: Slug resolution falls through to mapper
@e2e exclude a server-side rule (the facade falls through to the schema mapper for a slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** `setSchema("gemeente-meldingen")` is called with a slug string
- **WHEN** the schema is resolved
- **THEN** the mapper `find()` MUST be invoked (which supports id/uuid/slug) to load the schema

#### Scenario: Missing schema propagates 404
@e2e exclude a server-side rule (the facade rethrows DoesNotExistException unwrapped for a missing schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** `setSchema()` is called with an identifier that does not exist
- **WHEN** the mapper throws `DoesNotExistException`
- **THEN** the facade MUST rethrow it unwrapped so the framework dispatcher returns a 404

### Requirement: REQ-007 The facade MUST hydrate related-object names onto query results
MUST collect every related-object UUID referenced by a result set (relations, owner/organisation metadata, object-data properties) without full serialization, then batch-resolve them to display names via the cache handler.

`ObjectService::collectNamesForResults()` MUST walk each result (whether an `ObjectEntity` or an already-serialized array), collect every UUID referenced by its relations, its `organisation` and `owner` metadata fields, and its object-data properties, de-duplicate them, and resolve them to display names via the cache handler. UUID collection MUST NOT trigger full object serialization or render operations. Only values matching the UUID format MUST be treated as references. When no UUIDs are found the result MUST be an empty array.

#### Scenario: Names collected from entity relations and metadata
@e2e exclude a PHP service call (collectNamesForResults() collects referenced UUIDs without serialisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a result set of `ObjectEntity` instances with relations and `owner`/`organisation` UUID references
- **WHEN** `collectNamesForResults()` runs
- **THEN** all referenced UUIDs MUST be collected without full serialization
- **AND** the collected UUIDs MUST be resolved to names via the cache handler in a single batch lookup

#### Scenario: Non-UUID values ignored
@e2e exclude a server-side rule (name hydration ignores non-UUID values) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object field holds the string `"Jan Janssen"` and another holds a valid UUID
- **WHEN** UUIDs are collected
- **THEN** only the UUID-formatted value MUST be added to the lookup set

### Requirement: REQ-008 The facade MUST enforce save orchestration ordering before delegating to the pipeline
MUST perform facade-level save orchestration in a fixed order — context, normalization, permissions, write-protection, cascade, always-defaults, date-normalization, validation — before delegating to the SaveObject pipeline, with defaults and date coercion applied before validation.

`ObjectService::saveObject()` MUST perform facade-level orchestration in a fixed order before delegating to the `SaveObject` handler: (1) set register/schema context from parameters, (2) extract the UUID and normalize the payload to an array, (3) check create/update permissions, (4) reject transferred and append-only updates, (5) handle cascading relations while preserving context, (6) apply "always" schema defaults, (7) normalize date values, (8) validate when hard validation is enabled. Steps 6 and 7 MUST run before validation so computed/derived defaults and date coercion can satisfy schema constraints. After the `SaveObject` handler persists, the facade MUST render the saved entity before returning it. When a UUID is auto-generated by the cascade step (rather than user-provided), the facade MUST mark the payload as a CREATE operation in `@self`.

#### Scenario: Always-defaults and date normalization precede validation
@e2e exclude a PHP service call (saveObject() applies always-defaults and date normalisation before validation) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose computed `dienstType` is derived from `type` and whose date field carries a datetime value
- **WHEN** `saveObject()` runs
- **THEN** "always" defaults MUST be applied and date values normalized before validation executes
- **AND** validation MUST see the corrected values

#### Scenario: A write is a create only when no stored row answers to its UUID
@e2e exclude a server-side rule (the save handler takes the update path when a stored row answers to the UUID) with no screen of its own; asserted by PHPUnit
- **GIVEN** a save with a UUID, given by the caller or assigned by the cascade step
- **WHEN** the save handler decides between create and update
- **THEN** it MUST look the UUID up, and take the update path when a stored row answers to it
- **AND** nothing in the payload MUST change that decision

### Requirement: REQ-009 The facade MUST block writes to transferred and append-only objects
MUST reject updates to objects whose retention archiefstatus is `overgebracht` (transferred to the e-Depot) and reject updates to append-only schemas, while still allowing inserts on append-only schemas.

Before persisting an update, `ObjectService` MUST reject the operation when the target object is in a protected state. `rejectIfTransferred()` MUST load the object (including deleted) and throw a `DoesNotExistException` carrying the `OBJECT_TRANSFERRED:` prefix when its retention `archiefstatus` equals `overgebracht`. An update to an object whose schema is append-only MUST throw an `AppendOnlyException`; inserts on append-only schemas MUST still be allowed. A not-found lookup during the transferred check MUST be treated as a new object and MUST NOT block the save.

#### Scenario: Transferred object is read-only
@e2e exclude a server-side rule (the facade refuses an update of a transferred object with OBJECT_TRANSFERRED) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose retention `archiefstatus` is `overgebracht`
- **WHEN** an update is attempted
- **THEN** the facade MUST throw a `DoesNotExistException` with the `OBJECT_TRANSFERRED:` message prefix

#### Scenario: Append-only schema rejects update but allows insert
@e2e exclude a server-side rule (an append-only schema throws AppendOnlyException on update but allows insert) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema marked append-only
- **WHEN** an update (UUID present) is attempted
- **THEN** the facade MUST throw `AppendOnlyException`
- **AND** a create (no UUID) on the same schema MUST be allowed to proceed

### Requirement: REQ-010 Schema reads MUST use a two-tier cache with explicit invalidation
MUST serve schemas from a two-tier (in-memory then persistent) cache with warm-on-miss, and MUST drop both tiers plus the mapper find-cache on the canonical invalidation entry points called by the runtime-schema-api CRUD controllers.

`SchemaCacheHandler` MUST serve schemas from a two-tier cache: a static in-memory cache checked first, then a persistent cache table, falling back to a mapper load that warms both tiers on miss. `RegisterCacheHandler` and `SchemaCacheHandler::invalidate()` MUST provide canonical invalidation entry points called by the runtime-schema-api CRUD controllers after a successful mapper round-trip; after invalidation the next read in the same PHP worker MUST observe a fresh database load, with both the in-memory tier and the mapper's request-scoped find-cache dropped. Cache failures MUST be logged and MUST NOT abort the surrounding operation.

#### Scenario: Schema warm-on-miss populates both tiers
@e2e exclude a PHP service call (getSchema() warms both cache tiers on a miss) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema 7 is in neither the memory nor the persistent cache
- **WHEN** `getSchema(7)` is called
- **THEN** the schema MUST be loaded from the mapper and written to both the persistent cache and the in-memory cache
- **AND** a subsequent `getSchema(7)` in the same worker MUST be served from the memory tier

#### Scenario: Invalidation forces a fresh read
@e2e exclude a PHP service call (SchemaCacheHandler::invalidate() drops both cache tiers and the mapper find-cache) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema 7 is cached and the runtime-schema-api updates it
- **WHEN** `SchemaCacheHandler::invalidate(7)` is called
- **THEN** the persistent cache row, the in-memory entry, and the mapper find-cache for schema 7 MUST all be dropped
- **AND** the next read MUST load fresh state from the database

### Requirement: REQ-006 — Schema lifecycle annotations MUST be shape-validated at schema-save time

`LifecycleAnnotationValidator::validate()` MUST check the `x-openregister-lifecycle`
annotation on a schema and return a structured list of error entries (each with
a `code` and `message`). An empty list MUST be returned when the annotation is
absent or fully valid. Validation MUST NOT throw on malformed input; errors are
collected and returned, mapped to HTTP 422 by the caller. The validator MUST
enforce:

- the required top-level keys `field`, `initial`, and `transitions` are present;
- the `field` name resolves to a declared property of type `string` with a
  non-empty `enum`;
- the `initial` value and every declared `final` value is a member of the
  enum;
- the `transitions` map is non-empty;
- each transition object declares a non-empty `from` array whose every member
  is in the enum, and a non-empty `to` string that is in the enum;
- when a transition declares `requires`, the value is a non-empty string
  (DI-tag shape only — the validator does NOT attempt to resolve the tag).

#### Scenario: Annotation absent — no errors
@e2e exclude a PHP service call (LifecycleAnnotationValidator::validate() returns no errors without an annotation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema definition without an `x-openregister-lifecycle` key
- **WHEN** `LifecycleAnnotationValidator::validate()` is invoked
- **THEN** the method MUST return an empty array

#### Scenario: Missing required top-level key
@e2e exclude a server-side rule (the lifecycle annotation validator reports lifecycle-missing-key) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation `{"field": "status", "initial": "draft"}` (no `transitions`)
- **WHEN** the annotation is validated
- **THEN** the result MUST contain an entry with code `lifecycle-missing-key`
  and a message naming `transitions` as the missing key

#### Scenario: Initial state not in field enum
@e2e exclude a server-side rule (the lifecycle annotation validator refuses an initial state outside the field enum) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `properties.status.enum = ["draft", "open"]` and an
  annotation whose `initial` is `"closed"`
- **WHEN** the annotation is validated
- **THEN** the result MUST contain an entry with code
  `lifecycle-initial-not-in-enum` referencing the offending value

#### Scenario: Transition `to` not in enum
@e2e exclude a server-side rule (the lifecycle annotation validator refuses a transition target outside the enum) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `properties.status.enum = ["draft", "open"]` and a
  transition `{"open": {"from": ["draft"], "to": "closed"}}`
- **WHEN** the annotation is validated
- **THEN** the result MUST contain an entry with code
  `lifecycle-to-not-in-enum`

#### Scenario: `requires` shape check only
@e2e exclude a server-side rule (the lifecycle annotation validator only shape-checks requires) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `"requires": "decidesk.meeting.openGuard"`
- **WHEN** the annotation is validated
- **THEN** the result MUST NOT contain a tag-resolution error — the validator
  does not attempt DI resolution at schema-save time

### Requirement: REQ-007 — Named transitions MUST be applied through the central engine

`TransitionEngine::transition($objectId, $action)` MUST be the entry point for
state-machine transitions and MUST, in order:

1. Load the object via `ObjectService::find()`; throw `RuntimeException` if not found.
2. Resolve the object's schema; throw `RuntimeException` if unresolvable.
3. Gate on per-object RBAC via `PermissionHandler::hasPermission(action: 'update')`;
   throw `NotAuthorizedException` on denial.
4. Read the schema's `x-openregister-lifecycle` annotation; throw
   `RuntimeException` if the schema does not declare lifecycle.
5. Look up the requested action in `transitions`; throw `RuntimeException` if
   the action is not declared.
6. Reject the transition if the object's current lifecycle field value is not
   in the action's `from` array.
7. Mutate the lifecycle field to the action's `to` value and persist through
   `ObjectService::saveObject()` (so all standard validation/eventing/audit
   machinery runs unchanged).
8. Dispatch a typed `ObjectTransitionedEvent` carrying object, action, from,
   to, userId, register, and schema.

The engine MUST NOT bypass the standard save pipeline; transitions inherit
validation, audit, and event behaviour from REQ-001..005.

#### Scenario: Successful transition
@e2e exclude a PHP service call (TransitionEngine::transition() saves the target lifecycle value) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object in state `"draft"` and a transition `open` with
  `from: ["draft"], to: "open"`
- **AND** the caller has `update` permission on the object
- **WHEN** `TransitionEngine::transition($objectId, "open")` is invoked
- **THEN** the saved object MUST have lifecycle field `"open"`
- **AND** an `ObjectTransitionedEvent(from: "draft", to: "open", action: "open")`
  MUST be dispatched

#### Scenario: Transition rejected when current state not in `from`
@e2e exclude a PHP service call (TransitionEngine::transition() refuses when the current state is not in from) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object in state `"closed"` and a transition `open` declaring
  `from: ["draft"]`
- **WHEN** `TransitionEngine::transition($objectId, "open")` is invoked
- **THEN** a `RuntimeException` MUST be thrown with a message naming the
  current state and the action
- **AND** no save MUST occur and no `ObjectTransitionedEvent` MUST be dispatched

#### Scenario: Transition denied by RBAC
@e2e exclude a PHP service call (TransitionEngine::transition() throws NotAuthorizedException on an RBAC denial) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller without `update` permission on the target object
- **WHEN** `TransitionEngine::transition()` is invoked
- **THEN** a `NotAuthorizedException` MUST be thrown before the annotation is
  read or the object is saved

#### Scenario: Schema does not declare lifecycle
@e2e exclude a PHP service call (TransitionEngine::transition() refuses a schema without a lifecycle) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose schema has no `x-openregister-lifecycle` annotation
- **WHEN** `TransitionEngine::transition()` is invoked
- **THEN** a `RuntimeException` MUST be thrown naming the schema slug

### Requirement: REQ-008 — Guard DI tags MUST resolve through the registry with NC server fallback

`LifecycleGuardRegistry::resolve($tag)` MUST resolve a transition's `requires`
DI tag to a `LifecycleGuardInterface` instance. Resolution MUST:

- try the OpenRegister app container first (covers OR-internal guards);
- fall back to the injected `IServerContainer` (covers FQCN-referenced guards
  in cooperating apps that Nextcloud can autowire);
- fail closed: when neither container resolves the tag, log the collected
  resolution errors at error level and throw `RuntimeException` whose message
  names the tag;
- type-check the resolved service: if it does not implement
  `LifecycleGuardInterface`, throw `RuntimeException` naming the offending
  service and the required interface;
- cache successful resolutions per request so repeat transitions on the same
  tag within one request reuse the resolved instance.

The registry MUST NOT reach `\OC::$server` directly; the server container is
injected via constructor (`IServerContainer`) to keep `lib/` free of static
server accessors.

#### Scenario: Tag resolves from OR app container
@e2e exclude a PHP service call (LifecycleGuardRegistry::resolve() returns a guard from the OpenRegister container) with no screen of its own; asserted by PHPUnit
- **GIVEN** a guard service `my.guard` registered in the OR app container
- **WHEN** `LifecycleGuardRegistry::resolve("my.guard")` is invoked
- **THEN** the registered `LifecycleGuardInterface` instance MUST be returned
- **AND** a second invocation with the same tag MUST return the cached instance

#### Scenario: Tag falls back to server container
@e2e exclude a PHP service call (LifecycleGuardRegistry::resolve() falls back to the server container) with no screen of its own; asserted by PHPUnit
- **GIVEN** a guard FQCN `Acme\\Guard\\OpenGuard` autowirable by Nextcloud
  but not registered in the OR app container
- **WHEN** `LifecycleGuardRegistry::resolve("Acme\\\\Guard\\\\OpenGuard")` is invoked
- **THEN** the server container MUST be consulted and its instance MUST be
  returned

#### Scenario: Unresolvable tag fails closed
@e2e exclude a PHP service call (LifecycleGuardRegistry::resolve() fails closed on an unresolvable tag) with no screen of its own; asserted by PHPUnit
- **GIVEN** a tag that neither container can resolve
- **WHEN** `resolve()` is invoked
- **THEN** a `RuntimeException` MUST be thrown whose message names the tag
- **AND** the logger MUST receive an error-level entry containing the
  resolution errors from each container

#### Scenario: Resolved service does not implement the interface
@e2e exclude a PHP service call (LifecycleGuardRegistry::resolve() refuses a service not implementing the guard interface) with no screen of its own; asserted by PHPUnit
- **GIVEN** a service registered under a tag that does NOT implement
  `LifecycleGuardInterface`
- **WHEN** `resolve()` is invoked with that tag
- **THEN** a `RuntimeException` MUST be thrown naming the service and the
  required interface

### Requirement: REQ-009 — Guard verdicts MUST use the immutable GuardResult contract

Guards (implementations of `LifecycleGuardInterface::check()`) MUST return a
`GuardResult` value object constructed via the static factories
`GuardResult::allow()` or `GuardResult::deny(string $message)`. The
constructor MUST be private; callers MUST NOT instantiate `GuardResult`
directly. The verdict MUST be inspectable via `isAllowed(): bool`, and a deny
verdict MUST carry a human-readable message that is surfaced to the caller in
the 403 response. Guards MUST be read-only: implementations MUST NOT mutate
the inbound `$object` payload; side effects (notifications, cascades,
derived-field maintenance) belong on `ObjectTransitionedEvent` listeners.

#### Scenario: Allow factory
@e2e exclude a PHP service call (GuardResult::allow() reports isAllowed() true) with no screen of its own; asserted by PHPUnit
- **WHEN** `GuardResult::allow()` is called
- **THEN** the returned instance MUST report `isAllowed() === true`

#### Scenario: Deny factory carries message
@e2e exclude a PHP service call (GuardResult::deny() carries its message) with no screen of its own; asserted by PHPUnit
- **WHEN** `GuardResult::deny("Meeting is not in draft state")` is called
- **THEN** the returned instance MUST report `isAllowed() === false`
- **AND** the deny message MUST be retrievable for surfacing in the response

#### Scenario: Guard contract receives loaded object, action, and userId
@e2e exclude a server-side rule (a lifecycle guard receives the loaded object, the action and the user id) with no screen of its own; asserted by PHPUnit
- **GIVEN** a guard implementing `LifecycleGuardInterface::check()`
- **WHEN** invoked from a transition flow
- **THEN** the guard MUST receive the loaded object payload, the action name,
  and the caller's uid as parameters
- **AND** the guard MUST return a `GuardResult` without having mutated the
  inbound object array

### Requirement: The delete pipeline MUST honour register/schema scope when both are supplied

When a caller invokes `ObjectService::deleteObject(string $uuid, Register|string|int|null $register, Schema|string|int|null $schema, ...)` with both `$register` and `$schema` non-null, the delete pipeline MUST resolve the UUID using the scoped path that targets exactly one magic table (`MagicMapper::find($identifier, $register, $schema, ...)`). The pipeline MUST NOT fall back to `findAcross()` / `findAcrossAllMagicTables()` when the caller has expressed a scope. A UUID that exists in a different `(register,schema)` scope MUST raise `DoesNotExistException`, and the pipeline MUST NOT mutate any row in any magic table.

When the caller omits one or both of `$register` / `$schema`, the legacy unscoped lookup (`findAcross`) MUST remain in force so existing call sites continue to work; the unscoped form is soft-deprecated in the docblock.

`ObjectServiceMapperAdapter::delete(array $criteria)` MUST forward the adapter's own bound `(register, schema)` to `ObjectService::deleteObject()`. The array form MUST NOT collapse to an unscoped delete when the adapter itself is scoped.

The audit-trail row recorded by the scoped delete MUST capture both the `register` and `schema` of the deleted object, so the audit log distinguishes "deleted UUID X from `gemeente`/`meldingen`" from "deleted UUID X from `landelijk`/`meldingen`" even when the UUID is identical.

#### Scenario: Scoped delete refuses cross-scope UUID
@e2e exclude a PHP service call (ObjectService::deleteObject() refuses a UUID outside the given register and schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123` exists in magic table `oc_openregister_table_1_5` (register `openconnector`, schema `source`)
- **AND** no object with UUID `abc-123` exists in register `softwarecatalogus` / schema `application`
- **WHEN** a caller invokes `ObjectService::deleteObject(uuid: 'abc-123', register: 'softwarecatalogus', schema: 'application')`
- **THEN** the pipeline MUST raise `DoesNotExistException`
- **AND** the row in `oc_openregister_table_1_5` MUST remain present and unmodified
- **AND** no audit-trail row MUST be recorded

#### Scenario: Scoped delete succeeds when UUID is in the requested scope
@e2e exclude a PHP service call (ObjectService::deleteObject() finds a scoped UUID through MagicMapper::find()) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123` exists in magic table for register `openconnector` / schema `source`
- **WHEN** a caller invokes `ObjectService::deleteObject(uuid: 'abc-123', register: 'openconnector', schema: 'source')`
- **THEN** the pipeline MUST locate the object via the scoped `MagicMapper::find()` path (no cross-table scan)
- **AND** the row MUST be deleted from the `(openconnector, source)` magic table
- **AND** an audit-trail row MUST be recorded with `register=openconnector` and `schema=source`

#### Scenario: Cross-magic-table UUID collision touches only the matching scope
@e2e exclude a PHP service call (ObjectService::deleteObject() deletes only the matching magic-table row on a UUID collision) with no screen of its own; asserted by PHPUnit
- **GIVEN** two distinct objects share UUID `dup-uuid`: one in register `A` / schema `X`, another in register `B` / schema `Y`
- **WHEN** a caller invokes `ObjectService::deleteObject(uuid: 'dup-uuid', register: 'B', schema: 'Y')`
- **THEN** only the row in the `(B, Y)` magic table MUST be deleted
- **AND** the row in the `(A, X)` magic table MUST remain present and unmodified

#### Scenario: Legacy unscoped delete remains unchanged
- @e2e exclude a PHP service call with no screen of its own; asserted by phpunit:Service\Object\DeleteObjectScopedTest::testLegacyUnscopedPathStillUsesCrossTableScan
- **GIVEN** a caller invokes `ObjectService::deleteObject(uuid: 'abc-123')` with no register/schema (the pre-existing form)
- **WHEN** the pipeline runs
- **THEN** the legacy `findAcross()` lookup MUST be used (preserves backward compatibility)
- **AND** the row MUST be deleted if found in any magic table
- **AND** the docblock `@deprecated` notice MUST point callers at the scoped form

#### Scenario: Adapter forwards bound scope to the service
@e2e exclude a PHP service call (the adapter's delete() forwards its bound register and schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `ObjectServiceMapperAdapter` bound to register `openconnector` / schema `source`
- **AND** an object with UUID `abc-123` in a different scope (register `softwarecatalogus` / schema `application`)
- **WHEN** the adapter's `delete(['id' => 'abc-123'])` is called
- **THEN** the adapter MUST forward `(openconnector, source)` to `ObjectService::deleteObject()`
- **AND** the call MUST raise `DoesNotExistException` because `abc-123` is not in the bound scope
- **AND** the `softwarecatalogus` / `application` row MUST remain present and unmodified

### Requirement: Declarative per-transition authorization gate

OpenRegister SHALL enforce a declarative `authorization` list on a lifecycle
transition: when the matched transition declares a non-empty `authorization`
list of Nextcloud group ids and/or `{ "role": "<name>" }` entries, the caller
MUST satisfy the list on the `saveObject()` path for the transition to be
applied, otherwise the update SHALL be rejected with the structured error code
`lifecycle-transition-unauthorized` and the object data SHALL NOT be mutated.

Enforcement SHALL be fail-closed: an empty `authorization` list authorizes
nobody; an anonymous or unresolvable caller is denied; the `admin` group is
always authorized; a literal string entry matches a caller's Nextcloud group
membership; a `{ "role": "<name>" }` entry expands to the Nextcloud group ids
assigned to that role on the schema's `authorization.roles` map and matches the
same way. The authorization check SHALL run BEFORE any `requires` guard.

A transition WITHOUT an `authorization` key SHALL behave exactly as before
(additive); the gate SHALL only be evaluated when the key is present.

#### Scenario: Member of an authorized group may perform the transition
@e2e exclude a server-side rule (a member of an authorised group may perform a lifecycle transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `"authorization": ["vergunningverleners"]`
- **AND** the caller belongs to the `vergunningverleners` Nextcloud group
- **WHEN** the caller saves the object with the transition's target lifecycle value
- **THEN** the transition is applied and no authorization error is raised

#### Scenario: Non-member is rejected fail-closed
@e2e exclude a server-side rule (a non-member's transition is refused with lifecycle-transition-unauthorized) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `"authorization": ["vergunningverleners"]`
- **AND** the caller does NOT belong to that group and is not `admin`
- **WHEN** the caller attempts the transition via saveObject
- **THEN** the update is rejected with code `lifecycle-transition-unauthorized`
- **AND** the lifecycle field is not changed

#### Scenario: The available actions leave out a move the caller may not make
@e2e exclude a server-side rule (the available-actions list omits a move the caller's groups do not authorize) with no screen of its own; asserted by PHPUnit tests/Unit/Service/Lifecycle/TransitionEngineAuthorizationListingTest.php
- **GIVEN** a transition declaring a non-empty `authorization` list
- **AND** the caller satisfies none of its entries and is not `admin`
- **WHEN** the caller asks for the object's available actions
- **THEN** that transition is not in the list
- **AND** a transition without an `authorization` key is still listed

#### Scenario: Anonymous caller is denied
@e2e exclude a server-side rule (an anonymous caller's transition is refused with lifecycle-transition-unauthorized) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring a non-empty `authorization` list
- **AND** there is no authenticated user
- **WHEN** the transition is attempted
- **THEN** the update is rejected with code `lifecycle-transition-unauthorized`

#### Scenario: Named role expands to assigned groups
@e2e exclude a server-side rule (a named role in a transition authorization expands to its groups) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `"authorization": [{ "role": "handler" }]`
- **AND** the schema's `authorization.roles.handler` lists `["vergunningverleners"]`
- **AND** the caller belongs to `vergunningverleners`
- **WHEN** the transition is attempted
- **THEN** the transition is applied

#### Scenario: A transition without authorization is unaffected
@e2e exclude a server-side rule (a transition without authorization skips the gate) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with no `authorization` key
- **WHEN** an otherwise-valid transition is attempted by any authenticated caller
- **THEN** no authorization gate is evaluated and the transition proceeds

### Requirement: Lifecycle annotation accepts property alias and string from

The `x-openregister-lifecycle` annotation SHALL accept `property` as an additive
alias for `field` (with `field` taking precedence when both are present), and a
transition's `from` MAY be a single state string in addition to an array of
state strings. These shapes SHALL be accepted by both schema-save validation and
runtime transition enforcement, and SHALL NOT change behavior for schemas already
authored with `field` and array `from`.

#### Scenario: property alias drives enforcement
@e2e exclude a server-side rule (the lifecycle property alias drives transition enforcement) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation authored with `"property": "lifecycle"` and no `field`
- **WHEN** an illegal transition is attempted on save
- **THEN** it is rejected with code `lifecycle-invalid-transition`

#### Scenario: string from is honored
@e2e exclude a server-side rule (a string from in a lifecycle transition is honoured) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `"from": "concept"` (a string, not an array)
- **WHEN** an object in state `concept` transitions to that transition's target
- **THEN** the transition is accepted as a valid `from` match

### Requirement: Lifecycle graph mode derives transitions from FK-scoped siblings

`x-openregister-lifecycle` SHALL support a declarative `graph` mode in addition to
the static `transitions` map. When a schema declares a non-empty `graph` block and no
non-empty `transitions` map, `TransitionEngine` SHALL derive the available and target
transitions **at runtime** from sibling objects of a related schema, scoped to the
transitioning object's own parent by a foreign key.

The `graph` block SHALL declare: `schema` (the sibling schema slug), `parentField`
(the FK property on the sibling that references the parent), `parentFrom` (the
property on the transitioning object holding the parent reference), `orderField` (the
numeric ordering property on the sibling), `finalField` (the boolean terminal-state
property on the sibling), and `allowedMoves` (one of `forward`, `adjacent`, `any`).

Derivation SHALL: read the parent reference from `object.data[parentFrom]`; fetch
sibling objects of `schema` where `parentField` equals that parent reference, ordered
ascending by `orderField` (ties broken deterministically by UUID); locate the object's
current state (`object.data[field]`) within that ordered list; and compute candidate
targets by `allowedMoves` — `forward` yields only the next-higher-ordered sibling,
`adjacent` yields the next-higher and next-lower siblings, `any` yields every sibling
except the current one. Each derived action SHALL have a stable id `move-to-<targetUuid>`,
a `to` equal to the target UUID, and a `label` equal to the target's display name.

The derivation used by `availableActions()` and the validation used by `transition()`
SHALL be the SAME code path, so a client can only apply a `move-to-<uuid>` action that
the current graph state offers.

#### Scenario: Forward move offers only the next status
@e2e exclude a PHP service call (availableActions() in graph mode offers only the next status) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` object whose `status` is `Ontvangen` (order 1) and whose graph declares `allowedMoves: forward`
- **AND** sibling `statusType` objects `Ontvangen` (1), `In behandeling` (2), `Afgehandeld` (3) all scoped to the case's `caseType`
- **WHEN** `availableActions()` is called for the object
- **THEN** the result MUST contain exactly one action `move-to-<InBehandelingUuid>` targeting `In behandeling`

#### Scenario: Adjacent move offers previous and next status
@e2e exclude a PHP service call (availableActions() in graph mode offers the previous and next status) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same object at `status` `In behandeling` (order 2) with `allowedMoves: adjacent`
- **WHEN** `availableActions()` is called
- **THEN** the result MUST contain exactly two actions targeting `Ontvangen` (order 1) and `Afgehandeld` (order 3)

#### Scenario: Any move offers every other sibling
@e2e exclude a PHP service call (availableActions() in graph mode with any offers every other sibling) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same object at `status` `In behandeling` with `allowedMoves: any`
- **WHEN** `availableActions()` is called
- **THEN** the result MUST contain one action per sibling except the current one

#### Scenario: Applying a derived transition mutates and saves the object
@e2e exclude a PHP service call (transition() saves a graph-derived move through the standard save path) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` object at `status` `Ontvangen` with `allowedMoves: forward`
- **WHEN** `transition()` is called with action `move-to-<InBehandelingUuid>`
- **THEN** the object's `status` MUST be saved as the `In behandeling` UUID through the standard object save path
- **AND** an `ObjectTransitionedEvent` MUST be dispatched with `from` = the `Ontvangen` UUID and `to` = the `In behandeling` UUID

#### Scenario: A target the graph does not allow is rejected
@e2e exclude a PHP service call (transition() refuses a graph move that is not allowed) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` object at `status` `Ontvangen` with `allowedMoves: forward`
- **WHEN** `transition()` is called with action `move-to-<AfgehandeldUuid>` (order 3, not adjacent)
- **THEN** the transition MUST be rejected and the object's `status` MUST NOT change

#### Scenario: Object without a parent reference yields no actions
@e2e exclude a PHP service call (availableActions() is empty for an object without a parent reference) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` object whose `parentFrom` property is empty
- **WHEN** `availableActions()` is called
- **THEN** the result MUST be an empty list

### Requirement: Terminal graph states lock out non-any moves

The engine MUST lock out moves out of a terminal graph state: when the object's
current sibling has `finalField` set to true, `TransitionEngine` SHALL yield no
candidate targets under `allowedMoves` `forward` or `adjacent` (the state is a sink).
Under `allowedMoves` `any`, terminality SHALL be advisory and the engine SHALL still
offer moves to the other siblings.

#### Scenario: Final state blocks forward and adjacent moves
@e2e exclude a PHP service call (availableActions() is empty in a final graph state) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` object at `status` `Afgehandeld` whose `statusType.isFinal` is true, with `allowedMoves: forward`
- **WHEN** `availableActions()` is called
- **THEN** the result MUST be an empty list

#### Scenario: Any mode overrides terminal lockout
@e2e exclude a PHP service call (availableActions() with any overrides the terminal lockout) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same final-state object but with `allowedMoves: any`
- **WHEN** `availableActions()` is called
- **THEN** the result MUST contain actions targeting the non-final siblings

### Requirement: Static transitions take precedence over graph mode

The engine MUST prefer static transitions over graph mode: when a schema declares
BOTH a non-empty static `transitions` map and a `graph` block, `TransitionEngine`
SHALL use only the static `transitions` map and SHALL ignore the `graph` block, in
both `availableActions()` and `transition()`. Schemas declaring only
`transitions` SHALL behave exactly as before this change (no regression).

#### Scenario: Both declared uses static path
@e2e exclude a PHP service call (availableActions() prefers a static transitions map over graph mode) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema declaring both a non-empty `transitions` map and a `graph` block
- **WHEN** `availableActions()` is called for an object of that schema
- **THEN** the actions MUST be derived from the static `transitions` map only
- **AND** no sibling objects MUST be fetched for derivation

### Requirement: Schema validation accepts the graph block and object-form initial

`LifecycleAnnotationValidator` SHALL accept a `graph` block on
`x-openregister-lifecycle` and SHALL shape-check it: `schema`, `parentField`,
`parentFrom`, `orderField`, and `finalField` MUST be non-empty strings, and
`allowedMoves` MUST be one of `forward`, `adjacent`, `any`. When `graph` is present,
the `field` property MUST be a non-empty string but the `enum`/`type:string`
constraint on that field SHALL be relaxed (a `$ref` lifecycle field has no enum).
`initial` MAY be either the existing literal-string form OR an object of the form
`{ "from": "<property>", "field": "<property>" }`; both string keys MUST be non-empty
when the object form is used. Validation SHALL NOT resolve sibling schemas or parent
objects — existence is a runtime concern. Validation errors SHALL use the existing
`lifecycle-*` error-code convention.

#### Scenario: Valid graph annotation passes validation
- **GIVEN** a schema whose `x-openregister-lifecycle` declares a well-formed `graph` block and object-form `initial`
- **WHEN** the schema is validated
- **THEN** `LifecycleAnnotationValidator` MUST return no errors
- @e2e exclude covered by tests/Unit/Service/Lifecycle/LifecycleAnnotationValidatorTest.php::testValidGraphAnnotationPasses (phpunit)

#### Scenario: Invalid allowedMoves is rejected
@e2e exclude a server-side rule (schema validation refuses an invalid allowedMoves) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `graph` block whose `allowedMoves` is `sideways`
- **WHEN** the schema is validated
- **THEN** the validator MUST return an error identifying the invalid `allowedMoves` value

#### Scenario: Missing graph key is rejected
@e2e exclude a server-side rule (schema validation refuses a graph block with a missing key) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `graph` block missing `parentField`
- **WHEN** the schema is validated
- **THEN** the validator MUST return an error identifying the missing key

### Requirement: Object-form initial auto-seeds the lifecycle field on create

The object-create pipeline MUST auto-seed the lifecycle field when the schema
declares an object-form `initial` (with `from` and `field` keys) on
`x-openregister-lifecycle`: on the CREATE path only (never on update), when the
lifecycle field is absent, null, or the empty string, the pipeline MUST read the
parent reference from the object's `initial.from` property, load the parent object
through the standard `ObjectService` read path, and set the lifecycle field to the
parent's `initial.field` value BEFORE schema validation and persistence.

An explicitly provided lifecycle value MUST NOT be overwritten by the seed step.
When the parent reference is empty, the parent cannot be loaded, or the parent's
`initial.field` value is empty, the seed step SHALL be a no-op and the create SHALL
proceed with the field unset (normal schema validation then applies). The seed step
SHALL NOT dispatch an `ObjectTransitionedEvent` (it is an initialisation, not a
transition), and the legacy literal-string `initial` form SHALL keep its existing
static-mode semantics unchanged (no auto-seed behaviour change for static schemas).

#### Scenario: Empty lifecycle field is seeded from the parent on create
@e2e exclude a background listener (the create listener seeds the lifecycle field from the parent's initial status) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` schema declaring `initial: { "from": "caseType", "field": "initialStatus" }`
- **AND** a create payload whose `caseType` references an `Omgevingsvergunning` case type with `initialStatus` = the `Ontvangen` UUID and whose `status` is empty
- **WHEN** the object is created
- **THEN** the persisted object's `status` MUST equal the `Ontvangen` UUID
- **AND** no `ObjectTransitionedEvent` MUST be dispatched for the seed

#### Scenario: Explicitly provided value is not overwritten
@e2e exclude a server-side rule (an object-form initial does not overwrite a client-supplied value) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and a create payload whose `status` is explicitly set to the `In behandeling` UUID
- **WHEN** the object is created
- **THEN** the persisted object's `status` MUST equal the `In behandeling` UUID (the client-supplied value wins)

#### Scenario: Missing parent reference makes the seed a no-op
@e2e exclude a server-side rule (an object-form initial seed is a no-op without a parent reference) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and a create payload with an empty `caseType` and an empty `status`
- **WHEN** the object is created
- **THEN** the seed step MUST be a no-op and the `status` field MUST remain unset
- **AND** normal schema validation MUST still apply to the unset field

#### Scenario: Parent without an initial status makes the seed a no-op
@e2e exclude a server-side rule (an object-form initial seed is a no-op when the parent has no initial status) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and a create payload whose `caseType` references a parent whose `initialStatus` is empty
- **WHEN** the object is created
- **THEN** the seed step MUST be a no-op and the `status` field MUST remain unset

### Requirement: Lifecycle provider mode delegates available actions to an app service

The engine MUST support a third lifecycle mode for schemas whose state machine
is data rather than annotation: a per-object workflow template, a per-case-type
status list, or a policy table an administrator edits. When
`x-openregister-lifecycle` declares a non-empty `provider` string and no
non-empty static `transitions` map, `TransitionEngine::availableActions()` SHALL
resolve that value through `LifecycleActionProviderRegistry` and SHALL publish
what the resolved `LifecycleActionProviderInterface` answers.
`availableActions()` on the provider is a read: it MUST NOT mutate the object,
because it is called on a GET the caller may repeat at will. The move it offers
is taken through the same interface's `execute()`, specified below.

Mode precedence SHALL be static, then provider, then graph. A schema declaring a
non-empty `transitions` map SHALL keep it whatever else it declares, so an
annotation that grows a second mode never silently loses the transitions it had.

Each published entry SHALL carry `action`, `to`, `requires`, `description` and
`inputs`, and MAY carry `label` and `blocked`. The `inputs` list SHALL be
normalised through the same code that normalises a static transition's declared
`inputs`, so what a client is told a transition accepts is exactly what the write
path will accept.

#### Scenario: Provider answer is published
@e2e exclude a PHP service call (availableActions() publishes the lifecycle provider's answer in order) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `x-openregister-lifecycle` declares a `provider` tag and no static `transitions`
- **WHEN** `availableActions()` is called for an object of that schema
- **THEN** the response MUST contain the actions the registered provider answered, in the order it answered them

#### Scenario: Static transitions take precedence over a provider
@e2e exclude a PHP service call (availableActions() prefers a static transitions map over a provider) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema declaring both a non-empty `transitions` map and a `provider` tag
- **WHEN** `availableActions()` is called for an object of that schema
- **THEN** the actions MUST be derived from the static `transitions` map only
- **AND** the provider MUST NOT be resolved

#### Scenario: Provider inputs are normalised onto the published contract
@e2e exclude a PHP service call (availableActions() normalises provider inputs to field and required) with no screen of its own; asserted by PHPUnit
- **GIVEN** a provider that answers an action whose `inputs` list contains an entry naming no field
- **WHEN** `availableActions()` is called
- **THEN** that entry MUST be dropped and the remaining entries MUST be published as `{field, required}` pairs

### Requirement: Lifecycle provider mode applies the move through the same app service

A mode that can offer a move and not take it is worse than one that offers
nothing, so the write path SHALL resolve `provider` exactly as the read path
does. `TransitionEngine::transition()` SHALL select modes in the SAME order
`availableActions()` uses — static `transitions`, then `provider`, then `graph`
— and when a non-empty `provider` string is declared beside no non-empty static
map, it SHALL resolve that tag through `LifecycleActionProviderRegistry` and
call `LifecycleActionProviderInterface::execute($object, $userId, $action,
$data)`.

`execute()` is declared on the same interface as `availableActions()` and is
MANDATORY, not an optional second interface: an app that may implement only the
read half can publish a timeline whose every click is refused, which is the
defect this requirement closes. A provider with nothing to offer says so by
answering an empty list; a provider that refuses one move says so by throwing.

THE PROVIDER PERFORMS THE WRITE. OpenRegister SHALL NOT mutate the lifecycle
field and SHALL NOT call `ObjectService::saveObject()` on this path. An app
whose state machine is data owns more than the field the status lands in —
guard re-evaluation, an optimistic version lock, a required closing result, a
status record, side-effect dispatch — and a branch that took a new value back
and saved it would strand all of them and race the app's own write.

OpenRegister SHALL NOT re-derive the posted action before handing it over, and
SHALL pass `$data` through without allowlisting it. The provider re-validates
with the same reader it answered the read with, so there is one authority; a
check in the engine would be a second derivation that can disagree with the
first, and the `inputs` a client was shown came from the provider rather than
from the schema.

After `execute()` returns, the engine SHALL re-read the object through
`ObjectService::find()` and answer the endpoint with what is stored, not with
the provider's echo of it. The provider's return value is a REPORT: exactly one
key, `to`, is read off it, and when it is absent the target state SHALL be read
off the re-read object's lifecycle field. Every other key is the app's own, so
a provider may return its existing result shape verbatim. The engine SHALL then
dispatch `ObjectTransitionedEvent` with the action, the pre-move value of the
lifecycle field as `from`, and that target state as `to`.

THE WRITE BOUNDARY IS DELIBERATELY NOT DECLARED on this path.
`LifecycleWriteBoundary::declaringAction()` exists so the lifecycle listeners
judge the named transition rather than the first one sharing its from/to pair.
In provider mode the annotation carries no `transitions` map, so there is no
name for them to look up; a declaration would tell them a name they cannot
resolve, would claim OpenRegister is applying it through its own save pipeline
while the app is writing across several objects, and would hold that claim open
for the whole app call rather than around one save. The enforcement the
declaration supports has not been lost, it has moved into the provider, which
re-validates the move itself — which is the difference from graph mode, where
the declaration is skipped AND nothing re-checks the move, and which is why
graph mode is documented as unenforced and this is not.
`LifecycleWriteBoundary::around()` still frames the write, because
`transition()` wraps every mode in it, so a rule-driven move that follows from
this one is still drained and still wins the entity that is answered.

#### Scenario: A provider-mode schema takes the move it offered
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition calls the provider's execute()) with no screen of its own; the API check is Newman's job
- **GIVEN** a schema whose `x-openregister-lifecycle` declares a `provider` tag and no static `transitions`
- **AND** a registered provider that published an action for the object's current state
- **WHEN** a client posts that action to the transition endpoint
- **THEN** the provider's `execute()` MUST be called with the object payload, the caller's uid, the action and the posted data
- **AND** OpenRegister MUST NOT save the object itself
- **AND** the response MUST be the object as re-read after the provider's write

#### Scenario: Static transitions take precedence over a provider on the write path
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition applies a static action before the provider) with no screen of its own; the API check is Newman's job
- **GIVEN** a schema declaring both a non-empty `transitions` map and a `provider` tag
- **WHEN** a declared static action is posted to the transition endpoint
- **THEN** the static transition MUST be applied through `ObjectService::saveObject()`
- **AND** the provider MUST NOT be resolved

#### Scenario: The transitioned event names the state the object actually reached
@e2e exclude a background listener (ObjectTransitionedEvent names the state the re-read object reached) with no screen of its own; asserted by PHPUnit
- **GIVEN** a provider whose report does not name a target state
- **WHEN** its move is applied
- **THEN** the dispatched `ObjectTransitionedEvent` MUST carry the lifecycle field of the re-read object as `to`

### Requirement: A provider that cannot answer MUST fail closed rather than return an empty list

An empty action list is a successful answer meaning the object offers no moves
from its current state, so a provider failure MUST NOT be reported as one. When
the declared `provider` resolves to no service, resolves to a service that does
not implement `LifecycleActionProviderInterface`, or throws while answering, the
engine SHALL raise `LifecycleProviderException` and
`TransitionController::availableActions()` SHALL answer HTTP 502. The existing
403 for a caller without `read` permission and 404 for a missing object SHALL be
unchanged.

Because a broken provider declaration fails at read time rather than at save
time, `lifecycle-provider-invalid` and `lifecycle-provider-mode-conflict` SHALL
refuse the schema save, unlike the advisory lifecycle findings that are stored as
written.

ON THE WRITE PATH, THREE FAILURES SHALL STAY DISTINGUISHABLE, because a handler
acts differently on each: a refused move is retried differently, a broken
provider is reported to someone, and a missing object is not retried at all.

- A REFUSAL — a guard said no, the object already moved, a required input is
  absent — SHALL be an ordinary `RuntimeException` from the provider, SHALL NOT
  be wrapped or reclassified by the engine, and SHALL answer HTTP 422 carrying
  the provider's own message. A refusal MUST leave the object untouched.
- A BREAKAGE SHALL answer HTTP 502. The provider declares one by throwing
  `LifecycleProviderException`; the engine raises one itself when the tag
  resolves to nothing or to the wrong type, when the provider throws anything
  that is not a `RuntimeException` (a `TypeError`, an `Error` — an unplanned
  failure is never a considered refusal), and when the object cannot be re-read
  after the write. A provider MUST NOT delete the object as part of a move,
  because the endpoint has nothing truthful left to answer with.
- A MISSING OBJECT SHALL answer HTTP 404, through
  `LifecycleSubjectNotFoundException`, which extends `RuntimeException` so
  REQ-007's "throw `RuntimeException` if not found" still holds and every
  existing catch site is unchanged. This aligns the write path with the read
  path, which already answered 404 for the same condition while the write path
  reported it as a refusal.

`TransitionController::transition()` SHALL catch these in that order —
`LifecycleSubjectNotFoundException`, then `LifecycleProviderException`, then
`RuntimeException` — because each extends the next and a reorder silently
collapses one status into another.

#### Scenario: A refused move answers 422 with the provider's sentence
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition answers 422 with the provider's refusal) with no screen of its own; the API check is Newman's job
- **GIVEN** a registered provider whose `execute()` throws a `RuntimeException` explaining why the move is refused
- **WHEN** a client posts that action to the transition endpoint
- **THEN** the response status MUST be 422 and the body MUST carry the provider's message
- **AND** no `ObjectTransitionedEvent` MUST be dispatched

#### Scenario: A broken provider answers 502 on the write path
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition answers 502 for a broken provider) with no screen of its own; the API check is Newman's job
- **GIVEN** a registered provider whose `execute()` throws a `TypeError`
- **WHEN** a client posts an action to the transition endpoint
- **THEN** the failure MUST be logged and raised as `LifecycleProviderException`
- **AND** the response status MUST be 502, never 422

#### Scenario: A missing object answers 404 on the write path
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition answers 404 for a missing object) with no screen of its own; the API check is Newman's job
- **GIVEN** an object id that resolves to nothing
- **WHEN** a client posts an action to the transition endpoint
- **THEN** the response status MUST be 404, distinct from the 422 a refused move answers

#### Scenario: Unresolvable provider answers 502
@e2e exclude an HTTP contract (GET available actions answers 502 for an unresolvable provider) with no screen of its own; the API check is Newman's job
- **GIVEN** a schema declaring a `provider` tag that no app has registered
- **WHEN** a client calls the available-actions endpoint for an object of that schema
- **THEN** the response status MUST be 502
- **AND** the response MUST NOT contain an empty `actions` list

#### Scenario: Provider with no moves answers an empty list
@e2e exclude an HTTP contract (GET available actions answers 200 with an empty list when the provider has no moves) with no screen of its own; the API check is Newman's job
- **GIVEN** a registered provider that answers an empty list for the object's current state
- **WHEN** a client calls the available-actions endpoint
- **THEN** the response status MUST be 200 and `actions` MUST be an empty list

### Requirement: Schema validation accepts the provider block and refuses two modes on one field

`LifecycleAnnotationValidator` SHALL accept a `provider` key on
`x-openregister-lifecycle` and SHALL shape-check it: `provider` MUST be a
non-empty string, `field` MUST be a non-empty string declared in `properties`,
and the `enum`/`type:string` constraint on that field SHALL be relaxed as it is
for graph mode, because the app owns the state vocabulary. `initial` MAY be
either the literal-string form or the object form `{ "from": ..., "field": ... }`.

Declaring a non-empty `transitions` map or a non-empty `graph` block beside
`provider` SHALL be refused with `lifecycle-provider-mode-conflict`. The engine
does resolve the ambiguity by precedence, but the mode it drops would read as
declared and never run, which is the failure the graph `condition` refusal
already guards against. An empty `transitions` or `graph` value declares no
second mode and SHALL NOT be refused.

#### Scenario: Valid provider annotation passes validation
- **GIVEN** a schema whose `x-openregister-lifecycle` declares a `provider` tag, a `field` present in `properties` with no enum, and an object-form `initial`
- **WHEN** the schema is validated
- **THEN** `LifecycleAnnotationValidator` MUST return no errors
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Lifecycle\LifecycleAnnotationValidatorTest::testProviderModeValidatesWithoutAnEnum

#### Scenario: Empty provider is rejected
@e2e exclude a server-side rule (schema validation refuses an empty provider with lifecycle-provider-invalid) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation whose `provider` is an empty string
- **WHEN** the schema is validated
- **THEN** the validator MUST return `lifecycle-provider-invalid`

#### Scenario: Two modes on one field are rejected
@e2e exclude a server-side rule (schema validation refuses two lifecycle modes on one field) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation declaring both `provider` and a non-empty `transitions` map
- **WHEN** the schema is validated
- **THEN** the validator MUST return `lifecycle-provider-mode-conflict`

### Requirement: A transition MAY declare `actions[]` that OpenRegister MUST execute on any transition form

OpenRegister MUST execute the `actions[]` a schema declares on a lifecycle
transition whenever that transition occurs, regardless of the transition form.
A schema's `x-openregister-lifecycle.transitions[<action>]` MAY declare an
`actions` array; each entry is an action envelope with a required `action` name,
an optional `actionParameters` object, and an optional `condition` string. When an
object's lifecycle field moves along a declared transition — through
`TransitionEngine::transition()` **or** through a plain list-form edit of the
lifecycle field via `ObjectService::saveObject()` — OpenRegister MUST run that
transition's declared actions.

`LifecycleActionListener`, on `ObjectUpdatingEvent`, MUST parse
`x-openregister-lifecycle` off `Schema::getConfiguration()`, match the transition
from the old and new value of the lifecycle `field`/`property` (the same match
`LifecycleValidationListener` performs), and — when the matched transition
declares a non-empty `actions[]` — invoke `LifecycleActionExecutor`. Because the
listener runs on the save path, the declared actions MUST run for every
transition form, closing the gap where list-form transitions bypassed
`TransitionEngine` and ran no actions at all.

The listener MUST NOT run actions when a prior listener has stopped propagation
(a rejected or approval-blocked transition), and MUST NOT run actions on an
initial create (no prior object state).

`LifecycleActionExecutor` MUST resolve each action's `action` name to a
`LifecycleActionInterface` handler through `LifecycleActionRegistry`. A
self-mutating handler returns the modified object payload, which the executor
threads to the next action and which the listener applies to the object before
persistence. When an action declares a `condition`, the executor MUST evaluate it
(`@self.<field>` / `@previous.<field>` equality against the new/old payload) and
skip the action when it does not hold.

`LifecycleActionRegistry` MUST ship built-in handlers for the action names
`set-fields` and `set-field` (stamping declared field values onto the object,
resolving the `@now` token to an ISO-8601 UTC timestamp). Action names without a
built-in MUST resolve to an app-registered service under that id.

A declared action that resolves to **no** registered handler, an action envelope
with no `action` name, or an **unparseable** `condition`, MUST FAIL LOUDLY —
`LifecycleActionExecutor`/`LifecycleActionRegistry` throw a `RuntimeException`
that propagates out of the listener and aborts the save. A declared action MUST
NOT be silently dropped — silent no-op is the exact defect this requirement
eliminates.

#### Scenario: A declared action runs on a list-form transition
@e2e exclude a background listener (LifecycleActionListener runs a set-fields action on a list-form transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `activate` transition (draft → active) declares `actions: [{ "action": "set-fields", "actionParameters": { "activatedAt": "@now" } }]`
- **AND** an object whose lifecycle field is edited from `draft` to `active` through an ordinary `saveObject()` (no `TransitionEngine` call)
- **WHEN** the `ObjectUpdatingEvent` fires
- **THEN** the `set-fields` action MUST run and `activatedAt` MUST be stamped onto the object payload that is persisted

#### Scenario: A declared action naming a missing handler fails loudly
@e2e exclude a PHP service call (LifecycleActionRegistry::resolve() throws for an unregistered action) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition that declares `actions: [{ "action": "phantom-materialiser" }]` with no service registered under `phantom-materialiser`
- **WHEN** that transition is attempted
- **THEN** `LifecycleActionRegistry::resolve()` MUST throw a `RuntimeException` naming the unregistered action
- **AND** the exception MUST propagate out of `LifecycleActionListener` (aborting the save), never a silent no-op

#### Scenario: A blocked transition runs no actions
@e2e exclude a background listener (LifecycleActionListener runs no actions for a blocked transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition whose `ObjectUpdatingEvent` has already been rejected or blocked by a prior listener (propagation stopped)
- **WHEN** `LifecycleActionListener::handle()` runs
- **THEN** it MUST return without resolving or running any action

#### Scenario: An action condition that does not hold is skipped
@e2e exclude a server-side rule (a lifecycle action whose condition does not hold is skipped) with no screen of its own; asserted by PHPUnit
- **GIVEN** an action declaring `condition: "@self.settlementMode == 'reimbursable'"` on a transition
- **AND** the transitioning object's `settlementMode` is `passthrough`
- **WHEN** the executor runs the transition's actions
- **THEN** the conditioned action MUST NOT run and its handler MUST NOT be resolved

### Requirement: A lifecycle kept as data is validated through one entry point
An app that lets a person author a state machine as an object (a process template, not a schema annotation) MUST be able to validate that graph through `LifecycleTransitionsValidator::validate(states, initial, transitions, knownGuards)` without wrapping it in a schema. The method MUST return a list of `{code, message}` errors, empty when the graph is valid, and MUST refuse: no named state (`lifecycle-states-empty`), a missing or undeclared initial state (`lifecycle-initial-missing`, `lifecycle-initial-not-declared`), a transition that is not an object or lacks `from` or `to` (`lifecycle-transition-malformed`, `lifecycle-from-missing`, `lifecycle-to-missing`), an endpoint that is not a declared state (`lifecycle-from-not-declared`, `lifecycle-to-not-declared`), a declared state no transition starts or ends in that is not the initial state (`lifecycle-state-unreachable`), and, when the app passes its guard catalogue, a guard token outside it (`lifecycle-guard-unknown`). The unreachable rule MUST NOT be applied to `x-openregister-lifecycle` schema annotations, where an enum value nothing moves to is a legitimate legacy value and refusing it would stop shipped schemas from importing.

#### Scenario: A state no transition touches is refused
@e2e exclude a server-side rule (lifecycle graph validation refuses an unreachable state) with no screen of its own; asserted by PHPUnit
- **GIVEN** states `draft`, `decided` and `orphan`, initial state `draft`, and one transition from `draft` to `decided`
- **WHEN** the app validates the graph
- **THEN** the result MUST hold exactly one error, code `lifecycle-state-unreachable`, whose message names `orphan`

#### Scenario: A dangling transition is refused by name
@e2e exclude a server-side rule (lifecycle graph validation refuses a transition to an undeclared state) with no screen of its own; asserted by PHPUnit
- **GIVEN** states `draft` and `decided` and a transition from `decided` to `ghost`
- **WHEN** the app validates the graph
- **THEN** the result MUST hold `lifecycle-to-not-declared` with a message naming `ghost`

#### Scenario: A guard token outside the catalogue is refused
@e2e exclude a server-side rule (lifecycle graph validation refuses a guard token outside the catalogue) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring guards `quorum_met` and `made_up_token`, and the catalogue `quorum_met`
- **WHEN** the app validates the graph with that catalogue
- **THEN** the result MUST hold `lifecycle-guard-unknown` naming `made_up_token`, so a typo never disables a guard

#### Scenario: Without a catalogue guards are only shape-checked
@e2e exclude a server-side rule (lifecycle graph validation only shape-checks guards without a catalogue) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition whose `guards` is a list of non-empty strings
- **WHEN** the app validates the graph without a catalogue
- **THEN** the guards MUST be accepted, and a `guards` value that is not a list MUST be refused with `lifecycle-guards-malformed`

### Requirement: A lifecycle state declares hidden, read-only and required fields per role

`x-openregister-lifecycle.states.<state>.fields` MAY declare `hidden`,
`readOnly` and `required` lists of `{fields, groups}`. Schema-save
validation SHALL refuse a field the schema does not declare, a state the
lifecycle does not declare, and a transition `inputs` entry naming a field
`hidden` in the target state.

#### Scenario: an unknown field is refused at schema save
@e2e exclude a server-side rule (schema save refuses a per-state field rule naming an unknown field) with no screen of its own; asserted by PHPUnit

- **GIVEN** a lifecycle whose state `open` requires field `outcome` and a schema without `outcome`
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming `outcome` and `open`

### Requirement: A state declares entry and exit conditions

`x-openregister-lifecycle.states.<state>` MAY declare `entry` and `exit`
conditions over the object's data, grouped with and or or. An entry
condition SHALL be evaluated on every path into the state and an exit
condition on every path out of it, whichever transition is used. A refusal
SHALL name the clause that failed, in the schema author's declared
message where one is given. Schema-save validation SHALL refuse a
condition naming a property the schema does not declare.

#### Scenario: one rule guards every path into a state

- **GIVEN** a state `besloten` whose entry condition requires `besluit` to be present, reachable by three transitions
- **WHEN** an object without `besluit` is moved into it by any of the three
- **THEN** the move is refused and the refusal names `besluit`

#### Scenario: the failing clause is named
@e2e exclude a server-side rule (a refused state condition names the failing clause) with no screen of its own; asserted by PHPUnit

- **GIVEN** an entry condition grouping two clauses with and
- **WHEN** the second clause is false
- **THEN** the refusal names the second clause

#### Scenario: a condition on an undeclared property is refused at schema save
@e2e exclude a server-side rule (schema save refuses a state condition on an undeclared property) with no screen of its own; asserted by PHPUnit

- **GIVEN** an exit condition naming a property the schema does not declare
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming the property

### Requirement: Referential-integrity CASCADE deletions MUST be batched

`ReferentialIntegrityService::applyDeletionActions()` SHALL apply the CASCADE
targets of a pre-computed `DeletionAnalysis` with batched statements: ONE
cross-magic-table lookup resolving all target UUIDs, one
`UPDATE ... SET _deleted = CASE _uuid ... END WHERE _uuid IN (...)` per magic
table (per-target `deletedBy`/`deletedAt`/`objectId`/`organisation` attribution
metadata bound per row), and ONE multi-row audit INSERT — instead of a
cross-table scan plus a single-row audit INSERT per target.

Per-target semantics SHALL be preserved: an object-updating event is dispatched
per target before the write (a hook stopping propagation skips that target; a
payload-modifying hook routes that target through the full-row save), an
object-updated event is dispatched per target after the write, and one audit
row is written per analysis target (a target referenced through two properties
yields two rows). Targets the uuid-based batch lookup cannot resolve — and all
targets when the batched resolve or write fails — SHALL fall back to the
legacy per-object pipeline unchanged. RESTRICT, SET_NULL and SET_DEFAULT
handling and the SET_NULL → SET_DEFAULT → CASCADE (deepest first) execution
order are unchanged.

#### Scenario: CASCADE targets are soft-deleted with batched statements
@e2e exclude a PHP service call (applyDeletionActions() soft-deletes CASCADE targets in batched statements) with no screen of its own; asserted by PHPUnit
- **GIVEN** a deletion analysis with N CASCADE targets stored in one magic table
- **WHEN** `applyDeletionActions()` runs
- **THEN** the targets are resolved with one batched cross-table lookup
- **AND** soft-deleted with one UPDATE statement carrying per-target attribution
  metadata including the acting user and active organisation
- **AND** N per-object updating and updated events are dispatched
- **AND** N audit rows are persisted with one multi-row INSERT

#### Scenario: Batch misses keep the per-object pipeline
@e2e exclude a PHP service call (applyDeletionActions() sends batch misses through the per-object pipeline) with no screen of its own; asserted by PHPUnit
- **GIVEN** a deletion analysis where one CASCADE target UUID is not found by the
  batched lookup
- **WHEN** `applyDeletionActions()` runs
- **THEN** that target is deleted and audited through the unchanged per-object
  pipeline
- **AND** the resolved targets are still handled by the batched statements

#### Scenario: Batch failure falls back to the per-object pipeline
@e2e exclude a PHP service call (applyDeletionActions() falls back per object when the batch fails) with no screen of its own; asserted by PHPUnit
- **GIVEN** the batched lookup or the batched soft-delete write fails
- **WHEN** `applyDeletionActions()` continues
- **THEN** every CASCADE target is retried through the legacy per-object
  pipeline and no exception escapes

#### Scenario: Non-CASCADE actions are untouched
@e2e exclude a PHP service call (applyDeletionActions() leaves non-CASCADE actions per object) with no screen of its own; asserted by PHPUnit
- **GIVEN** a deletion analysis with SET_NULL and SET_DEFAULT targets
- **WHEN** `applyDeletionActions()` runs
- **THEN** those targets are processed per object exactly as before, before any
  CASCADE deletion

### Requirement: An app can run a transition as the system after approving the caller itself (REQ-TAS-001)

OpenRegister SHALL offer a server-side entry point, `TransitionEngine::transitionAsSystem()`,
through which app code that has already checked the caller runs a named
transition on an object the caller holds no right on. The entry point SHALL
require the id of the app taking that decision and SHALL refuse an empty
one. On that path OpenRegister SHALL skip its own read check on the
subject, its `update` check on the subject, and RBAC and the organisation
filter on the lifecycle save, and nothing else.

#### Scenario: the normal path still refuses a caller without rights
@e2e exclude a server-side rule (transition() refuses a caller without rights outside transitionAsSystem()) with no screen of its own; asserted by PHPUnit

- **GIVEN** a draft object the session user may not read or update
- **WHEN** the user's request runs the transition through `transition()`
- **THEN** the transition is refused and nothing is written

#### Scenario: the same caller succeeds through the system entry point

- **GIVEN** the same draft and the same session user, and an app that has checked the user itself
- **WHEN** the app calls `transitionAsSystem()` naming itself
- **THEN** the object moves to the transition's target state
- **AND** OpenRegister's `update` check is not consulted
- @e2e exclude {server-side entry point with no HTTP route, covered by TransitionEngineAsSystemTest}

#### Scenario: an app must name itself
@e2e exclude a PHP service call (transitionAsSystem() refuses an empty app id) with no screen of its own; asserted by PHPUnit

- **WHEN** `transitionAsSystem()` is called with an empty app id
- **THEN** it is refused before the object is read

### Requirement: What a transition declares still runs on the system path (REQ-TAS-002)

On the system path the lifecycle save SHALL still dispatch the update
event, so the transition's declared `authorization`, `condition` and
`requires` guard run and see the session user, the real caller, and a
refusal from any of them SHALL refuse the transition. The declared
`actions[]` and the transitioned event SHALL run with the real caller as
their user.

#### Scenario: the guard runs with the real caller

- **GIVEN** a transition that `requires` an app guard
- **WHEN** an app runs it through `transitionAsSystem()`
- **THEN** the guard is asked once, with the session user's id
- @e2e exclude {listener contract, covered by TransitionEngineAsSystemTest with the real LifecycleValidationListener}

#### Scenario: a guard refusal still refuses

- **GIVEN** a guard that denies the move
- **WHEN** an app runs the transition through `transitionAsSystem()`
- **THEN** the transition is refused with `lifecycle-guard-denied`
- @e2e exclude {listener contract, covered by TransitionEngineAsSystemTest with the real LifecycleValidationListener}

### Requirement: A system transition is recorded with the real caller and the app (REQ-TAS-003)

The audit row of a system transition SHALL name the real caller as its
user and SHALL carry `transitionAsSystem: {"app": "<app id>"}` in its change
set. The mark SHALL apply only while the transition's write runs and SHALL
be released when the write is refused. An ordinary write SHALL carry no
such mark. Each system transition SHALL also be logged at info level with
the app, the caller, the object and the action.

#### Scenario: the audit row names both
@e2e exclude a server-side rule (a system transition's audit row names the real caller and the app) with no screen of its own; asserted by PHPUnit

- **GIVEN** an app runs a transition through `transitionAsSystem()` for user `learner-1`
- **WHEN** the audit row of that write is built
- **THEN** its user is `learner-1` and its change set carries `transitionAsSystem` with the app id

#### Scenario: the mark does not outlive the write
@e2e exclude a server-side rule (the transitionAsSystem mark does not outlive its write) with no screen of its own; asserted by PHPUnit

- **GIVEN** a system transition that finished, or was refused
- **WHEN** the same object is saved again in the same request
- **THEN** that save carries no system mark

### Requirement: The HTTP API cannot reach the system path (REQ-TAS-004)

No controller SHALL call `transitionAsSystem()`, and nothing in the
transition payload SHALL select the system path.

#### Scenario: the payload cannot ask for it
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition ignores _rbac, asSystem and app in the payload) with no screen of its own; the API check is Newman's job

- **GIVEN** a caller without rights on the object
- **WHEN** the transition endpoint is called with `_rbac`, `asSystem` or `app` in the payload
- **THEN** the transition is refused as for any caller without rights

#### Scenario: no controller calls it
@e2e exclude a source-code property (no controller under lib/Controller calls transitionAsSystem()) with no screen of its own; asserted by PHPUnit

- **WHEN** the source under `lib/` is searched for calls to `transitionAsSystem()`
- **THEN** none is found under `lib/Controller`

### Requirement: A transition MAY declare `inputs[]` bounding the payload it accepts

A schema's `x-openregister-lifecycle.transitions[<action>]` MAY declare an
`inputs` array whose entries name a property of that schema and whether it is
required: `inputs: [{"field": "<propertyName>", "required": true|false}]`.

OpenRegister MUST enforce that declaration as an ALLOWLIST when a transition
is applied with a payload:

- A payload key the transition does not declare MUST be REJECTED. A
  transition that declares no `inputs` therefore accepts NO payload at all —
  which is the existing behaviour of every transition in the fleet and MUST
  remain so, so that opting in is explicit and no schema changes behaviour by
  this requirement being written down.
- A declared `required` input that is absent from the payload, or supplied as
  an empty string, MUST be REJECTED.
- Accepted values MUST be merged into the object write that carries the
  transition, so ordinary save-path schema validation and read-only
  enforcement apply to them exactly as to any other object write. OpenRegister
  MUST NOT validate an accepted value only against the `inputs` declaration:
  the declaration says which fields may be supplied, and the schema says what
  a legal value is.
- The accepted values and the lifecycle field change MUST land in ONE save, so
  a caller cannot observe an object whose values were written while its state
  change was refused, or the reverse.

A rejection MUST carry the offending field names in a machine-readable form
alongside the human message, and MUST distinguish an undeclared key from a
missing required input. A malformed payload is a client error and MUST be
reported as one, distinctly from a transition that is refused from the current
state and from one the caller is not authorized to take.

Declaring `inputs` MUST NOT change which transitions are available, who may
take them, or what any existing declared guard, authorization gate or
`actions[]` entry does.

#### Scenario: A transition with no declared inputs rejects a payload
@e2e exclude a server-side rule (a transition without declared inputs refuses any payload field) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `approve` transition declares no `inputs`
- **WHEN** the transition is applied with a payload containing one field
- **THEN** the call MUST be rejected naming that field as undeclared
- **AND** the object's lifecycle field MUST be unchanged

#### Scenario: A declared required input is enforced
@e2e exclude a server-side rule (a declared required transition input is enforced) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `reject` transition declaring `inputs: [{"field": "reason", "required": true}]`
- **WHEN** the transition is applied with an empty payload
- **THEN** the call MUST be rejected naming `reason` as a missing required input
- **AND** the response MUST carry that field name machine-readably

#### Scenario: An accepted value is still validated by the schema
@e2e exclude a server-side rule (an accepted transition input is still validated by the schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `reject` transition declaring `reason` as an input, where the
  schema constrains `reason` to an enumerated set
- **WHEN** the transition is applied with a `reason` outside that set
- **THEN** the save-path validation MUST refuse the write
- **AND** the object's lifecycle field MUST be unchanged

#### Scenario: An accepted value cannot overwrite a read-only property
@e2e exclude a server-side rule (an accepted transition input cannot overwrite a read-only property) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring an input naming a property the schema marks
  read-only
- **WHEN** the transition is applied supplying that property
- **THEN** the read-only enforcement on the save path MUST apply exactly as it
  does to any other object write

### Requirement: The available-actions response MUST publish each action's declared inputs

Every action returned by the available-actions endpoint MUST carry the
declared `inputs` for that transition — the field names and their required
flags — so a client can present the payload the transition expects without
reading the schema.

An action whose transition declares no inputs MUST carry an EMPTY inputs list
rather than omitting the key. Absent and empty MUST NOT be the same value on
this response: empty is the positive statement "this transition accepts no
payload", which is exactly what the allowlist enforces, and a client must be
able to read it as such rather than infer it from silence.

This MUST hold for actions derived from a static transition map and for
actions derived at runtime from a graph block, so a client's handling of the
response does not have to know which mode a schema uses.

The endpoint's existing per-action keys MUST be unchanged, and the existing
read-permission check that gates the response MUST be unchanged: publishing
what a transition accepts MUST NOT be reachable by a caller who may not read
the object.

#### Scenario: A declaring transition publishes its fields
@e2e exclude an HTTP contract (GET available actions publishes a transition's declared inputs) with no screen of its own; the API check is Newman's job
- **GIVEN** a schema whose `reject` transition declares two inputs, one required
- **AND** an object in a state from which `reject` is available
- **WHEN** the available-actions endpoint is called for that object
- **THEN** the `reject` action MUST carry both field names with their required flags

#### Scenario: A non-declaring transition publishes an empty list
@e2e exclude an HTTP contract (GET available actions publishes an empty inputs list) with no screen of its own; the API check is Newman's job
- **GIVEN** a transition declaring no `inputs`
- **WHEN** the available-actions endpoint is called
- **THEN** that action MUST carry an empty inputs list
- **AND** the key MUST be present

#### Scenario: A caller without read permission still learns nothing
@e2e exclude an HTTP contract (GET available actions is refused without read permission) with no screen of its own; the API check is Newman's job
- **GIVEN** a user without read permission on an object
- **WHEN** they call the available-actions endpoint for it
- **THEN** the call MUST be refused
- **AND** no field name from any transition MUST appear in the response

### Requirement: A lifecycle transition MAY fire automatically when its `autoWhen` rule holds after a write

A transition declared in `x-openregister-lifecycle.transitions` MAY carry an optional `autoWhen`, whose
value is a JSONLogic rule object. After an object is created or updated through the object save path,
OpenRegister SHALL look for a transition whose `from` contains the object's current lifecycle value and
whose `autoWhen` holds for the object as written. When exactly one such transition exists, OpenRegister
SHALL fire it as a named transition, exactly as `POST /api/objects/{id}/transition` would with that
transition's name and no payload.

A transition whose `to` equals the object's current lifecycle value SHALL NOT fire automatically, because
the move would change nothing and would repeat on every write.

A transition WITHOUT an `autoWhen` key SHALL behave exactly as before and SHALL never fire on its own.
The key is additive and never required.

A write made inside a system operation (a configuration import, a repair step, seeding) dispatches no
object events, and SHALL therefore fire no automatic transition. Seeding is not a user action, and an
automatic move on seed data has no one to act as.

#### Scenario: An automatic transition fires after an update and the response carries the new state
@e2e exclude a server-side rule (an autoWhen transition fires after an update and the save response carries the new state) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition `beslissen` with `from: ["in-behandeling"]`, `to: "besloten"` and `autoWhen: { "!!": { "var": "object.motivering" } }`
- **AND** an object in state `in-behandeling` without a `motivering`
- **WHEN** the object is updated through an ordinary object save that sets a non-empty `motivering`
- **THEN** the response to that save MUST carry the lifecycle value `besloten`
- **AND** a fresh read of the object MUST return `besloten`

#### Scenario: An automatic transition fires after a create
@e2e exclude a server-side rule (an autoWhen transition fires after a create) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same transition and a schema whose declared `initial` state is `in-behandeling`
- **WHEN** an object is created carrying a non-empty `motivering`
- **THEN** the response to the create MUST carry the lifecycle value `besloten`

#### Scenario: An automatic transition does not fire while its rule does not hold
@e2e exclude a server-side rule (an autoWhen transition does not fire while its rule does not hold) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same transition
- **WHEN** an object in state `in-behandeling` is updated without a `motivering`
- **THEN** the response MUST carry the lifecycle value `in-behandeling`
- **AND** no transition MUST be applied

#### Scenario: A transition without autoWhen never fires automatically
@e2e exclude a server-side rule (a transition without autoWhen never fires automatically) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring no `autoWhen`
- **WHEN** an object in its `from` state is saved
- **THEN** no transition MUST be applied and the lifecycle value MUST be unchanged

#### Scenario: A move to the current value is never fired
@e2e exclude candidate selection is internal, covered by PHPUnit
- **GIVEN** a transition whose `from` contains its own `to`, such as `from: ["ontvangen", "in-behandeling"]`, `to: "in-behandeling"`, with an `autoWhen` that holds
- **WHEN** an object in state `in-behandeling` is saved
- **THEN** that transition MUST NOT fire

#### Scenario: A write inside a system operation fires no automatic transition
@e2e exclude a server-side rule (a write inside a system operation fires no automatic transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition whose `autoWhen` holds
- **WHEN** the object is written inside a system operation
- **THEN** no automatic transition MUST be applied

### Requirement: An automatic transition MUST obey every gate a manual transition obeys

An automatic transition SHALL be applied through the same path as a named transition, so every rule
that can refuse a manual transition SHALL be able to refuse the automatic one, in the same order: the
object `update` permission, the `from` check, the `authorization` list, the `condition`, the `requires`
guard, and any approval-chain gate. When the transition is applied, its declared `actions[]` SHALL run
exactly as they do for a manual transition.

When any of those gates refuses the automatic transition, OpenRegister SHALL NOT apply it, SHALL leave
the object in the state the triggering write left it in, and SHALL log the refusal at warning level
naming the schema, the object, the transition and the refusal code. The refusal SHALL NOT be retried,
SHALL NOT be surfaced to the caller as an error, and SHALL NOT affect the triggering write. A later
write that finds the rule still holding SHALL try again.

A transition declaring a required input cannot be fired automatically, because an automatic move
carries no payload. That declaration is refused at schema-save time; see the validation requirement.

#### Scenario: An automatic transition refused by its condition leaves the triggering write intact
@e2e exclude a server-side rule (an automatic transition refused by its condition leaves the triggering write intact) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds and a `condition` that does not hold
- **WHEN** an object in its `from` state is saved with other field changes
- **THEN** the save MUST succeed and its field changes MUST be stored
- **AND** the response MUST carry the unchanged lifecycle value
- **AND** no transition MUST be applied

#### Scenario: An automatic transition refused by its authorization list is not applied
@e2e exclude a server-side rule (an automatic transition refused by its authorization list is not applied) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds and an `authorization` list naming a group the saving user is not in
- **WHEN** that user saves the object
- **THEN** the save MUST succeed and the transition MUST NOT be applied
- **AND** a warning MUST be logged carrying the code `lifecycle-transition-unauthorized`

#### Scenario: A denying guard stops the automatic transition
@e2e exclude a server-side rule (a denying guard stops an automatic transition and logs lifecycle-guard-denied) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds and a `requires` guard that denies
- **WHEN** the object is saved
- **THEN** the transition MUST NOT be applied and a warning MUST be logged carrying the code `lifecycle-guard-denied`

#### Scenario: An automatic transition runs its declared actions
@e2e exclude a server-side rule (an automatic transition runs its declared actions) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds and a declared `actions[]` entry
- **WHEN** the automatic transition is applied
- **THEN** that action MUST run exactly as it runs for the same transition fired by name

### Requirement: A sync automatic transition MUST be applied after the triggering write completes and MUST NOT unwind it

A `sync` automatic transition SHALL be applied in the same request as the write that triggered it, and
SHALL be applied only after that write is complete: after its object row, its audit row, and any
follow-up write the same save makes to the same object. It SHALL be applied before the response is
produced, so the response of the triggering request SHALL carry the lifecycle value the automatic
transition reached. This holds for both routes that write an object: an ordinary object save, and a
named transition whose save makes a further automatic transition hold.

The triggering write SHALL NOT be unwound, failed or delayed in its commit by anything the automatic
transition does. An exception raised while applying it SHALL be caught and logged at warning level; the
triggering request SHALL answer as it would have without the automatic transition.

For a named transition that triggers an automatic one, the `ObjectTransitionedEvent` of the named
transition SHALL be dispatched before that of the automatic transition, so a listener sees the moves in
the order they happened.

#### Scenario: The named-transition route returns the state an automatic transition reached
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition returns the state an automatic transition reached) with no screen of its own; the API check is Newman's job
- **GIVEN** a manual transition `indienen` from `concept` to `ingediend`, and a transition `beoordelen` from `ingediend` to `in-beoordeling` whose `autoWhen` holds
- **WHEN** `POST /api/objects/{id}/transition` is called with action `indienen`
- **THEN** the response MUST carry the lifecycle value `in-beoordeling`

#### Scenario: The triggering write's audit row precedes the automatic one
@e2e exclude a server-side rule (the triggering write's audit row precedes the automatic transition's) with no screen of its own; asserted by PHPUnit
- **GIVEN** a save that makes an automatic transition hold
- **WHEN** both writes have been applied
- **THEN** the audit row of the triggering save MUST precede the audit row of the automatic transition

#### Scenario: A save that also writes file properties keeps the automatic move
@e2e exclude the stale second write is internal to the save pipeline, covered by PHPUnit
- **GIVEN** a save carrying a file property that makes an automatic transition hold
- **WHEN** the save and the automatic transition have been applied
- **THEN** the stored lifecycle value MUST be the one the automatic transition reached

#### Scenario: The named transition's event precedes the automatic transition's event
@e2e exclude a background listener (ObjectTransitionedEvent for a named transition precedes the automatic one) with no screen of its own; asserted by PHPUnit
- **GIVEN** a named transition whose save makes an automatic transition hold
- **WHEN** both have been applied
- **THEN** `ObjectTransitionedEvent` for the named transition MUST be dispatched before `ObjectTransitionedEvent` for the automatic one

#### Scenario: An exception while applying an automatic transition does not fail the request
@e2e exclude a server-side rule (an exception in an automatic transition does not fail the save) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds, whose application raises an exception
- **WHEN** the object is saved
- **THEN** the save MUST answer with the status it would have had without the automatic transition
- **AND** the exception MUST be logged at warning level naming the transition

### Requirement: `executionMode` selects sync or async, using the flow engine's two values

@e2e exclude background job execution is not browser-observable, covered by PHPUnit

A transition declaring `autoWhen` MAY also declare `executionMode`. Its value SHALL be exactly one of the
two values the flow engine already defines for the same question, `sync` and `async`, and OpenRegister
SHALL compare against those definitions rather than spelling the strings anew. When `executionMode` is
absent, the transition SHALL run `sync`.

An `async` automatic transition SHALL be decided at the moment its `sync` counterpart would be applied,
using the same document, and SHALL then be queued and applied off-request. The queued move SHALL be
applied only when the object has not been written since the decision. When it has, the queued move
SHALL be dropped silently, because the newer write made its own decision.

A write made outside any request-scoped save, such as a bulk save, a deferred create event or a revert,
has no point at which a `sync` move can be applied after the write completes and before a response. Its
automatic transitions SHALL be queued as `async`, whatever their declared mode.

When the instance's listener-deferral kill switch is set to run deferred work inline, an `async`
automatic transition decided inside a request-scoped save SHALL be applied where a `sync` one would be.
A move decided outside a request-scoped save SHALL still be queued, because there is no safe inline
point for it.

#### Scenario: An absent executionMode runs sync
@e2e exclude a server-side rule (an absent executionMode applies the automatic transition before the response) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `autoWhen` and no `executionMode`
- **WHEN** its rule holds after a save
- **THEN** it MUST be applied before the response is produced

#### Scenario: An async automatic transition is applied off-request
@e2e exclude a background job (an async automatic transition applied off-request) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `autoWhen` and `executionMode: "async"` whose rule holds after a save
- **WHEN** the save's response is produced
- **THEN** the response MUST carry the unchanged lifecycle value
- **AND** once the queued move is processed, the object MUST carry the transition's `to` value

#### Scenario: A queued move is dropped when the object changed in between
@e2e exclude a background job (a queued automatic transition dropped when the object changed) with no screen of its own; asserted by PHPUnit
- **GIVEN** a queued `async` automatic transition
- **AND** a later write to the same object before the queue is processed
- **WHEN** the queued move is processed
- **THEN** it MUST NOT be applied

#### Scenario: A write outside a request-scoped save queues its automatic transitions
@e2e exclude a background job (a bulk save queues its automatic transitions) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `sync` transition whose rule holds after a bulk save
- **WHEN** the bulk save completes
- **THEN** the automatic transition MUST be queued and applied off-request

#### Scenario: An unrecognised stored executionMode does not fire
@e2e exclude a server-side rule (an unrecognised stored executionMode does not fire and logs a warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored transition whose `executionMode` is neither `sync` nor `async`
- **WHEN** its rule holds after a save
- **THEN** it MUST NOT fire and a warning MUST be logged naming the transition

### Requirement: Automatic transitions MUST be bounded by a loop cap that logs its breach

An automatic transition's own write is a write, so it can make another automatic transition hold. A
pass is the work started by one write and everything it triggers automatically. Within a pass,
OpenRegister SHALL keep applying automatic transitions one at a time, re-deciding after each, until no
rule holds or the pass is cut.

A pass SHALL be cut, for the object concerned, when either limit is reached:

- **Revisit.** A move whose `to` is a state the object already occupied in this pass, including the
  state it started in, SHALL NOT be made.
- **Ceiling.** At most 10 automatic transitions SHALL be applied to one object in one pass.

A cut SHALL be logged at error level, naming the schema, the object, the limit reached and the sequence
of transitions applied so far. The cut SHALL NOT raise an exception and SHALL NOT recurse. The ceiling
is a fixed constant of the engine and SHALL NOT be configurable per schema or per instance.

A pass SHALL survive an `async` hop: a queued move SHALL carry the pass's count and visited states, and
the job applying it SHALL continue the same pass rather than start a new one. A loop SHALL NOT escape
the cap by crossing into a background job.

#### Scenario: A chain of automatic transitions continues in the same pass
@e2e exclude a server-side rule (a chain of automatic transitions continues in the same pass) with no screen of its own; asserted by PHPUnit
- **GIVEN** transitions `a` from `stap-1` to `stap-2` and `b` from `stap-2` to `stap-3`, both `sync` with an `autoWhen` that holds
- **WHEN** an object in `stap-1` is saved
- **THEN** the response MUST carry the lifecycle value `stap-3`

#### Scenario: A ping-pong between two states stops at the first revisit
@e2e exclude a server-side rule (an automatic ping-pong stops at the first revisit) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition from `heen` to `terug` and a transition from `terug` to `heen`, both with an `autoWhen` that always holds
- **WHEN** an object in `heen` is saved
- **THEN** exactly one automatic transition MUST be applied
- **AND** the response MUST carry the lifecycle value `terug`

#### Scenario: A chain longer than the ceiling stops at ten moves
@e2e exclude a server-side rule (an automatic transition chain stops at ten moves) with no screen of its own; asserted by PHPUnit
- **GIVEN** twelve states `s0` to `s11` and eleven transitions each moving one state forward, all with an `autoWhen` that always holds
- **WHEN** an object in `s0` is saved
- **THEN** exactly ten automatic transitions MUST be applied
- **AND** the response MUST carry the lifecycle value `s10`

#### Scenario: A cut is logged at error level with the chain
@e2e exclude a server-side rule (a cut automatic chain is logged at error level) with no screen of its own; asserted by PHPUnit
- **GIVEN** a pass cut by either limit
- **WHEN** the cut happens
- **THEN** one error-level log line MUST name the schema, the object, the limit and the transitions applied

#### Scenario: The count travels with an async hop
@e2e exclude background job execution, covered by PHPUnit
- **GIVEN** an `async` automatic transition queued after nine automatic transitions in one pass
- **WHEN** the job applies it and a further rule holds
- **THEN** the job MUST apply at most one more move and then cut the pass

### Requirement: The `autoWhen` document is the condition document, read when the move is decided


An `autoWhen` SHALL be evaluated against the same four top-level keys a transition `condition` reads,
and against no others:

- `object`: the object as the triggering write stored it, so its lifecycle field holds the transition's
  `from` value;
- `previous`: the object as it was before the triggering write, or an empty object when that write
  created it;
- `user`: the identity the automatic transition acts as, as `uid` and `groups`, with an empty string and
  an empty list when there is none;
- `transition`: the candidate transition, as `action`, `from` (the current value) and `to`.

The keys are shared with `condition` and their meaning differs in one place an author must know: in an
`autoWhen`, `object` holds the state being LEFT, whereas in a `condition` it holds the state being
ENTERED. An `autoWhen` is decided once per candidate per step of the pass, after the triggering write
is complete, so it reads computed fields and defaults as stored.

A reference to a key the document does not carry SHALL resolve to null. An expression that cannot be
evaluated SHALL count as not holding, so an unevaluable rule never moves an object.

#### Scenario: The rule reads the object as stored
@e2e exclude a server-side rule (autoWhen reads the object as stored) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `autoWhen` referencing `object.motivering`
- **WHEN** it is evaluated after a save that stored a `motivering`
- **THEN** the reference MUST resolve to the stored value

#### Scenario: The previous state is empty after a create
@e2e exclude a server-side rule (autoWhen's previous state is null after a create) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `autoWhen` referencing `previous.status`
- **WHEN** it is evaluated after the object was created
- **THEN** the reference MUST resolve to null

#### Scenario: The transition key names the candidate
@e2e exclude a server-side rule (autoWhen's transition key names the candidate) with no screen of its own; asserted by PHPUnit
- **GIVEN** a candidate transition `beslissen` from `in-behandeling` to `besloten`
- **WHEN** its `autoWhen` is evaluated
- **THEN** `transition.action`, `transition.from` and `transition.to` MUST resolve to `beslissen`, `in-behandeling` and `besloten`

#### Scenario: An unevaluable rule does not move the object
@e2e exclude a server-side rule (an unevaluable autoWhen rule does not move the object) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored `autoWhen` that cannot be evaluated for the object at hand
- **WHEN** the object is saved
- **THEN** the transition MUST NOT fire

### Requirement: An ambiguous or shadowed automatic transition MUST NOT fire


When more than one transition whose `from` contains the current value has an `autoWhen` that holds,
OpenRegister SHALL fire none of them and SHALL log a warning naming every candidate. Declaration order
SHALL NOT be used to choose, because it is not preserved by every database Nextcloud supports.

A transition SHALL NOT fire automatically when an earlier-declared transition has the same `to` and a
`from` that also contains the current value. The save path identifies a transition by its from and to
values and takes the first match, so it would enforce the earlier transition's gates and run its
actions, not the automatic transition's. OpenRegister SHALL log a warning naming both transitions.

#### Scenario: Two rules that hold at once fire nothing
@e2e exclude a server-side rule (two automatic transitions that hold at once fire nothing) with no screen of its own; asserted by PHPUnit
- **GIVEN** two transitions from `ontvangen`, each with an `autoWhen` that holds
- **WHEN** an object in `ontvangen` is saved
- **THEN** neither transition MUST be applied
- **AND** one warning MUST name both transitions

#### Scenario: One rule that holds beside one that does not fires
@e2e exclude a server-side rule (one holding automatic transition beside one that does not fires) with no screen of its own; asserted by PHPUnit
- **GIVEN** two transitions from `ontvangen`, of which only one has an `autoWhen` that holds
- **WHEN** an object in `ontvangen` is saved
- **THEN** exactly that transition MUST be applied

#### Scenario: A shadowed automatic transition does not fire
@e2e exclude a server-side rule (a shadowed automatic transition does not fire) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition `toewijzen` from `ontvangen` to `in-behandeling` with an `autoWhen` that holds
- **AND** an earlier-declared transition `starten` from `ontvangen` to `in-behandeling`
- **WHEN** an object in `ontvangen` is saved
- **THEN** `toewijzen` MUST NOT fire
- **AND** a warning MUST name both transitions

### Requirement: An automatic transition acts as the caller whose write triggered it


A `sync` automatic transition SHALL act as the identity that made the triggering write. Its
`authorization` list, its object `update` permission, the `user` key of its `condition` and `autoWhen`,
its guard's user id and its audit row SHALL all see that identity.

An `async` automatic transition SHALL carry that identity into the queued move and act as it when
applied. When the identity no longer resolves to an account, or resolves to a disabled one, the queued
move SHALL NOT be applied and a warning SHALL be logged.

An automatic transition SHALL NEVER act as a system principal or run with elevated rights. When the
triggering write had no identity, such as a CLI command without a session, the automatic transition
SHALL act as no one, and any gate that requires an identity SHALL refuse it.

#### Scenario: A sync move is authorized as the saving user
@e2e exclude a server-side rule (a sync automatic transition is authorised as the saving user) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds and an `authorization` list naming group `behandelaars`
- **WHEN** a member of `behandelaars` saves the object
- **THEN** the transition MUST be applied and its audit row MUST name that user

#### Scenario: A queued move acts as the captured user
@e2e exclude a background job (a queued automatic transition acts as the captured user) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `async` automatic transition decided on a save by user `behandelaar-1`
- **WHEN** the queued move is applied
- **THEN** it MUST be authorized and audited as `behandelaar-1`

#### Scenario: A queued move for a disabled account is not applied
@e2e exclude a background job (a queued automatic transition for a disabled account is dropped) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `async` automatic transition decided on a save by a user who is disabled before the move is processed
- **WHEN** the queued move is processed
- **THEN** it MUST NOT be applied and a warning MUST be logged

#### Scenario: A session-less write gets no elevated automatic move
@e2e exclude a server-side rule (a session-less write gets no elevated automatic transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition with an `autoWhen` that holds and an `authorization` list
- **WHEN** the object is saved by a caller with no session
- **THEN** the automatic transition MUST be refused and MUST NOT be applied

### Requirement: An automatic transition MUST be recorded as automatic


The `ObjectTransitionedEvent` of an automatic transition SHALL say it was automatic; the event for a
manual transition SHALL say it was not. The flag SHALL be additive and default to not automatic, so
every existing listener and dispatcher is unaffected. A flow triggered by the transition SHALL see the
flag on its run context beside `action`, `from` and `to`.

The audit row of an automatic transition SHALL identify the move as automatic and name the transition,
while attributing it to the identity it acted as. An auditor SHALL be able to tell a move a user asked
for from a move a rule made on that user's write.

#### Scenario: The transition event carries the automatic flag
@e2e exclude a background listener (ObjectTransitionedEvent carries the automatic flag) with no screen of its own; asserted by PHPUnit
- **GIVEN** an automatic transition that is applied
- **WHEN** its `ObjectTransitionedEvent` is dispatched
- **THEN** the event MUST report that the transition was automatic
- **AND** the event for the same transition fired by name MUST report that it was not

#### Scenario: A flow sees the automatic flag
@e2e exclude a server-side rule (a flow run context carries the automatic flag) with no screen of its own; asserted by PHPUnit
- **GIVEN** a flow wired to the object state-change trigger
- **WHEN** an automatic transition fires it
- **THEN** the run context MUST carry the automatic flag

#### Scenario: The audit row marks the automatic move
@e2e exclude a server-side rule (an automatic transition's audit row names the transition and the user) with no screen of its own; asserted by PHPUnit
- **GIVEN** an automatic transition that is applied on a save by user `behandelaar-1`
- **WHEN** its audit row is read
- **THEN** the row MUST identify the move as automatic, name the transition, and name `behandelaar-1`

### Requirement: A malformed or unsupported automatic transition MUST be refused at schema-save time


At schema-save time OpenRegister SHALL validate every transition that declares `autoWhen` or
`executionMode`, and SHALL refuse the schema save, not merely warn, when any of these holds:

- `autoWhen` is not a non-empty JSONLogic rule object, or is a rule object the expression engine cannot
  validate: code `lifecycle-autowhen-malformed`. A scalar, including `true` and a string in the
  `@self.<field> == '<value>'` form an `actions[]` entry uses, SHALL be refused with this code, because
  a scalar evaluates as a truthy literal and would fire on every write from that state.
- `executionMode` is present and is not exactly `sync` or `async`: code
  `lifecycle-execution-mode-malformed`. Case variants SHALL be refused, not normalised.
- A transition declaring `autoWhen` also declares an `inputs` entry with `required: true`: code
  `lifecycle-autowhen-requires-input`, because an automatic move carries no payload and would be refused
  on every attempt.
- A graph-mode `graph` block carries `autoWhen`: code `lifecycle-autowhen-graph-unsupported`, stating
  that graph-mode automatic transitions are not supported while graph-mode moves are unenforced on the
  ordinary save path.

Each error SHALL name the schema and the offending transition. These errors SHALL refuse the save
exactly as `lifecycle-condition-malformed` does. Every other lifecycle error SHALL keep its existing
advisory treatment.

At runtime the evaluation SHALL NOT trust save-time validation: a stored `autoWhen` that is present but
not a non-empty rule object SHALL count as not holding and SHALL be logged at warning level.

Every test covering this requirement and the loop cap SHALL be proven to fail against a deliberately
broken guard before it is accepted.

#### Scenario: A scalar autoWhen is refused
@e2e exclude a server-side rule (schema save refuses a scalar autoWhen with lifecycle-autowhen-malformed) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `autoWhen: true`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with code `lifecycle-autowhen-malformed` naming the transition

#### Scenario: An action-dialect string is refused as autoWhen
- **GIVEN** a transition declaring `autoWhen: "@self.motivering != ''"`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with code `lifecycle-autowhen-malformed`
- **AND** the message MUST point the author at the JSONLogic rule-object form
- @e2e exclude covered by tests/Unit/Service/Lifecycle/LifecycleAutoWhenValidationTest.php::testAnActionDialectStringAutoWhenIsRefused (phpunit)

#### Scenario: An unknown operator is refused
@e2e exclude a server-side rule (schema save refuses an unknown autoWhen operator) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring an `autoWhen` rule object with an operator the expression engine does not know
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with code `lifecycle-autowhen-malformed`

#### Scenario: An unknown executionMode is refused
@e2e exclude a server-side rule (schema save refuses an unknown executionMode) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `executionMode: "background"`, and another declaring `executionMode: "SYNC"`
- **WHEN** the schema is saved
- **THEN** each MUST be refused with code `lifecycle-execution-mode-malformed`

#### Scenario: An automatic transition with a required input is refused
@e2e exclude a server-side rule (schema save refuses an automatic transition with a required input) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `autoWhen` and `inputs: [{ "field": "motivering", "required": true }]`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with code `lifecycle-autowhen-requires-input`

#### Scenario: autoWhen on a graph block is refused
@e2e exclude a server-side rule (schema save refuses autoWhen on a graph block) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation declaring a `graph` block that carries `autoWhen`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with code `lifecycle-autowhen-graph-unsupported`

#### Scenario: A well-formed declaration passes
@e2e exclude a server-side rule (schema save accepts a well-formed autoWhen) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `autoWhen: { "!!": { "var": "object.motivering" } }` and `executionMode: "async"`
- **WHEN** the schema is saved
- **THEN** no automatic-transition error MUST be returned and the annotation's other rules MUST be unaffected

#### Scenario: A malformed message stays advisory
@e2e exclude a server-side rule (schema save keeps a malformed message advisory) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring a valid `autoWhen` and a malformed `message`
- **WHEN** the schema is saved
- **THEN** the save MUST succeed with the existing `lifecycle-message-malformed` warning

#### Scenario: A stored malformed autoWhen does not fire
@e2e exclude a server-side rule (a stored malformed autoWhen does not fire and logs a warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored transition whose `autoWhen` is a scalar, written by a path that skipped validation
- **WHEN** an object in its `from` state is saved
- **THEN** the transition MUST NOT fire and a warning MUST be logged

#### Scenario: The validation and cap tests are proven to fail first
@e2e exclude a test-suite property (the autoWhen validation and cap tests fail first) with no screen of its own; asserted by PHPUnit
- **GIVEN** the PHPUnit tests for this requirement and for the loop cap
- **WHEN** the scalar refusal, the revisit rule and the ceiling are each deliberately removed
- **THEN** the test guarding each MUST fail for that reason before it is restored

### Requirement: A lifecycle transition MAY declare a declarative condition that gates it

@e2e exclude backend lifecycle listener — covered by PHPUnit

A transition declared in `x-openregister-lifecycle.transitions` MAY carry an
optional `condition`, whose value is a JSONLogic rule object, and an optional
`message`. A `message` SHALL be either a non-empty string or a per-locale map
(`{"nl": "…", "en": "…"}`, optionally carrying `defaultLocale`), which is the
same shape `x-openregister-notifications` already uses for its `subject` and
`message`. Per ADR-007 a map SHOULD declare at least `nl` and `en`.

When a matched transition declares a `condition`, OpenRegister SHALL evaluate it
on the `ObjectService::saveObject()` path before the write. When the condition
holds, the transition SHALL proceed exactly as it does without one. When the
condition does not hold, the save SHALL be refused with the structured error
code `lifecycle-condition-unmet`, the lifecycle field SHALL NOT be mutated, and
no object write SHALL occur.

The refusal SHALL carry the transition's `message` when one is declared. A
string `message` SHALL be used verbatim. A map `message` SHALL be resolved to
the caller's language as reported by `IL10N::getLanguageCode()`, falling back to
the map's `defaultLocale`, then to `en`, then to the first declared locale. The
language SHALL come from `IL10N` rather than from `Accept-Language` negotiation,
so the message follows the user's configured language. An author's `message` SHALL pass through
untouched and SHALL NOT be translated by the engine. When a transition declares
no `message`, the refusal SHALL carry the engine's own generic message naming
the transition action and the lifecycle field, and that message SHALL be
translated through the app's translation layer. The refusal SHALL NOT expose the
expression itself to the caller.

The gate SHALL be reached by BOTH transition routes, because both converge on
the same save path: the named-action route (`POST /api/objects/{id}/transition`)
and a direct edit of the lifecycle field through an ordinary object save. A
transition WITHOUT a `condition` key SHALL behave exactly as before; the key is
additive and never required.

#### Scenario: A condition that holds lets the transition through
@e2e exclude a server-side rule (a lifecycle transition condition that holds lets the save through) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition `beslissen` with `from: ["in-behandeling"], to: "besloten"` and `condition: { "!!": { "var": "object.motivering" } }`
- **AND** an object whose `motivering` is a non-empty string
- **WHEN** the object's lifecycle field is saved as `besloten`
- **THEN** the transition MUST be applied and no condition error MUST be raised

#### Scenario: A condition that does not hold refuses the save
@e2e exclude a server-side rule (an unmet transition condition refuses the save with lifecycle-condition-unmet) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same transition
- **AND** an object whose `motivering` is absent or empty
- **WHEN** the transition is attempted
- **THEN** the save MUST be refused with the structured error code `lifecycle-condition-unmet`
- **AND** the lifecycle field MUST retain its previous value
- **AND** no object write MUST occur

#### Scenario: The declared message is what the caller sees
@e2e exclude a server-side rule (a refused transition condition carries the declared message) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `message: "Een besluit vereist een motivering."` whose condition does not hold
- **WHEN** the transition is attempted
- **THEN** the refusal MUST carry that message verbatim
- **AND** the refusal MUST NOT contain the JSONLogic expression

#### Scenario: A per-locale message is resolved to the caller's language
@e2e exclude a server-side rule (a per-locale condition message resolves to the caller's language) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `message: { "nl": "Een besluit vereist een motivering.", "en": "A decision requires a motivation." }` whose condition does not hold
- **AND** a caller whose language is `nl`
- **WHEN** the transition is attempted
- **THEN** the refusal MUST carry the `nl` string verbatim
- **AND** the same refusal for a caller whose language is `de`, which the map does not declare, MUST fall back to `defaultLocale` when declared, otherwise to `en`, otherwise to the first declared locale

#### Scenario: A refused condition without a message still names the transition
@e2e exclude a server-side rule (a refused condition without a message names the transition and field) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring a `condition` and no `message` whose condition does not hold
- **WHEN** the transition is attempted
- **THEN** the refusal MUST carry code `lifecycle-condition-unmet` and the engine's generic message naming the transition action and the lifecycle field
- **AND** that generic message MUST be produced through the app's translation layer, not as an untranslated literal

#### Scenario: The named-action route is gated identically to a direct field edit
@e2e exclude an HTTP contract (POST /api/objects/{id}/transition answers 422 lifecycle-condition-unmet) with no screen of its own; the API check is Newman's job
- **GIVEN** a transition whose condition does not hold
- **WHEN** the transition is requested through `POST /api/objects/{id}/transition`
- **THEN** the request MUST be answered with HTTP 422 and the code `lifecycle-condition-unmet`
- **AND** the same attempt made by editing the lifecycle field through an ordinary object save MUST be refused with the same code

#### Scenario: A transition without a condition is unaffected
@e2e exclude a server-side rule (a transition without a condition skips condition evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring no `condition` key
- **WHEN** an otherwise valid transition is attempted
- **THEN** no condition MUST be evaluated and the transition MUST proceed

### Requirement: The condition data document exposes the object, its previous state, the caller and the transition

@e2e exclude backend lifecycle listener — covered by PHPUnit

A lifecycle condition SHALL be evaluated against a data document with exactly
four top-level keys:

- `object`: the object data as it would be written, including the new lifecycle
  field value;
- `previous`: the stored object data as it is before the write, including the
  old lifecycle field value;
- `user`: the acting caller, as `uid` (an empty string when there is no session
  user) and `groups` (the caller's Nextcloud group ids, an empty list when there
  is no session user);
- `transition`: the matched transition, as `action` (its declared name), `from`
  (the old lifecycle value) and `to` (the new lifecycle value).

The document SHALL NOT carry the flow engine's `json`, `binary`, `itemIndex`,
`itemCount`, `context` or `subject` keys: a schema author writing a lifecycle
rule is looking at an object, not at a flow item. A reference to a key that the
document does not carry SHALL resolve to null and therefore refuse the
transition, per the fail-closed rule below.

#### Scenario: A condition reads a field of the object being written
@e2e exclude a server-side rule (a transition condition reads a field of the object being written) with no screen of its own; asserted by PHPUnit
- **GIVEN** a condition `{ "!!": { "var": "object.motivering" } }`
- **WHEN** the transition is evaluated for an object carrying a non-empty `motivering`
- **THEN** the condition MUST hold

#### Scenario: A condition compares the new value against the previous one
@e2e exclude a server-side rule (a transition condition compares previous and new values) with no screen of its own; asserted by PHPUnit
- **GIVEN** a condition referencing `previous.bedrag` and `object.bedrag`
- **WHEN** the transition is evaluated
- **THEN** `previous.bedrag` MUST resolve to the stored value and `object.bedrag` to the value being written

#### Scenario: A condition reads the caller's group membership
@e2e exclude a server-side rule (a transition condition reads the caller's group membership) with no screen of its own; asserted by PHPUnit
- **GIVEN** a condition `{ "in": ["vergunningverleners", { "var": "user.groups" }] }`
- **AND** a caller belonging to that Nextcloud group
- **WHEN** the transition is evaluated
- **THEN** the condition MUST hold
- **AND** for a caller with no session, `user.uid` MUST be an empty string and `user.groups` MUST be an empty list

#### Scenario: A condition reads the matched transition
@e2e exclude a server-side rule (a transition condition reads the matched transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a condition referencing `transition.action`, `transition.from` and `transition.to`
- **WHEN** the transition `beslissen` moves `in-behandeling` to `besloten`
- **THEN** those keys MUST resolve to `beslissen`, `in-behandeling` and `besloten` respectively

#### Scenario: A flow-shaped reference does not resolve
@e2e exclude a server-side rule (a flow-shaped condition reference resolves to null and refuses) with no screen of its own; asserted by PHPUnit
- **GIVEN** a condition referencing `json.motivering`
- **WHEN** the transition is evaluated
- **THEN** the reference MUST resolve to null and the transition MUST be refused with `lifecycle-condition-unmet`

### Requirement: The condition is evaluated after the authorization gate and before the requires guard

@e2e exclude backend lifecycle listener — covered by PHPUnit

For a matched transition, OpenRegister SHALL evaluate the declarative gates in a
fixed order: the `authorization` list first, then the `condition`, then the
`requires` guard. A failure at any stage SHALL refuse the save immediately and
SHALL NOT evaluate any later stage.

The ordering is normative, not incidental. A `requires` guard is app code that
may read external state, write a log line or take a lock, so a caller whose
precondition is not met MUST be refused before any such side channel runs, for
the same reason `authorization` is already evaluated before `requires`.

#### Scenario: An unauthorized caller is refused before the condition runs
@e2e exclude a server-side rule (the authorization gate refuses before the transition condition runs) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring both a non-empty `authorization` list and a `condition`
- **AND** a caller who satisfies neither
- **WHEN** the transition is attempted
- **THEN** the refusal MUST carry code `lifecycle-transition-unauthorized`
- **AND** the condition MUST NOT be evaluated

#### Scenario: An unmet condition is refused before the guard is resolved
@e2e exclude a server-side rule (an unmet transition condition refuses before the guard is resolved) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring both a `condition` that does not hold and a `requires` guard tag
- **WHEN** the transition is attempted
- **THEN** the refusal MUST carry code `lifecycle-condition-unmet`
- **AND** the guard MUST NOT be resolved and its `check()` MUST NOT be invoked

#### Scenario: A met condition still runs the guard
@e2e exclude a server-side rule (a met transition condition still runs the guard) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring a `condition` that holds and a `requires` guard that denies
- **WHEN** the transition is attempted
- **THEN** the refusal MUST carry code `lifecycle-guard-denied` with the guard's message

### Requirement: A malformed condition MUST be refused at schema-save time and MUST never fail open at runtime

@e2e exclude backend lifecycle listener — covered by PHPUnit

An expression that cannot be evaluated is treated as FALSE by OpenRegister's
expression engine. For a blocking condition, that turns an author's typo into a
permanent, silent, unexplained refusal of that transition, with no error raised
anywhere and nothing in the schema to look at. The engine MUST therefore refuse
such an expression at the moment it is authored.

At schema-save time, when a transition declares a `condition`, OpenRegister
SHALL validate it and SHALL return the structured error `lifecycle-condition-malformed`
when it is not a well-formed expression, naming the offending transition. A
transition-level `condition` SHALL be a JSONLogic rule object; a scalar,
including a string in the `@self.<field> == '<value>'` form that a transition's
`actions[]` entries use, SHALL be refused with the same code, because such a
string would evaluate as a truthy literal and silently authorize every
transition it was meant to gate. When a
transition declares a `message` that is neither a non-empty string nor a
per-locale map carrying at least one locale key with a non-empty string value,
OpenRegister SHALL return `lifecycle-message-malformed`; a `defaultLocale` that
names a locale the map does not declare SHALL be refused with the same code.
Every malformed `message` shape SHALL return that one code, so an author has a
single canonical error to look up, exactly as the notification dialect returns
one code for a broken body template. Both errors SHALL be
collected and returned alongside the annotation's other validation errors rather
than thrown, and SHALL cause the schema save to be refused, exactly as every
other lifecycle annotation error does.

At runtime the evaluation SHALL be fail-closed: an expression that cannot be
evaluated SHALL refuse the transition with `lifecycle-condition-unmet` and SHALL
NOT allow it. Save-time validation is what keeps that runtime rule from ever
firing on a stored schema; it is not a substitute for it.

Every test covering this requirement SHALL be proven to fail against a
deliberately broken condition before it is accepted. A test that asserts only
the passing case is green whether or not the engine refuses malformed
expressions, and therefore proves nothing about this requirement.

#### Scenario: A malformed condition is refused when the schema is saved
@e2e exclude a server-side rule (schema save refuses a malformed transition condition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring a `condition` that is not a well-formed expression, such as an unknown operator
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with an error carrying code `lifecycle-condition-malformed` and naming the transition
- **AND** the malformed expression MUST NOT be stored

#### Scenario: A well-formed condition passes save-time validation
@e2e exclude a server-side rule (schema save accepts a well-formed transition condition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `condition: { "!!": { "var": "object.motivering" } }`
- **WHEN** the schema is saved
- **THEN** no condition error MUST be returned
- **AND** the annotation's other validation rules MUST be unaffected

#### Scenario: An action-dialect condition string on a transition is refused
- **GIVEN** a transition declaring `condition: "@self.settlementMode == 'reimbursable'"`, the string form used by an action envelope one level deeper
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with `lifecycle-condition-malformed` naming the transition
- **AND** the message MUST point the author at the JSONLogic rule-object form
- **AND** the `condition` an entry of `actions[]` declares MUST keep its existing string dialect and its existing behaviour, unchanged
- @e2e exclude schema-save refusal asserted in unit tests, no screen of its own; asserted by phpunit:Db\SchemaMapperLifecycleConditionTest::testAnActionDialectStringOnATransitionIsRefusedButStaysValidOnAnAction

#### Scenario: A malformed message is refused at schema-save time
@e2e exclude a server-side rule (schema save refuses a malformed condition message) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring a `message` that is a number, an empty string, an empty map, a map whose only values are empty strings, or a map whose `defaultLocale` names an undeclared locale
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with an error carrying code `lifecycle-message-malformed`

#### Scenario: Both message shapes pass save-time validation
@e2e exclude a server-side rule (schema save accepts both condition message shapes) with no screen of its own; asserted by PHPUnit
- **GIVEN** one transition declaring `message: "Een besluit vereist een motivering."` and another declaring `message: { "nl": "…", "en": "…" }`
- **WHEN** the schema is saved
- **THEN** neither MUST produce a `lifecycle-message-malformed` error

#### Scenario: A condition that cannot be evaluated at runtime refuses the transition
@e2e exclude a server-side rule (a condition that cannot be evaluated at runtime refuses the transition) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored transition whose condition cannot be evaluated for the object at hand
- **WHEN** the transition is attempted
- **THEN** the save MUST be refused with `lifecycle-condition-unmet`
- **AND** the transition MUST NOT be applied

#### Scenario: The malformed-condition test is proven to fail before it is accepted
@e2e exclude a test-suite property (the malformed-condition test fails first) with no screen of its own; asserted by PHPUnit
- **GIVEN** the PHPUnit test asserting that a malformed condition is refused at schema-save time
- **WHEN** the validation of the `condition` key is deliberately removed
- **THEN** that test MUST fail
- **AND** the same MUST hold for the runtime fail-closed test when the refusal is deliberately inverted

### Requirement: A condition on a graph-mode lifecycle MUST be refused, not partially enforced

@e2e exclude backend lifecycle listener — covered by PHPUnit

A graph-mode lifecycle declares a `graph` block and no `transitions` map, so
there is no per-transition object on which to declare a `condition`. The only
available shape is a `condition` (and `message`) on the `graph` block itself,
applying to every move the graph derives.

That shape SHALL NOT be enforced in this change, and OpenRegister SHALL refuse
it: when an annotation declares a `graph` block carrying a `condition`, the
schema save SHALL be refused with the structured error code
`lifecycle-condition-graph-unsupported`, naming the schema and stating that
graph-mode conditions are not yet enforced.

The refusal is the requirement, and the reason is enforcement coverage. A
graph-mode move is validated only inside `TransitionEngine`, which derives the
candidate set and rejects anything outside it. On the ordinary save path there
is no graph enforcement at all: `LifecycleValidationListener` reads
`transitions`, finds it empty for a graph-mode annotation, and returns without
validating anything. A condition accepted on the `graph` block could therefore
only ever hold on the named-action route and would be silently absent when the
same lifecycle field is written directly. A gate that holds on one route and not
the other is worse than no gate, because the author believes the state is
unreachable. OpenRegister already takes this posture for a declared action that
resolves to no handler: it fails loudly rather than skipping silently.

This requirement SHALL be replaced by the enforcing behaviour once graph-mode
moves are validated on the ordinary save path. Until then the refusal keeps the
gap visible to the author who would otherwise depend on it.

#### Scenario: A condition on a graph block is refused at schema-save time
@e2e exclude a server-side rule (schema save refuses a condition on a graph block) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation declaring a `graph` block that carries a `condition`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with code `lifecycle-condition-graph-unsupported`
- **AND** the message MUST state that graph-mode conditions are not yet enforced

#### Scenario: A graph-mode annotation without a condition is unaffected
@e2e exclude a server-side rule (a graph-mode annotation without a condition validates as before) with no screen of its own; asserted by PHPUnit
- **GIVEN** an annotation declaring a `graph` block and no `condition`
- **WHEN** the schema is saved
- **THEN** it MUST validate exactly as it does today, with no new error

#### Scenario: A static transition condition is unaffected by graph-mode refusal
@e2e exclude a server-side rule (a static transition condition is unaffected by the graph-mode refusal) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema declaring both a non-empty `transitions` map with a `condition` and a `graph` block with no `condition`
- **WHEN** the schema is saved
- **THEN** no `lifecycle-condition-graph-unsupported` error MUST be raised
- **AND** the static transition's condition MUST be validated and enforced as specified above

### Requirement: A named transition MUST be judged by its own declaration, not by a same-pair twin

@e2e exclude backend lifecycle listener — covered by PHPUnit

When a caller performs a transition by name through `TransitionEngine`, the
lifecycle listeners MUST gate and act on THAT transition: its `authorization`,
`condition`, `requires` and `actions`. This holds even when an earlier declared
transition shares the same `from` and `to` values. `TransitionEngine` SHALL
declare the action on a shared, request-scoped context for the duration of its
save and SHALL release it afterwards, including when the save fails. A declared
action SHALL be honoured only when it genuinely moves the old value to the new
one; it MUST NEVER make an otherwise undeclared move legal. A direct edit of
the lifecycle field, which names no action, SHALL keep resolving to the first
declared transition matching the values.

#### Scenario: A named action is gated by its own condition
@e2e exclude a server-side rule (a named action is gated by its own condition, not a same-pair twin) with no screen of its own; asserted by PHPUnit
- **GIVEN** transitions `openen` and `beslissen`, both from `in-behandeling` to `besloten`, declared in that order, where only `beslissen` declares a condition
- **WHEN** `beslissen` is performed by name and its condition does not hold
- **THEN** the save MUST be refused with `lifecycle-condition-unmet` naming `beslissen`

#### Scenario: A direct edit keeps first-match resolution
@e2e exclude a server-side rule (a direct lifecycle edit keeps first-match transition resolution) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same two transitions
- **WHEN** the lifecycle field is edited directly from `in-behandeling` to `besloten`
- **THEN** the edit MUST be resolved as `openen` and pass

#### Scenario: A declared action cannot legalise a move
@e2e exclude a server-side rule (a declared action cannot legalise a lifecycle move) with no screen of its own; asserted by PHPUnit
- **GIVEN** a declared action whose `to` differs from the attempted new value
- **WHEN** the change is resolved
- **THEN** the declaration MUST be ignored and resolution MUST fall back to matching by value

#### Scenario: The declaration does not outlive the save
@e2e exclude a server-side rule (TransitionEngine clears the declared action when it throws) with no screen of its own; asserted by PHPUnit
- **GIVEN** a named transition whose save throws
- **WHEN** the exception leaves `TransitionEngine`
- **THEN** no action MUST remain declared for that object

### Requirement: Bulk delete MUST batch-resolve object scopes with a single cross-table lookup

`ObjectService::deleteObjects()` SHALL resolve the entity (and thereby the
register/schema scope) of every permission-filtered UUID with ONE batched
cross-magic-table lookup (soft-deleted rows included) before deleting, and SHALL
pass each pre-resolved entity together with its concrete Register and Schema
entities into the delete handler so no per-object cross-table re-scan runs.

Identifiers the uuid-based batch lookup cannot resolve (numeric ids, slugs, URIs,
rows deleted concurrently) SHALL fall back to the legacy per-uuid resolution and
delete-handler call, preserving prior behaviour including per-pair cache
invalidation and skip-on-error semantics. Referential-integrity enforcement
(RESTRICT, CASCADE, SET_NULL, SET_DEFAULT) remains per object.

#### Scenario: Batch-resolved UUIDs skip the per-object lookup
@e2e exclude a PHP service call (deleteObjects() batch-resolves UUIDs with one cross-table lookup) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bulk delete of N objects whose UUIDs all resolve in the batched lookup
- **WHEN** `deleteObjects()` runs
- **THEN** exactly one cross-magic-table lookup is issued for all N UUIDs
- **AND** the delete handler receives each pre-resolved entity with concrete
  register/schema entities and performs no additional lookup for it
- **AND** each distinct (register, schema) pair is materialised as entities at most once

#### Scenario: Batch misses keep the legacy pipeline
@e2e exclude a PHP service call (deleteObjects() sends batch misses through the legacy pipeline) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bulk delete where one identifier is a slug the uuid-based batch cannot match
- **WHEN** `deleteObjects()` runs
- **THEN** that identifier is resolved and deleted through the unchanged legacy
  per-uuid path
- **AND** a RESTRICT block on any object skips only that object and the bulk
  operation continues

### Requirement: Legacy cascade deletion MUST batch each level's targets

`DeleteObject::cascadeDeleteObjects()` SHALL collect all ids referenced by
`cascade: true` schema properties first, resolve them with ONE batched
cross-table lookup, and soft-delete the resolved targets with one
`UPDATE ... WHERE uuid IN (...)` statement per magic table (per-row deletion
metadata bound via a parameterised CASE expression) and ONE multi-row audit
INSERT — instead of feeding each id through the full per-object delete pipeline.

Per-object semantics SHALL be preserved: an object-updating event is dispatched
per target before the write (a hook stopping propagation skips that target; a
hook modifying the payload routes that target through the full-row save), an
object-updated event is dispatched per target after the write, caches are
invalidated per object, and cascade children remain sub-deletions that never
cascade further. Unresolved ids and total batch-write failures fall back to the
legacy per-id pipeline. Soft delete remains the only cascade disposition.

#### Scenario: Cascade children are soft-deleted with batched statements
@e2e exclude a server-side rule (legacy cascade deletion soft-deletes each level's children in batched statements) with no screen of its own; asserted by PHPUnit
- **GIVEN** a root object whose schema has a `cascade: true` array property
  referencing M children stored in one magic table
- **WHEN** the root object is deleted
- **THEN** the children are resolved with one batched lookup and soft-deleted with
  one UPDATE statement carrying per-child deletion metadata
- **AND** M per-object updating and updated events are dispatched
- **AND** M audit rows are persisted with one multi-row INSERT

#### Scenario: Hook rejection skips only the rejected child
@e2e exclude a server-side rule (a hook rejection in a batched cascade skips only that child) with no screen of its own; asserted by PHPUnit
- **GIVEN** a cascade where a pre-update hook stops propagation for one child
- **WHEN** the batched soft delete runs
- **THEN** that child is not soft-deleted and receives no updated event
- **AND** the remaining children are soft-deleted normally

#### Scenario: Batch failure falls back to the per-id pipeline
@e2e exclude a server-side rule (a failed cascade batch falls back to the per-id delete pipeline) with no screen of its own; asserted by PHPUnit
- **GIVEN** the batched soft-delete write fails entirely
- **WHEN** the cascade continues
- **THEN** every collected id is retried through the legacy per-id delete pipeline

### Requirement: Relation detection MUST only record genuine references in @self.relations

A string value MUST be recorded in `@self.relations` ONLY when it is a genuine reference to another object, as the save/import pipeline scans each string property.
A string value qualifies as a genuine reference when EITHER of the following holds: (a) the value
matches a reference pattern — a canonical UUID (8-4-4-4-12 hex), a prefixed-UUID (e.g. `id-<uuid>`,
`ref-<uuid>`), or a value accepted by URL validation; OR (b) the schema property that holds the value
explicitly declares it a reference — i.e. the property has `type: object`, a `format` of `uuid`,
`uri`, or `url`, or carries a `$ref` / `inversedBy` declaration. Schema-declared detection is
authoritative and MUST take precedence over pattern matching.

The pipeline MUST NOT record a string as a relation purely because it is long and contains a hyphen
or underscore. Ordinary scalar values — dates, enum/code values, and business identifiers — that do
not match a reference pattern and are not held by a schema-declared reference property MUST NOT be
recorded in `@self.relations`. This rule MUST be applied identically wherever relation scanning
occurs in the save/import pipeline, so behavior cannot diverge between the single-save, bulk, and
cascade code paths.

This requirement governs only the derived `@self.relations` map. It does NOT change which schema
properties exist, the save pipeline ordering, aggregation, lifecycle transitions, or notification
declarations.

#### Scenario: Canonical UUID value is recorded as a relation
@e2e exclude a server-side rule (relation detection records a canonical UUID value in @self.relations) with no screen of its own; asserted by PHPUnit
- **WHEN** an object property holds the string `00000000-0000-0000-0000-000000000000`
- **THEN** the pipeline MUST record that property path in `@self.relations` with the UUID value

#### Scenario: Prefixed-UUID value is recorded as a relation
@e2e exclude a server-side rule (relation detection records a prefixed UUID value) with no screen of its own; asserted by PHPUnit
- **WHEN** an object property holds the string `id-00000000-0000-0000-0000-000000000000`
- **THEN** the pipeline MUST record that property path in `@self.relations`

#### Scenario: URL value is recorded as a relation
@e2e exclude a server-side rule (relation detection records an object URL value) with no screen of its own; asserted by PHPUnit
- **WHEN** an object property holds the string `https://example.com/api/objects/00000000-0000-0000-0000-000000000000`
- **THEN** the pipeline MUST record that property path in `@self.relations`

#### Scenario: Schema-declared reference property records its value even without a UUID pattern
@e2e exclude a server-side rule (relation detection records a schema-declared reference property) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property declared with `type: object` (or `format: uuid`/`uri`/`url`, or a `$ref`/`inversedBy`)
- **WHEN** an object holds a string value for that property
- **THEN** the pipeline MUST record that property path in `@self.relations`

#### Scenario: Date scalar is NOT recorded as a relation
@e2e exclude a server-side rule (relation detection ignores a date scalar) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property NOT declared as a reference
- **WHEN** the property holds the string `2026-05-20`
- **THEN** the pipeline MUST NOT record that property path in `@self.relations`

#### Scenario: Enum/code value is NOT recorded as a relation
@e2e exclude a server-side rule (relation detection ignores an enum code value) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property NOT declared as a reference
- **WHEN** the property holds the string `bank_transfer`
- **THEN** the pipeline MUST NOT record that property path in `@self.relations`

#### Scenario: Business identifier is NOT recorded as a relation
@e2e exclude a server-side rule (relation detection ignores a hyphenated business identifier) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property NOT declared as a reference
- **WHEN** the property holds a hyphenated business identifier such as `DEMO-F-2026-04-02` or `demo-administration`
- **THEN** the pipeline MUST NOT record that property path in `@self.relations`

#### Scenario: Detection rule is consistent across single, bulk, and cascade paths
@e2e exclude a server-side rule (relation detection is identical on single, bulk and cascade paths) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same object payload saved through the single-object path, the bulk path, and the relation-cascade path
- **WHEN** relation scanning runs in each path
- **THEN** every path MUST produce the same `@self.relations` set for that payload

### Requirement: A magic table missing metadata columns heals itself on first use (REQ-MTH-001)

When a request first uses an existing magic table, OpenRegister SHALL check
that the table carries every metadata column (`_archived`, `_frozen`,
`_status` and the rest of the declared list) and SHALL add the ones it lacks
before the table is queried. The check SHALL NOT depend on an app upgrade or
a repair step having run. After the first use the answer SHALL come from a
per-process memo, and across requests from the distributed cache under a key
that changes when the metadata column list changes, so a complete table costs
no schema query per request. Two requests adding the same column at once
SHALL both succeed.

#### Scenario: a list of a table without `_archived` succeeds
@e2e exclude a database migration rule (a magic table missing _archived heals its metadata columns on first list) with no screen of its own; asserted by PHPUnit

- **GIVEN** a magic table that has every metadata column except `_archived`, `_frozen` and `_status`
- **WHEN** a user lists the objects of its schema
- **THEN** the three columns are added to the table
- **AND** the list answers with the table's objects instead of an SQL error

#### Scenario: a complete table is not inspected on every request

- **GIVEN** a table that was found complete
- **WHEN** it is used again in the same process, or in another request within the cache lifetime
- **THEN** no information_schema query is made for it
- @e2e exclude {query counts are not observable from a browser; covered by unit tests}

#### Scenario: two requests add the same column

- **GIVEN** two requests that both find `_archived` missing
- **WHEN** both try to add it
- **THEN** neither fails and no warning is logged
- @e2e exclude {a race cannot be staged from a browser; covered by unit tests}

### Requirement: A table that cannot be healed degrades quietly (REQ-MTH-002)

When a missing metadata column cannot be added, OpenRegister SHALL log one
warning naming the table and the remedy, SHALL NOT log it again on every
request while the table stays degraded, and SHALL leave the missing column
out of the archive and draft predicates for that table. A table without
`_archived` holds no archived row, so the default list SHALL show all its
rows and the archived-only lens SHALL show none.

#### Scenario: no permission to alter
@e2e exclude a database migration rule (a table that cannot be altered logs one warning and degrades) with no screen of its own; asserted by PHPUnit

- **GIVEN** a table without `_archived` and a database user that may not alter it
- **WHEN** its objects are listed three times
- **THEN** one warning is logged
- **AND** each list answers with the table's rows

### Requirement: Reconcile reports and repairs missing metadata columns (REQ-MTH-003)

`occ openregister:tables:reconcile` SHALL report every physical magic table
that lacks metadata columns, including tables whose schema no register lists,
and with `--apply` SHALL add them, without maintenance mode. `--register`
SHALL limit both passes to that register's tables. A metadata column SHALL be
reported once, not again by the property pass.

#### Scenario: an orphaned table is reported and repaired

- **GIVEN** a magic table lacking `_archived` whose schema no register lists
- **WHEN** an administrator runs the command without `--apply`
- **THEN** the output names the table and `_archived` and the exit code is 0
- **AND** with `--apply` the column is added and the summary counts the table as repaired
- @e2e exclude {occ command; covered by unit tests}

### Requirement: The upgrade step and reconcile share the healer (REQ-MTH-004)

The `AddObjectStateColumns` repair step, the reconcile command and the request
path SHALL decide which columns a table lacks, and add them, through the same
helper, so the three cannot disagree. The repair step SHALL walk every physical
magic table and SHALL NOT abort the upgrade when one table cannot be altered.

#### Scenario: the upgrade step heals an orphaned table

- **GIVEN** a magic table lacking `_archived` whose schema no register lists
- **WHEN** the app is upgraded
- **THEN** the repair step adds the column
- @e2e exclude {repair step runs on upgrade; covered by unit tests}

### Requirement: A transition input MAY say how its value is asked for

A declared or provider-published transition input MAY carry a `label` (the
words beside the field) and `options` (a list of `{value, label}` to pick
from). The available-actions response SHALL carry both through on that input,
in every lifecycle mode, so a provider can publish the choices that hold for
the record at hand.

An option without a non-empty text or integer `value` SHALL be dropped. An
option without a `label` SHALL be labelled by its value. An input that declares
neither key SHALL be published as `{field, required}` exactly as before.

Both keys are presentation only. They MUST NOT change which keys the transition
accepts, and the posted value SHALL be validated by whoever writes it.

#### Scenario: A provider publishes the choices for this record
@e2e exclude an HTTP contract (GET available actions publishes a provider input's label and options) with no screen of its own; the API check is Newman's job
- **GIVEN** a provider that answers an action whose input declares `label` and two `options`
- **WHEN** the available-actions endpoint is called
- **THEN** that input MUST carry the `label` and both options as `{value, label}`

#### Scenario: Malformed options are dropped
@e2e exclude an HTTP contract (GET available actions drops malformed input options) with no screen of its own; the API check is Newman's job
- **GIVEN** an input whose `options` include an entry without a value
- **WHEN** the available-actions endpoint is called
- **THEN** that entry MUST NOT be published
- **AND** an option without a label MUST be labelled by its value

#### Scenario: An input declaring neither key is unchanged
@e2e exclude an HTTP contract (GET available actions publishes an input without label or options as field and required) with no screen of its own; the API check is Newman's job
- **GIVEN** an input declaring only `field` and `required`
- **WHEN** the available-actions endpoint is called
- **THEN** that input MUST be published as `{field, required}` with no other key

### Requirement: A bulk save applies property authorization per row

Each row of a bulk save SHALL be decided by the same property authorization as a single save: a row writing a value
the caller may not write SHALL be refused, naming the properties; on an update, a stored property the row omits and
the caller may not read or update SHALL be carried forward. Unchanged values SHALL pass.

#### Scenario: A bulk row writes a protected property
@e2e exclude a server-side rule (a bulk save refuses a row writing a protected property) with no screen of its own; asserted by PHPUnit
- **GIVEN** `restricted` is writable only by group `service`, and a member of `staff` may update the object
- **WHEN** the staff member bulk-saves a row setting `restricted: false`
- **THEN** the row is refused into `invalid`, naming `restricted`, and is not written

#### Scenario: A bulk row omits a protected property
@e2e exclude a server-side rule (a bulk save keeps a protected property a row omits) with no screen of its own; asserted by PHPUnit
- **WHEN** the staff member bulk-saves the row without `restricted`
- **THEN** the stored `restricted` is kept

### Requirement: The mixed-schema bulk route checks every schema its rows name

`/api/bulk/{register}/0/save` SHALL refuse the batch with 403 when a row names a schema the caller may not manage,
or a schema that cannot be resolved.

#### Scenario: A row names a schema the caller may not manage
@e2e exclude a server-side rule (the mixed-schema bulk route answers 403 for a schema the caller may not manage) with no screen of its own; asserted by PHPUnit
- **WHEN** a non-admin posts a mixed-schema batch whose row names schema `document` without a manage rule for them
- **THEN** the answer is 403 naming `document` and nothing is saved

### Requirement: A system operation may stamp a readOnly property

On update, a changed value of a `readOnly: true` property SHALL be refused, except inside a `SystemOperationContext`.
`immutable: true` SHALL be enforced inside a `SystemOperationContext` too.

#### Scenario: A client update to a readOnly property is refused
@e2e exclude a server-side rule (a client update to a readOnly property is refused) with no screen of its own; asserted by PHPUnit
- **GIVEN** a case whose `paymentState` is `readOnly: true` and stored as null
- **WHEN** a user updates the case with `paymentState: "paid"`
- **THEN** the update is refused with a validation error naming `paymentState`

#### Scenario: A system operation stamps it
@e2e exclude a PHP service call (SystemOperationContext::run() may stamp a readOnly property) with no screen of its own; asserted by PHPUnit
- **WHEN** the same update runs inside `SystemOperationContext::run()`
- **THEN** the update is not refused

### Requirement: An engine may stamp the readOnly fields it owns

An OpenRegister engine that is the only author of a `readOnly: true` field (the merge engine's merge status,
golden record and provenance) SHALL be able to write that field on the object it is processing while the
write runs as the acting user. Only the named fields of the named object SHALL skip the readOnly comparison;
RBAC, multitenancy, `immutable` and every other readOnly field of the same write SHALL still be enforced.
The exemption SHALL be entered from PHP code only, never from request data.

#### Scenario: A merge stamps a readOnly merge status
@e2e exclude a server-side rule (the merge engine may stamp its readOnly merge status) with no screen of its own; asserted by PHPUnit
- **GIVEN** a case schema whose merge `statusField` `mergeState` is `readOnly: true`
- **WHEN** a user who may update both cases merges one into the other
- **THEN** the losing case is stored with the merged status and the survivor with the survivor status, and the merge is not refused

#### Scenario: Another readOnly field in the same write is still refused
@e2e exclude a server-side rule (an engine write changing another readOnly field is refused) with no screen of its own; asserted by PHPUnit
- **WHEN** the same engine write also changes a different `readOnly: true` field
- **THEN** the write is refused with a validation error naming that field

#### Scenario: A client cannot stamp the field
@e2e exclude a server-side rule (a client update to the engine-owned mergeState is refused) with no screen of its own; asserted by PHPUnit
- **WHEN** a user updates the case with a new `mergeState` outside a merge
- **THEN** the update is refused with a validation error naming `mergeState`

### Requirement: Every write path evaluates the declared rules (REQ-REO-004)

Rule evaluation SHALL happen in the save pipeline, so that object create,
object update, object patch, import, a flow node write and a bulk job
write all reach it. The system SHALL carry a test enumerating the write
paths and asserting that each one reaches the evaluator, so that a write
path added later without an entry fails.

#### Scenario: an imported object is subject to the same rules
@e2e exclude a server-side rule (an import row is refused by the declared state field rules) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose state `closed` requires `outcome`
- **WHEN** an import creates an object in state `closed` without `outcome`
- **THEN** the import records that row as refused, naming `outcome`
- **AND** the object is not created

#### Scenario: a new write path without an entry fails the test
@e2e exclude a test-suite property (the write-path enumeration test names a path that bypasses the save pipeline) with no screen of its own; asserted by PHPUnit

- **GIVEN** the enumerated write paths and their assertions
- **WHEN** a write path is added that bypasses the save pipeline
- **THEN** the enumeration test fails and names the path

### Requirement: A property's allowed values may follow another property (REQ-REO-005)

A property MAY declare that its allowed values follow from the value of
another property of the same object, administered as a table of pairs
rather than as one rule per pair. Schema save SHALL refuse a table naming
a property the schema does not declare or a value the controlling property
cannot take. On object save a value outside the pairs allowed by the
controlling value SHALL be refused with 422, naming both properties.

#### Scenario: a dependent value outside the table is refused
@e2e exclude a server-side rule (a dependent allowed-value table refuses a value outside it) with no screen of its own; asserted by PHPUnit

- **GIVEN** `resultaat` whose allowed values follow `zaaktype`, and a table pairing `bezwaar` with `gegrond` and `ongegrond`
- **WHEN** an object with `zaaktype: bezwaar` is saved with `resultaat: verleend`
- **THEN** the save fails with 422 naming `resultaat` and `zaaktype`

#### Scenario: a table naming an unknown property is refused at schema save
@e2e exclude a server-side rule (schema save refuses a dependent-value table naming an unknown property) with no screen of its own; asserted by PHPUnit

- **GIVEN** a table whose controlling property is not declared by the schema
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming the missing property

### Requirement: A property default may be an expression (REQ-REO-006)

A property's default MAY be a JSON-AST expression instead of a literal,
evaluated on create in the same evaluator as a declared calculation. An
expression that cannot be evaluated SHALL refuse the create and name the
property, never fall back to an empty value.

#### Scenario: a default is derived on create
@e2e exclude a server-side rule (an expression default derives uiterlijkeDatum on create) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property `uiterlijkeDatum` whose default adds six weeks to `ontvangstdatum`
- **WHEN** an object is created with `ontvangstdatum` set and no `uiterlijkeDatum`
- **THEN** `uiterlijkeDatum` is six weeks later

#### Scenario: an unevaluable default refuses the create
@e2e exclude a server-side rule (an unevaluable expression default refuses the create) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same property and a create without `ontvangstdatum`
- **WHEN** the object is created
- **THEN** the create fails and the message names `uiterlijkeDatum`

### Requirement: Schema configuration MUST accept and persist the object-slug keys

`Schema::validateConfigurationArray()` MUST accept `objectSlugField` as a string
configuration key, with the same rules as `objectNameField` (a string, `null`, or an
empty string that is stored as `null`). It MUST accept `objectSlugSuffix` as a boolean
configuration key, with the same rules as the other boolean keys (`true`, `false` or
`null`). Both keys MUST survive a schema save through the API and a configuration
import, because both paths go through `Schema::setConfiguration()`. An invalid value
for either key MUST drop only that key and keep the rest of the configuration, per the
per-key isolation that already applies to every configuration key. Both keys are
optional, and an absent `objectSlugSuffix` MUST behave as `false`.

#### Scenario: Schema save keeps objectSlugField and objectSlugSuffix
@e2e exclude a server-side rule (a schema save stores objectSlugField and objectSlugSuffix) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema save payload whose `configuration` holds `objectSlugField: "title"` and `objectSlugSuffix: true`
- **WHEN** the schema is saved through the schemas API
- **THEN** the stored configuration MUST contain `objectSlugField: "title"` and `objectSlugSuffix: true`
- **AND** a subsequent GET of the schema MUST return both keys

#### Scenario: Configuration import keeps objectSlugField
@e2e exclude a server-side rule (a configuration import keeps objectSlugField) with no screen of its own; asserted by PHPUnit
- **GIVEN** a configuration file whose schema declares `configuration.objectSlugField: "title"`
- **WHEN** the configuration is imported
- **THEN** the imported schema MUST carry `objectSlugField: "title"`

#### Scenario: An invalid objectSlugSuffix drops only that key
@e2e exclude a server-side rule (a schema save drops an invalid objectSlugSuffix) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema save payload with `objectSlugField: "title"` and `objectSlugSuffix: "yes"`
- **WHEN** the schema is saved
- **THEN** `objectSlugSuffix` MUST be dropped
- **AND** `objectSlugField` and every other configuration key MUST be kept

#### Scenario: An empty objectSlugField switches slugs off
@e2e exclude a server-side rule (a schema save stores an empty objectSlugField as null) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema save payload with `objectSlugField: ""`
- **WHEN** the schema is saved
- **THEN** the stored `objectSlugField` MUST be `null`

### Requirement: An object slug MUST come only from the configured slug field and MUST NOT be written into the object data

For a schema with `objectSlugField`, the slug candidate of an object MUST be the value
at that field path, converted by the single slugify routine
(`MetadataHydrationHandler::createSlug()`: lower case, spaces and underscores to
hyphens, characters other than `a-z`, `0-9` and `-` removed, repeated hyphens
collapsed, leading and trailing hyphens trimmed). When the field is absent or empty the
candidate MUST be `null` and the object MUST get no slug. There MUST be no fallback to
`name`, `title`, `label` or the schema title. The reserved value `@schema.name` is the
one other source a schema MAY choose (Robert Zondervan, 2026-10-26: a choice, not a
fallback): the candidate is then `<schema slug>-<object name>`, the object name being
the value of the schema's `objectNameField`, slugified on its own; a schema without a
slug contributes its slugified title. Without an `objectNameField`, without a name value,
with a name that slugifies to nothing (only punctuation or non-Latin letters) or without
a schema slug and title the candidate MUST be `null`; the schema part alone is never a
slug. Any candidate is cut to the width of the slug column without a trailing hyphen. The save pipeline MUST NOT add a `slug` key to the object
data. The slug is entity metadata only, so it never appears in `@self.relations` and
never causes a magic-mapper "Discarding … slug" warning.

#### Scenario: Slug derived from the configured field
@e2e exclude a server-side rule (the object slug is derived from the configured slug field) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and no object holding slug `hello-world` in its register and schema
- **WHEN** an object with `title: "Hello World"` is created
- **THEN** the object's `@self.slug` MUST be `hello-world`

#### Scenario: The schema-name source builds the slug from schema slug and object name
@e2e exclude a server-side rule (the schema-name slug source prefixes the schema slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with slug `convenanten`, `objectSlugField: "@schema.name"` and `objectNameField: "title"`
- **WHEN** an object with `title: "Hello World"` is created
- **THEN** the object's `@self.slug` MUST be `convenanten-hello-world`
- **AND** an object without a `title` value MUST get no slug
- **AND** an object whose `title` is `"!!!"` MUST get no slug, not `convenanten`

#### Scenario: Empty source field gives no slug
@e2e exclude a server-side rule (an empty slug source field gives no slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"`
- **WHEN** an object without a `title` value is created
- **THEN** the object's `@self.slug` MUST be `null`
- **AND** no fallback field or schema title MUST be used

#### Scenario: The slug is not stored as object data
@e2e exclude a server-side rule (the object slug is not stored in the object data) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` that does not declare a `slug` property
- **WHEN** an object with `title: "Hello World"` is created and then updated
- **THEN** the object data MUST NOT contain a `slug` key
- **AND** `@self.relations` MUST NOT contain a `slug` entry
- **AND** no "Discarding … slug" warning MUST be logged

### Requirement: Object slugs MUST be unique within a register and schema, and a colliding slug MUST NOT be written

For a schema with `objectSlugField`, a slug MUST be held by at most one live
(not soft-deleted) object within the same register and schema, as far as the save
pipeline can enforce it. Before a slug is written, the pipeline MUST check whether
another live object in that register and schema holds it. The check MUST exclude the
object being saved, and MUST ignore the caller's RBAC and multitenancy scope, because
uniqueness does not depend on who saves. When `objectSlugSuffix` is not `true` and the
slug is taken, the object MUST be saved without a slug, the save MUST succeed, and a
warning MUST be logged that names the register, the schema, the slug, the uuid of the
object saved without it and the uuid of the object holding it. The same slug MAY exist
in a different schema or a different register. A soft-deleted object MUST NOT hold its
slug for this check. The same rules MUST apply when a soft-deleted object is restored,
when an object is moved or migrated to another register or schema (its slug is checked
against the target's live holders), and when a configuration's seed data creates an
object: a slug another live object holds by then MUST NOT be written, so the object is
restored, moved (or seeded) without a slug, or with the suffixed slug when
`objectSlugSuffix` is `true`, and the collision warning MUST be logged. A seed object's
client slug is its explicit `slug` only; its title MUST NOT be used as one, so a seed
without a `slug` gets the slug of the schema's configured source, as through the API.

#### Scenario: Second object with the same source value is saved without a slug
@e2e exclude a server-side rule (a colliding slug is not written and the save succeeds) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and `objectSlugSuffix` absent
- **AND** object A with `title: "Hello World"` holds slug `hello-world`
- **WHEN** object B with `title: "Hello World"` is created in the same register and schema
- **THEN** the save of B MUST succeed
- **AND** B's `@self.slug` MUST be `null`
- **AND** A's `@self.slug` MUST still be `hello-world`
- **AND** one warning MUST be logged naming the register, the schema, slug `hello-world`, B's uuid and A's uuid

#### Scenario: The same slug in another schema is not a collision
@e2e exclude a server-side rule (the same slug in another schema is not a collision) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `hello-world` in register R and schema S1
- **WHEN** an object with `title: "Hello World"` is created in register R and schema S2, which also sets `objectSlugField: "title"`
- **THEN** the new object's `@self.slug` MUST be `hello-world`
- **AND** no collision warning MUST be logged

#### Scenario: A soft-deleted holder does not block the slug
@e2e exclude a server-side rule (a soft-deleted holder does not block a slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holding slug `hello-world` has been soft-deleted
- **WHEN** object B with `title: "Hello World"` is created in the same register and schema
- **THEN** B's `@self.slug` MUST be `hello-world`

#### Scenario: Restoring an object whose slug was handed on
@e2e exclude a server-side rule (a restored object whose slug was handed on comes back without it) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A held slug `hello-world` and was soft-deleted
- **AND** object B with `title: "Hello World"` was then saved and took `hello-world`
- **WHEN** A is restored
- **THEN** A MUST be live again without a slug (with `hello-world-<YYYYMMDDHHMMSS>` when `objectSlugSuffix` is `true`)
- **AND** B MUST still hold `hello-world`, as the only live holder
- **AND** one warning MUST be logged naming the register, the schema, the slug, A's uuid and B's uuid

### Requirement: `objectSlugSuffix` MUST append a UTC date-time suffix to a colliding slug

The pipeline MUST write `<slug>-<YYYYMMDDHHMMSS>` (UTC, time of the save) instead of
the slug candidate when the schema sets `objectSlugSuffix: true` and the candidate is
held by another live object in the same register and schema. When that value is also
taken, the object MUST be saved without a slug and the collision warning MUST be
logged. A candidate that does not collide MUST be written without a suffix. The base
slug MUST be truncated so the suffixed value fits the 255-character slug column.
Without `objectSlugSuffix: true` no suffix is ever appended, so slugs are reproducible.

#### Scenario: Suffix on collision
@e2e exclude a server-side rule (objectSlugSuffix appends a UTC date-time to a colliding slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and `objectSlugSuffix: true`
- **AND** object A holds slug `hello-world`
- **WHEN** object B with `title: "Hello World"` is created at the UTC time 2026-01-02 03:04:05
- **THEN** B's `@self.slug` MUST be `hello-world-20260102030405`

#### Scenario: No suffix without a collision
@e2e exclude a server-side rule (objectSlugSuffix adds no suffix without a collision) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and `objectSlugSuffix: true`
- **AND** no object holds slug `hello-world`
- **WHEN** an object with `title: "Hello World"` is created
- **THEN** its `@self.slug` MUST be `hello-world`

#### Scenario: Default off gives reproducible slugs
@e2e exclude a server-side rule (slugs are reproducible with objectSlugSuffix off) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and no `objectSlugSuffix` key
- **WHEN** an object with `title: "Hello World"` is created and no other object holds `hello-world`
- **THEN** its `@self.slug` MUST be exactly `hello-world`, with no suffix

### Requirement: An object slug once set MUST NOT be changed by a later save

A save MUST keep the slug of an object that already holds a non-empty slug, for a
schema with `objectSlugField`, whatever the payload contains: a changed source field, a
different client-supplied slug, or a payload without any slug. Only an object without a
slug gets one at save time. A set slug never changes afterwards, also not when
`objectSlugField` is switched: the switch applies to objects that have no slug yet, and
the backfill command has no rewrite mode (Robert Zondervan, 2026-10-23).

#### Scenario: Renaming the source field keeps the slug
@e2e exclude a server-side rule (renaming the slug source field keeps a set slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and object A holding slug `hello-world`
- **WHEN** A is updated with `title: "Hello World Renamed"`
- **THEN** A's `@self.slug` MUST still be `hello-world`

#### Scenario: Updating another field keeps the slug
@e2e exclude a server-side rule (updating another field keeps a set slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holding slug `hello-world`
- **WHEN** A is updated with a change to a field other than the slug field
- **THEN** A's `@self.slug` MUST still be `hello-world`

#### Scenario: An object without a slug gets one at its next save
@e2e exclude a server-side rule (an object without a slug gets one at its next save) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and object A whose `@self.slug` is `null` while its `title` is `"Hello World"`
- **AND** no live object in the register and schema holds `hello-world`
- **WHEN** A is saved
- **THEN** A's `@self.slug` MUST be `hello-world`

### Requirement: A slug freed by deleting its holder MUST go to the next object that saves without a slug

An object that was left without a slug MUST receive it on its next save once the
object holding that slug is deleted (soft or hard), through the ordinary
"only an object without a slug gets one" rule. The delete itself MUST NOT change any
other object.

#### Scenario: The waiting object takes the freed slug on its next save
@e2e exclude a server-side rule (a freed slug goes to the next object that saves without one) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `hello-world` and object B with `title: "Hello World"` was saved without a slug
- **WHEN** A is deleted
- **AND** B is saved again
- **THEN** B's `@self.slug` MUST be `hello-world`

#### Scenario: The delete itself changes no other object
@e2e exclude a server-side rule (deleting a slug holder changes no other object) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `hello-world` and object B was saved without a slug
- **WHEN** A is deleted
- **THEN** B's `@self.slug` MUST still be `null` until B is saved

### Requirement: A client-supplied slug MUST follow the same uniqueness and freeze rules

A slug a client sends in `@self.slug` or as top-level `slug` MUST stay accepted, so
integrations that set their own slugs keep working. For a schema with
`objectSlugField`, such a slug MUST take the place of the generated candidate and MUST
pass the same rules: it is written only when the object has no slug yet, it is subject
to the uniqueness check and to `objectSlugSuffix`, and a collision leaves the object
without a slug and logs the collision warning. A client-supplied slug that differs from
an existing frozen slug MUST be ignored and logged as a warning; the save MUST NOT fail.
The value MUST be normalised exactly like a generated slug (lower case, spaces and `_` become `-`, every other character outside `a-z0-9` and `-` is dropped without transliteration, at most 255 characters), so `Hello` and `hello` are one slug and `Zaak_2026-0042` is stored as `zaak-2026-0042`; a client slug that normalises to nothing MUST be treated as not sent and the slug then comes from `objectSlugField`. A frozen object MUST compare the normalised client slug with its stored slug, so re-sending the same slug in another case or format is not logged as ignored. Single and bulk save MUST compare slugs case-insensitively, so a collation that matches `Hello` to a stored `hello` cannot let both be written.

#### Scenario: A client slug that differs only in case collides in a bulk save
@e2e exclude a server-side rule (a client slug differing only in case collides in a bulk save) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and object A holding `hello`
- **WHEN** a bulk save contains a new object with `@self.slug: "Hello"`
- **THEN** the new object MUST be saved without a slug and the collision warning MUST name A

#### Scenario: A free client slug is accepted on a new object
@e2e exclude a server-side rule (a free client slug is accepted on a new object) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and no object holding `my-own-slug`
- **WHEN** an object is created with `@self.slug: "my-own-slug"` and `title: "Hello World"`
- **THEN** its `@self.slug` MUST be `my-own-slug`

#### Scenario: A colliding client slug is not written
@e2e exclude a server-side rule (a colliding client slug is not written) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `my-own-slug`
- **WHEN** object B is created in the same register and schema with `@self.slug: "my-own-slug"`
- **THEN** the save of B MUST succeed with `@self.slug` `null`
- **AND** the collision warning MUST name both uuids

#### Scenario: A client slug cannot overwrite a frozen slug
@e2e exclude a server-side rule (a client slug cannot overwrite a frozen slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `hello-world`
- **WHEN** A is updated with `@self.slug: "something-else"`
- **THEN** A's `@self.slug` MUST still be `hello-world`
- **AND** a warning MUST be logged that the client slug was ignored because the slug is frozen

### Requirement: Bulk save MUST apply the same slug rules as a single save

`SaveObjects` MUST produce, for the same input and the same existing data, the same
slugs as a sequence of single saves in batch order. Concretely: the candidate comes
only from `objectSlugField` or a client-supplied slug; uniqueness is checked against
live objects in the register and schema and against slugs assigned earlier in the same
batch; a collision leaves the object without a slug and logs the collision warning, or
applies `objectSlugSuffix`; and a bulk update of an object that already holds a slug
keeps it. The existence check MUST be batched per register and schema, not run once per
object (ADR-009).

#### Scenario: Two objects with the same title in one batch
@e2e exclude a server-side rule (a bulk save gives the slug to the first of two same-titled objects) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and no object holding `bulk-item`
- **WHEN** a bulk save creates two objects with `title: "Bulk Item"`
- **THEN** the first object in batch order MUST get slug `bulk-item`
- **AND** the second MUST be saved without a slug
- **AND** one collision warning MUST name both uuids

#### Scenario: Bulk create against an existing holder
@e2e exclude a server-side rule (a bulk create against an existing slug holder saves without a slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `bulk-item`
- **WHEN** a bulk save creates an object with `title: "Bulk Item"` in the same register and schema
- **THEN** the new object MUST be saved without a slug
- **AND** A MUST keep `bulk-item`

#### Scenario: Bulk update keeps a frozen slug
@e2e exclude a server-side rule (a bulk update keeps a frozen slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A holds slug `bulk-item`
- **WHEN** a bulk save updates A with `title: "Renamed Item"`
- **THEN** A's `@self.slug` MUST still be `bulk-item`

### Requirement: A slug lookup that matches more than one object in a register and schema MUST be refused as ambiguous

A lookup by identifier within one register and schema MUST match the object's numeric
id, uuid, slug or uri. When it matches more than one live row
(`MagicMapper::findInRegisterSchemaTable()`) and no single row is matched by its id or
uuid, it MUST throw `MultipleObjectsReturnedException` and MUST NOT return either
object. Before throwing, it MUST log a warning naming the register, the schema,
the identifier and the uuids of the matching rows. The answer to such a lookup MUST be
HTTP 409 with a JSON body that says the identifier is ambiguous, on every route that
resolves an object identifier through `ObjectService::find()` or `findSilent()`
(show, update, patch, destroy, canDelete, lock, unlock, move, the presence routes,
downloadFiles, referencedBy, geoFeatures, referenceOptions and the other `{id}` routes
of `ObjectsController`, the relations route of `RelationsController` and the object
history route `…/{id}/audit-trails` of `AuditTrailController`), each keeping its other
error codes. The body MUST NOT list the matching uuids. The history route MUST look the
object up within the register and schema of the route, deleted objects included, so an
identifier of this register and schema never answers with another schema's history; only
when the register or schema itself no longer resolves does it fall back to the cross-table
lookup. The uses and used sub-routes MUST answer the same 409 instead of an empty list.
The files listing `…/{id}/files` MUST list the files of the object its read check resolved
within the register and schema, never of a cross-table lookup of the raw identifier; a
slug held by two objects answers 404 there, the answer that route gives every refused read
(file-actions REQ-OFOA-002), and it MUST NOT list either object's files.

#### Scenario: The history route is scoped to the register and schema
@e2e exclude an HTTP contract (GET .../{slug}/audit-trails is scoped to the register and schema) with no screen of its own; the API check is Newman's job
- **GIVEN** object A with slug `hello-world` in register 28 / schema 68 and an older object with slug `hello-world` in schema 63
- **WHEN** `GET /api/objects/28/68/hello-world/audit-trails` is requested by an administrator
- **THEN** the response MUST list A's history only
- **AND** `GET /api/objects/28/68/dubbel/audit-trails`, where two objects of 28/68 hold `dubbel`, MUST be HTTP 409 with `"error": "ambiguous-identifier"`

#### Scenario: The files and relations of a slug are those of this schema's object
@e2e exclude an HTTP contract (GET .../{slug}/files lists the files of this schema's object) with no screen of its own; the API check is Newman's job
- **GIVEN** object A with slug `hello-world` in register 28 / schema 68 holding one file, and objects D and E of 28/68 both holding slug `dubbel`
- **WHEN** `GET /api/objects/28/68/hello-world/files` is requested by a reader of A
- **THEN** the response MUST list A's file
- **AND** `GET /api/objects/28/68/dubbel/uses` and `…/dubbel/used` MUST be HTTP 409 with `"error": "ambiguous-identifier"`
- **AND** `GET /api/objects/28/68/dubbel/files` MUST be HTTP 404 and list no file

An exact match on the object's numeric `_id` or `_uuid` MUST win over a slug match: a
slug that equals another object's id (`2024`) or uuid does not make that object
unreachable. Only a canonical non-negative integer (digits only, no leading zero, such as `2024`)
is an object id; `007`, `7.0`, `1e3` and `7 ` are never read as an id, so they can only
match a slug, uuid or uri. Only when no single row is matched by its id or uuid,
because several rows hold the slug, is the identifier ambiguous. The lookup reads at
most 50 rows, rows matched by id or uuid first and the rest in id order, and a result cut
by that limit stays ambiguous.

#### Scenario: Pre-existing duplicate slug answers 409
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{slug} answers 409 for a duplicate slug) with no screen of its own; the API check is Newman's job
- **GIVEN** objects A and B in the same register and schema both hold slug `hello-world` from before this change
- **WHEN** `GET /api/objects/{register}/{schema}/hello-world` is requested
- **THEN** the response MUST be HTTP 409 with a JSON body naming the identifier as ambiguous
- **AND** neither object MUST be returned
- **AND** one warning MUST be logged naming the register, the schema, `hello-world` and the uuids of A and B

#### Scenario: A numeric slug does not mask the object with that id
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{id} with a numeric slug returns the object with that id) with no screen of its own; the API check is Newman's job
- **GIVEN** object A holds slug `2024` and object B has numeric id 2024
- **WHEN** `GET /api/objects/{register}/{schema}/2024` is requested
- **THEN** the response MUST be HTTP 200 with object B

#### Scenario: A uuid-shaped slug does not mask the object with that uuid
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{uuid} with a uuid-shaped slug returns the object with that uuid) with no screen of its own; the API check is Newman's job
- **GIVEN** object A holds a slug equal to the uuid of object B
- **WHEN** `GET /api/objects/{register}/{schema}/<that uuid>` is requested
- **THEN** the response MUST be HTTP 200 with object B

#### Scenario: A zero-padded number is a slug, not an id
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/007 treats a zero-padded number as a slug) with no screen of its own; the API check is Newman's job
- **GIVEN** object A holds slug `007` and object B has numeric id 7
- **WHEN** `GET /api/objects/{register}/{schema}/007` is requested
- **THEN** the response MUST be HTTP 200 with object A
- **AND** `GET .../7` MUST return object B

#### Scenario: Several slug holders stay ambiguous, also beyond the row limit
@e2e exclude an HTTP contract (every identifier route answers 409 for a slug with several holders) with no screen of its own; the API check is Newman's job
- **GIVEN** 60 objects hold slug `hello-world` and none has that id or uuid
- **WHEN** the slug is requested on any route that resolves an identifier, such as `GET .../hello-world/files/download` or `POST .../hello-world/move`
- **THEN** the response MUST be HTTP 409 and MUST NOT name any uuid

#### Scenario: A unique slug still resolves
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{slug} resolves a unique slug) with no screen of its own; the API check is Newman's job
- **GIVEN** only object A holds slug `hello-world` in its register and schema
- **WHEN** `GET /api/objects/{register}/{schema}/hello-world` is requested
- **THEN** the response MUST be HTTP 200 with object A

### Requirement: `occ openregister:backfill-slugs` MUST fill missing slugs idempotently and MUST NOT silently change duplicates

OpenRegister MUST provide `occ openregister:backfill-slugs <register> <schema>`, where
each argument accepts an id, uuid or slug. The command MUST refuse, with a non-zero exit
code and a message, a schema without `objectSlugField`. It MUST give a slug to every
live object that has none, oldest object first (by `_created`, then `_id`), applying
the same candidate, uniqueness and suffix rules as a save. It MUST NOT change an object
that already holds a slug, also not after `objectSlugField` was switched: the command
has no option that rewrites set slugs (Robert Zondervan, 2026-10-23). It MUST report
every slug that more than one live object holds before the run, as a log warning and a
console line naming the slug and the uuids, and MUST leave those duplicates unchanged.
With `--dry-run` it MUST report what it would change without writing. The command MUST
be idempotent: a second run changes nothing. It writes the slug column directly, in
transactions of at most 500 rows, and each write applies only when the row still has no
slug (a row a save gave a slug meanwhile is skipped and logged). It does not bump the
object version, does not write a per-object audit-trail entry and does not dispatch
object events. Instead, every run that is not a dry run and changes at least one slug
MUST write one audit-trail entry (`slug.backfill.fill`, on the register and schema)
that lists the objects whose slug it set as uuid, old slug (null) and new slug. The
entry lists at most the first 1,000 changes and carries the total (`changesTotal`) and
`truncated`; the full list of a larger run MUST be written to the log. The entry is
hash-chained and cannot be redacted afterwards, so it MUST copy nothing but uuid, old
slug and new slug. A run that changes nothing, and a dry run, MUST NOT write an entry
(the console summary still reports it). When the entry cannot be inserted, the run logs
an error line with the changes instead, and the slugs already written stay.

#### Scenario: The backfill fills only empty slugs
@e2e exclude an occ command (openregister:backfill-slugs fills only empty slugs) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` holding object A with slug `a-title` and object B without a slug and `title: "B Title"`
- **WHEN** `occ openregister:backfill-slugs <register> <schema>` runs
- **THEN** B's slug MUST be `b-title`
- **AND** A's slug MUST still be `a-title`

#### Scenario: Second run changes nothing
@e2e exclude an occ command (a second openregister:backfill-slugs run assigns nothing) with no screen of its own; asserted by PHPUnit
- **GIVEN** the backfill has run once on a register and schema
- **WHEN** it runs again
- **THEN** it MUST report zero assigned objects

#### Scenario: Existing duplicates are logged, not changed
@e2e exclude an occ command (openregister:backfill-slugs logs existing duplicates without changing them) with no screen of its own; asserted by PHPUnit
- **GIVEN** objects A and B in the same register and schema both hold slug `hello-world`
- **WHEN** the backfill runs
- **THEN** both MUST still hold `hello-world`
- **AND** the output and the log MUST name `hello-world` with the uuids of A and B

#### Scenario: A switched slug field leaves set slugs alone
@e2e exclude an occ command (openregister:backfill-slugs leaves set slugs alone after the slug field changes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `objectSlugField` was switched from `kenmerk` to `title`
- **AND** object A with `kenmerk: "K-1"`, `title: "Hello World"` and slug `k-1`, and object B with `title: "Second"` and no slug
- **WHEN** `occ openregister:backfill-slugs <register> <schema>` runs
- **THEN** A's slug MUST still be `k-1`
- **AND** B's slug MUST be `second`
- **AND** the command MUST NOT offer an option that rewrites A's slug

#### Scenario: A run leaves one audit-trail entry
@e2e exclude an occ command (an openregister:backfill-slugs run leaves one audit-trail entry) with no screen of its own; asserted by PHPUnit
- **GIVEN** a run that gives objects A and B their first slug
- **WHEN** the run finishes
- **THEN** exactly one audit-trail entry MUST exist for it, listing A and B with old and new slug
- **AND** no object's version MUST have changed
- **AND** a `--dry-run` MUST write no entry

#### Scenario: A large run keeps the entry bounded
@e2e exclude an occ command (a large openregister:backfill-slugs run truncates its audit-trail entry at 1000 changes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a run that assigns 2,500 slugs
- **WHEN** the run finishes
- **THEN** the audit-trail entry MUST list 1,000 changes, carry `changesTotal` 2500 and `truncated` true
- **AND** the full list MUST be in the log, in parts of at most 1,000

#### Scenario: A run that changes nothing writes no audit-trail entry
@e2e exclude an occ command (an openregister:backfill-slugs run that changes nothing writes no audit-trail entry) with no screen of its own; asserted by PHPUnit
- **GIVEN** a run in which every object without a slug wants a slug that is taken
- **WHEN** the run finishes
- **THEN** no audit-trail entry MUST be written

#### Scenario: Dry run writes nothing
@e2e exclude an occ command (openregister:backfill-slugs --dry-run writes nothing) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object without a slug in a schema with `objectSlugField`
- **WHEN** the backfill runs with `--dry-run`
- **THEN** the output MUST list the slug it would assign
- **AND** the object MUST still have no slug

#### Scenario: A schema without objectSlugField is refused
@e2e exclude an occ command (openregister:backfill-slugs refuses a schema without objectSlugField) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without `objectSlugField`
- **WHEN** the backfill runs for it
- **THEN** the command MUST exit non-zero with a message naming the missing configuration
- **AND** no object MUST be changed

### Requirement: The schema editor MUST let an administrator configure the slug field and the suffix

The schema editor's configuration tab MUST offer an "Object slug field" dropdown whose
options are the schema's properties, next to the existing object name, description,
image and summary field dropdowns. It MUST also offer a switch for `objectSlugSuffix`
that is disabled while no slug field is chosen. Both values MUST round-trip through a
save of the schema. Clearing the dropdown MUST store `objectSlugField` as `null`. Every
new user-visible string MUST be wrapped for translation and present in the translation
catalogue of the app that renders it.

#### Scenario: Choosing a slug field persists it
@e2e exclude no screen exists yet for the schema editor's Object slug field dropdown; the stored configuration is asserted by PHPUnit
- **GIVEN** a schema with properties `title` and `kenmerk`
- **WHEN** an administrator picks `kenmerk` in "Object slug field" and saves the schema
- **THEN** the stored configuration MUST contain `objectSlugField: "kenmerk"`
- **AND** reopening the editor MUST show `kenmerk` selected

#### Scenario: The suffix switch needs a slug field
- **GIVEN** a schema without `objectSlugField`
- **WHEN** the configuration tab is opened
- **THEN** the `objectSlugSuffix` switch MUST be disabled

### Requirement: The object-slug rules MUST be backwards compatible

The new rules are opt-in through `objectSlugField`, and the change MUST preserve the
following behaviour. Each item MUST have its own automated test.

- BC1: a schema without `objectSlugField` behaves as before. No slug is generated, and
  no uniqueness check, freeze or slug warning applies. A client-supplied slug is stored
  as before.
- BC2: existing slugs are left as they are, including duplicates and `-<timestamp>`
  variants. There is no migration, no unique index on the slug column, and no write on
  upgrade.
- BC3: lookups by uuid and by numeric id behave as before.
- BC4: the new configuration keys are optional. A schema or export without them behaves
  as before.
- BC5: a client-supplied `@self.slug` or `slug` stays accepted.
- BC6: bulk and single save give the same result for the same input.

#### Scenario: BC1 — a schema without objectSlugField stays slugless
@e2e exclude a server-side rule (a schema without objectSlugField stays slugless) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without `objectSlugField`
- **WHEN** two objects with `title: "Hello World"` are created and one is renamed
- **THEN** both MUST have `@self.slug` `null`
- **AND** no slug collision or freeze warning MUST be logged

#### Scenario: BC1 — a client slug on a schema without objectSlugField is stored as before
@e2e exclude a server-side rule (a client slug on a schema without objectSlugField is stored as before) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without `objectSlugField` and object A created with `@self.slug: "first"`
- **WHEN** A is updated with `@self.slug: "second"`
- **THEN** A's `@self.slug` MUST be `second`, as before this change

#### Scenario: BC2 — existing duplicate and timestamp slugs survive a save
@e2e exclude a server-side rule (existing duplicate and timestamp slugs survive a save) with no screen of its own; asserted by PHPUnit
- **GIVEN** objects A and B both holding slug `hello-world` and object C holding `hello-world-renamed-1700000000`, all saved before this change
- **WHEN** each of A, B and C is saved again without other changes
- **THEN** A and B MUST still hold `hello-world` and C MUST still hold `hello-world-renamed-1700000000`

#### Scenario: BC3 — uuid and numeric id lookups are unchanged
@e2e exclude an HTTP contract (uuid and numeric id lookups return the object with 200) with no screen of its own; the API check is Newman's job
- **GIVEN** objects A and B both holding slug `hello-world`
- **WHEN** A is requested by its uuid and B by its numeric id
- **THEN** each request MUST return that object with HTTP 200

#### Scenario: BC4 — a schema export without the new keys imports unchanged
@e2e exclude a server-side rule (a schema export without the slug keys imports unchanged) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema export whose configuration has `objectNameField` but neither `objectSlugField` nor `objectSlugSuffix`
- **WHEN** it is imported
- **THEN** the imported configuration MUST equal the exported one
- **AND** objects saved in it MUST behave as before this change

#### Scenario: BC5 — integrations can still send a slug
@e2e exclude a server-side rule (an integration's top-level slug becomes @self.slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectSlugField: "title"` and no object holding `integration-slug`
- **WHEN** an integration creates an object with top-level `slug: "integration-slug"`
- **THEN** its `@self.slug` MUST be `integration-slug`

#### Scenario: BC6 — bulk and single give the same slugs
@e2e exclude a server-side rule (bulk and single saves give the same slugs) with no screen of its own; asserted by PHPUnit
- **GIVEN** two identical, empty registers with the same schema setting `objectSlugField: "title"`
- **WHEN** the same three objects, two of them titled `"Same"`, are saved one by one in the first and in one bulk save in the second
- **THEN** the resulting slug of each object MUST be the same in both registers

### Requirement: Whether a bulk write fires the save events is configured per schema

The system SHALL read a `fireEventsOnBulkWrites` boolean from the schema's
`configuration`, then from the register's `configuration`, then from the app
config value `fire_events_on_bulk_writes` (`true` or `false`). The first
explicit value SHALL decide. When none is set, the events SHALL fire for a
schema that declares `x-openregister-lifecycle` and SHALL NOT fire for any
other schema. A schema SHALL keep `fireEventsOnBulkWrites` through a save of
its configuration.

#### Scenario: a schema without a lifecycle keeps today's bulk behaviour

- **GIVEN** a schema with no `fireEventsOnBulkWrites`, no lifecycle, and nothing set on its register or the instance
- **WHEN** a caller bulk-saves rows to it
- **THEN** no pre-save event is dispatched and every permitted row is written
- @e2e exclude {server-side policy with no screen; covered by `BulkWriteEventsTest::testASchemaWithoutTheSettingFiresNothing`}

#### Scenario: a lifecycle schema fires the events without a setting

- **GIVEN** a schema that declares `x-openregister-lifecycle` and no `fireEventsOnBulkWrites` anywhere
- **WHEN** the policy is asked whether a bulk write to it fires the events
- **THEN** the answer is yes
- @e2e exclude {server-side policy with no screen; covered by `BulkWriteEventsTest::testALifecycleSchemaFiresByDefault`}

#### Scenario: the schema value beats the register and the instance

- **GIVEN** the instance value `true`, the register value `true`, and the schema value `false`
- **WHEN** the policy is asked for that schema
- **THEN** the answer is no
- @e2e exclude {server-side policy with no screen; covered by `BulkWriteEventsTest::testTheSchemaValueWins` and its register and instance siblings}

#### Scenario: the setting survives a schema save
@e2e exclude a server-side rule (a schema save keeps configuration.fireEventsOnBulkWrites) with no screen of its own; asserted by PHPUnit

- **WHEN** a schema is saved with `configuration.fireEventsOnBulkWrites: true`
- **THEN** reading the schema back returns `fireEventsOnBulkWrites: true`

### Requirement: A bulk write with events on runs each row's pre-save event and refuses only the stopped row

When the events are on for a row's schema, `SaveObjects::saveObjects()` SHALL
dispatch `ObjectCreatingEvent` for a row that creates and `ObjectUpdatingEvent`
for a row that updates, with the stored object as the old object. The event
SHALL run after the row's permission, property and validation checks and
before anything is written. A stopped event SHALL refuse that row into
`invalid` with the hook's message and the row's position, and the other rows
SHALL be written. Data a hook sets on the object or through
`setModifiedData()` SHALL be written. After the write, each row SHALL
dispatch its created or updated event, unless a `SystemOperationContext` is
active. This covers every caller of `saveObjects()`: `POST
/api/bulk/{register}/{schema}/save`, the CSV and Excel import, the import
preview and the flow `ObjectWriteNode`.

#### Scenario: a guard refuses one row of a bulk update

- **GIVEN** a schema with `fireEventsOnBulkWrites: true` and a listener that stops `ObjectUpdatingEvent` when the new status is `in-deliberation`
- **WHEN** a caller bulk-saves two stored objects, one moving to `in-deliberation` and one moving to `closed`
- **THEN** the first is in `invalid` with the listener's message and its position, and only the second is written
- @e2e exclude {needs an app guard listener; covered by `BulkWriteEventsTest::testAStoppedUpdateRefusesOnlyThatRow`, which fails on development}

#### Scenario: a hook fills in a value on a bulk create

- **GIVEN** the events on and a listener on `ObjectCreatingEvent` that sets `number` through `setModifiedData()`
- **WHEN** a caller bulk-creates a row without `number`
- **THEN** the written row carries the listener's `number`, and the created event follows the write
- @e2e exclude {needs a test listener; covered by `BulkWriteEventsTest::testACreatingHookValueIsWritten`}

#### Scenario: events off writes as before
@e2e exclude an HTTP contract (a bulk write with events off dispatches no pre-save event) with no screen of its own; the API check is Newman's job

- **GIVEN** a schema with `fireEventsOnBulkWrites: false` and the same stopping listener
- **WHEN** the caller sends the same batch
- **THEN** both rows are written and no pre-save event is dispatched

### Requirement: A bulk row is screened against the register and schema it is written to

When the caller of `SaveObjects::saveObjects()` names a register, every row
SHALL be screened against that register, whatever its `@self.register` says,
because the writer stores the row in that register's table. The same SHALL
hold for a schema the caller names. `@self.register` and `@self.schema` SHALL
decide only when the caller names none (mixed-schema mode). The create or
update decision, the permission, appendOnly and draft checks, and the
bulk-write events setting SHALL all use the register and schema the row is
written to.

#### Scenario: a row names another register for a stored object

- **GIVEN** a stored object in register 3, a route naming register 3, and a guard on its update
- **WHEN** a bulk row for that object carries `@self.register: 9`
- **THEN** the row is screened as an update in register 3, the guard refuses it, and nothing is written
- @e2e exclude {needs an app guard listener; covered by `BulkWriteEventsTest::testARowNamingAnotherRegisterIsScreenedAgainstTheRoute` and `testAnotherRegistersSettingDoesNotDecide`}

#### Scenario: a row names its own schema in a call that names another
@e2e exclude a server-side rule (a bulk row naming another schema is screened against the schema it is written to) with no screen of its own; asserted by PHPUnit

- **GIVEN** a call naming schema 7, and a caller who may not create in schema 7
- **WHEN** a row carries `@self.schema: 8`
- **THEN** the row is refused for schema 7, the schema it would be written to

### Requirement: A refused create over a taken identifier is judged as an update

When a creating hook refuses a create, the caller did not ask to fail on a
taken identifier, and the identifier names a live stored row, the system
SHALL write it as an update of that row through `ObjectUpdatingEvent`, so
the update guards decide. When the identifier is free, names a soft-deleted
row, or the caller asked to fail, the system SHALL throw the creating refusal
and write nothing. Data a refusing hook set SHALL NOT be written.

#### Scenario: a client re-posts an existing object in a later state

- **GIVEN** a stored object in `open`, and a creating hook that refuses any state but the initial one
- **WHEN** a create with the same identifier and status `archived` is written
- **THEN** it is written as an update: the events are `ObjectCreatingEvent`, `ObjectUpdatingEvent` and `ObjectUpdatedEvent`, with the stored `open` object as the old one
- @e2e exclude {needs a concurrent or repeated writer; covered by `MagicMapperInsertRaceGuardTest::testARefusedCreateOverATakenIdentifierIsJudgedAsAnUpdate`}

#### Scenario: a refused create of a free identifier

- **WHEN** the same create targets an identifier that is not stored
- **THEN** it is refused with the creating hook's message and nothing is written
- @e2e exclude {covered by `MagicMapperInsertRaceGuardTest::testARefusedCreateOfAFreeIdentifierStaysRefused` and `testARefusedClaimStaysRefused`}

#### Scenario: a refused create over a soft-deleted object

- **GIVEN** a soft-deleted object and a creating hook that refuses the create
- **WHEN** a create with the same identifier is written
- **THEN** it is refused with the creating hook's message, the object stays deleted, and nothing is written
- @e2e exclude {covered by `MagicMapperInsertRaceGuardTest::testARefusedCreateOverASoftDeletedRowStaysRefused`}

#### Scenario: the row is deleted between the check and the update

- **GIVEN** a live stored object when a refused create checks it, which is soft-deleted before the update is written
- **WHEN** the update path reads the row again
- **THEN** the creating refusal is thrown and nothing is written
- @e2e exclude {needs a concurrent delete; covered by `MagicMapperInsertRaceGuardTest::testARefusedCreateIsNotWrittenWhenItsRowIsDeletedBeforeTheUpdate`}

#### Scenario: a listener deletes the row while the update runs

- **GIVEN** a refused create carried out as an update of a live row, and an `ObjectUpdatingEvent` listener that soft-deletes or hard-deletes that row
- **WHEN** the update is written
- **THEN** the write changes only a row whose `_deleted` is empty and never inserts, so nothing is written and the creating refusal is thrown; a lost claim without a refusal is written as before
- @e2e exclude {covered by `MagicMapperInsertRaceGuardTest::testARefusedCreateIsNotWrittenWhenAnUpdatingListenerSoftDeletesItsRow`, `...HardDeletesItsRow`, `testALostClaimIsWrittenEvenWhenAnUpdatingListenerDeletesItsRow` and `MagicMapperLiveRowWriteTest`}

#### Scenario: a write of the same object runs inside the update's listener

- **GIVEN** a refused create carried out as an update of a live row, and an `ObjectUpdatingEvent` listener that writes the same object again
- **WHEN** the nested write finishes and the row is then soft-deleted before the outer update is written
- **THEN** the outer update still changes only a live row, so nothing is written and the creating refusal is thrown; the nested write is conditional only when it is itself a refused create
- @e2e exclude {covered by `MagicMapperRefusedCreateComposedTest::testNestedRefusedCreateSameUuidThenSoftDelete` and `testNestedPlainWriteSameUuidIsUnconditional`}

### Requirement: A create written as an update is announced as an update

When a create finds its identifier taken and is written as an update of the
stored row, the system SHALL dispatch `ObjectUpdatedEvent` with the stored
row as the old object, and SHALL NOT dispatch `ObjectCreatedEvent` for it.

#### Scenario: a create whose identifier is taken

- **GIVEN** a stored object in status `open`
- **WHEN** a create with the same identifier and status `closed` is written as an update
- **THEN** the events are `ObjectCreatingEvent`, `ObjectUpdatingEvent` and `ObjectUpdatedEvent`, and the updated event's old object is `open`
- @e2e exclude {needs a concurrent writer; covered by `MagicMapperInsertRaceGuardTest::testALostInsertAnnouncesAnUpdateNotACreate`}

#### Scenario: a create that wins

- **WHEN** a create claims a free identifier
- **THEN** the events are `ObjectCreatingEvent` and `ObjectCreatedEvent`, also after an earlier insert on the same mapper replaced a row, and also when a listener on its creating event ran an insert that replaced a row
- @e2e exclude {covered by `MagicMapperInsertRaceGuardTest::testAWonInsertAnnouncesACreate`, `testAnInsertAfterALostOneAnnouncesACreateAgain` and `testANestedLostInsertDoesNotTurnTheOuterCreateIntoAnUpdate`}

### Requirement: A save over a stored row the caller cannot see is judged as an update of it

When a save with RBAC on names a uuid that is stored but hidden from the
caller, the system SHALL require both the schema's create rule on the
incoming data and the update rule against the stored row (its owner and the
row). A uuid that is not stored SHALL be judged by the create rule alone.
With RBAC off the stored row SHALL NOT be looked up.

#### Scenario: a caller writes over a row they cannot read
@e2e exclude a server-side rule (a save over a row the caller cannot read is checked as create and update) with no screen of its own; asserted by PHPUnit

- **GIVEN** an object owned by `agent` that `mallory` cannot read
- **WHEN** `mallory` saves to its uuid
- **THEN** the save is checked with action `create` on the incoming data and with action `update` against owner `agent` and the stored row, and is refused when either refuses

### Requirement: A seed object is inserted once

A seed object SHALL be inserted once: through the routing mapper when one is
set, else through the object entity mapper.

#### Scenario: a configuration with seed data and a routing mapper

- **WHEN** a seed object is imported while a routing mapper is set
- **THEN** the routing mapper inserts it once and the object entity mapper does not
- @e2e exclude {covered by `ImportHandlerSeedMetadataKeysTest::testARoutingMapperWritesTheSeedOnce`}

### Requirement: A create that finds its identifier taken runs the update guard

When a single create finds its identifier already taken by the time it
writes, and the caller did not ask to fail in that case, the system SHALL
dispatch `ObjectUpdatingEvent` with the stored object as the old object
before it updates the row. A stopped event SHALL throw `HookStoppedException`,
and the row SHALL stay as stored. A caller that asked to fail SHALL get
`ObjectExistsException`, and no update event SHALL run.

#### Scenario: a concurrent create would move a stored object past its guard

- **GIVEN** a stored object in status `open` and a listener that stops an update into `in-deliberation`
- **WHEN** a create with the same identifier and status `in-deliberation` reaches the table
- **THEN** the create throws `HookStoppedException` and the stored row is not written again
- @e2e exclude {needs a concurrent writer; covered by `MagicMapperInsertRaceGuardTest::testALostInsertRunsTheUpdateGuard`}

#### Scenario: a create the guard allows becomes an update

- **GIVEN** the same stored object
- **WHEN** a create with the same identifier and status `closed` reaches the table
- **THEN** `ObjectUpdatingEvent` carries the stored `open` object as the old one, the row is updated, and the returned object has the stored id
- @e2e exclude {needs a concurrent writer; covered by `MagicMapperInsertRaceGuardTest::testALostInsertTheGuardAllowsIsWrittenAsAnUpdate`}

#### Scenario: a claim still refuses

- **WHEN** a create that asked to fail finds its identifier taken
- **THEN** it throws `ObjectExistsException` and only `ObjectCreatingEvent` was dispatched
- @e2e exclude {covered by `MagicMapperInsertRaceGuardTest::testAnInsertThatMustNotUpdateStillRefuses`}

#### Scenario: a claim on an identifier a soft-deleted object holds says so

A soft-deleted object keeps its identifier so it can be restored, so every read
reports it absent while a claim on that identifier is refused. The refusal SHALL
say that a deleted object holds the identifier and how to free it (restore it,
destroy it from the trash, or delete a claim with `permanent: true`), and
`ObjectExistsException::isHeldByDeletedObject()` SHALL be true. A live holder keeps
the plain `already exists` refusal (openregister#2492).

- **GIVEN** an object with a given uuid that was soft-deleted
- **WHEN** a create that asked to fail claims that uuid
- **THEN** it throws `ObjectExistsException` with status 409, naming the deleted holder and `permanent: true`
- @e2e exclude {covered by `MagicMapperClaimOverTombstoneTest::testATombstoneHolderIsNamedWithTheWayToFreeTheIdentifier`}

### Requirement: A save over a soft-deleted object is judged against the stored object

When a save with RBAC on names the uuid of a soft-deleted object, the system
SHALL judge it as it judges a save over any stored row the caller cannot
see: by the create rule on the incoming data and by the update rule against
the stored object.

#### Scenario: a caller saves over a soft-deleted object
@e2e exclude a server-side rule (a save over a soft-deleted object is checked against the stored object) with no screen of its own; asserted by PHPUnit

- **GIVEN** a soft-deleted object owned by `agent`
- **WHEN** `mallory` saves to its uuid
- **THEN** the save is checked with action `create` and with action `update` against owner `agent` and the stored object

### Requirement: A transition input MAY name a field inside an object property

A transition's `inputs[].field` SHALL be read as a path: `parent.child` names
the property `child` inside the object property `parent`.

- The payload MAY carry `parent` holding an object; its keys MUST be declared
  children, and an undeclared child MUST be refused naming its dotted path.
  A value under `parent` that is not an object MUST be refused naming `parent`.
- A literal dotted payload key SHALL be read as the nested shape.
- A `required` dotted input SHALL be missing when its parent or the child is
  absent, or the child is an empty string.
- Accepted children SHALL be written into the stored parent one by one, so the
  parent's other stored fields are kept in the same write.
- A parent that is itself declared keeps accepting its whole value.

#### Scenario: The dialog's nested payload is accepted
@e2e exclude a server-side rule (a transition input naming a nested field accepts the nested payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a transition declaring `inputs: [{"field": "feedback.route", "required": true}, {"field": "feedback.note"}]`
- **WHEN** it is applied with `{"feedback": {"route": "mas", "note": "n"}}`
- **THEN** the write MUST carry `feedback.route` and `feedback.note` with the state change
- **AND** fields already stored under `feedback` MUST be kept

#### Scenario: A required child is checked inside its parent
@e2e exclude a server-side rule (a required nested transition input is checked inside its parent) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same transition
- **WHEN** it is applied with `{"feedback": {}}`
- **THEN** the call MUST be refused naming `feedback.route` as missing

#### Scenario: An undeclared child is refused by its path
@e2e exclude a server-side rule (an undeclared nested transition input is refused by its path) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same transition
- **WHEN** it is applied with `{"feedback": {"other": "x"}}`
- **THEN** the call MUST be refused naming `feedback.other` as undeclared

### Requirement: Someone who opens a locked record sees who holds the lock

A user MUST be able to lock a record from the records list or the record page. While the lock
holds, anyone else who opens the record MUST see that it is locked and the name of the user who
locked it.

#### Scenario: A colleague sees the lock holder
- **GIVEN** user `jan` has locked the record `melding-1`
- **WHEN** user `piet` opens `melding-1`
- **THEN** the record page says the record is locked by `jan`

#### Scenario: An unlocked record shows no lock
- **GIVEN** `jan` has unlocked `melding-1`
- **WHEN** `piet` opens `melding-1`
- **THEN** the record page shows no lock notice

### Requirement: The metadata-column healer answers known-healthy tables from one cache entry

The healer SHALL keep the tables it found complete in one distributed-cache
entry per metadata column version, each with the expiry of its healthy answer,
and SHALL read that entry at most once per process. A table with an unexpired
entry SHALL be treated as complete without reading its own key. A table that
cannot be healed, or that is forgotten, SHALL be taken out of the entry. A
table without an unexpired entry SHALL be answered from its own keys as before.

#### Scenario: a request that touches every magic table
- **GIVEN** 573 magic tables found complete within the healthy lifetime
- **WHEN** one request uses all of them
- **THEN** the healer SHALL read the distributed cache once
- @e2e exclude {cache reads have no screen; covered by MagicMetadataColumnHealerMapTest and the live timing}

#### Scenario: a dropped table
@e2e exclude a server-side rule (the metadata-column healer drops a forgotten table from its cache entry) with no screen of its own; asserted by PHPUnit
- **GIVEN** a table in the healthy entry
- **WHEN** the table is forgotten
- **THEN** it SHALL be taken out of the entry as stored at that moment, and the next request SHALL inspect it again

### Requirement: A transition carries a form whose values save with the move

A static transition, a graph block, a side move or a reopen MAY declare a
`form` naming schema properties and which are required. The transition
endpoint SHALL accept those values beside the action id, SHALL validate
them against the schema, SHALL write them in the same save as the lifecycle
field, and the transition's audit entry SHALL list them.
`availableActions()` SHALL return each action's form definition.

#### Scenario: closing with a result is one save and one audit entry

- **GIVEN** a `case` whose graph declares a form with required `result` on the move to the terminal status
- **WHEN** the handler applies that move with `result: 'granted'`
- **THEN** the case's status and result change in one save and one audit entry lists both
- @e2e exclude {API-only; covered by tests/integration/openregister-lifecycle-side-moves.postman_collection.json}

#### Scenario: a required form value missing is refused
@e2e exclude a server-side rule (a transition handler refuses a missing required form value with 422) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same case
- **WHEN** the handler applies the move without `result`
- **THEN** the transition is refused with 422 naming `result` and the status is unchanged

### Requirement: Side moves set a second field and freeze the graph while set

A graph block MAY declare `sideMoves`, each naming a boolean field, the
value it sets and a label. The engine SHALL offer a side move whose field
is not yet at its value, SHALL refuse every graph move while any side
move's field is set, and SHALL offer the reversing side move instead.

#### Scenario: a suspended case offers resume only

- **GIVEN** a case at status `In behandeling` with side moves `suspend` (sets `suspended` true) and `resume` (sets it false)
- **WHEN** the handler applies `suspend` and lists available actions
- **THEN** the list holds `resume` and no `move-to` action
- @e2e exclude {API-only; covered by tests/integration/openregister-lifecycle-side-moves.postman_collection.json}

### Requirement: A declared reopen is the only move out of a terminal state

A graph block MAY declare `reopen` with a target sibling and a required
action, `manage` by default. The engine SHALL offer `reopen` on an object
in a terminal state to a user who holds that action, SHALL apply it as a
named transition through the guard registry, and SHALL audit it as a
reopen. Without a declared reopen, terminal states SHALL stay locked out as
before.

#### Scenario: a manager reopens a closed case

- **GIVEN** a closed case whose graph declares `reopen` to the first status and a user with `manage`
- **WHEN** the user applies `reopen`
- **THEN** the status becomes the first status and the audit entry is of kind reopen
- @e2e exclude {API-only; covered by tests/integration/openregister-lifecycle-side-moves.postman_collection.json}

#### Scenario: a handler without manage is not offered reopen
@e2e exclude a server-side rule (available actions omit reopen for a handler without manage) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same closed case and a user with `update` only
- **WHEN** they list available actions
- **THEN** the list is empty

### Requirement: A conditionally required field is enforced on every save

A property MAY carry `x-openregister-required-when` with one condition
`{ field, op, value }` or a list of them, where `op` is one of `eq`, `neq`,
`gt`, `gte`, `lt`, `lte`, `empty` and `notEmpty`. When all its conditions hold
on the object as it will be saved and the property is empty, OpenRegister
SHALL refuse the create or update with 422 naming the property and the
condition, on every write path that dispatches the object create and update
events. The schema validator SHALL refuse an unknown operator or a `field` the
schema does not declare.

#### Scenario: a complaint without a category is refused

- **GIVEN** schema `verzoek` where `complaintCategory` carries `x-openregister-required-when: { "field": "requestType", "op": "eq", "value": "Klacht" }`
- **WHEN** a client that skips the form calls `POST /api/objects/{register}/verzoek` with `requestType: "Klacht"` and no `complaintCategory`
- **THEN** the answer is 422 naming `complaintCategory` and the condition on `requestType`
- **AND** the same payload with a `complaintCategory` is created
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: the rule does not apply when its condition does not hold
@e2e exclude an HTTP contract (a create without a conditionally required field succeeds when its condition does not hold) with no screen of its own; the API check is Newman's job

- **GIVEN** the same schema
- **WHEN** the client creates a `verzoek` with `requestType: "Vraag"` and no `complaintCategory`
- **THEN** the object is created

#### Scenario: a condition on an undeclared field is refused at schema save
@e2e exclude a server-side rule (schema save refuses x-openregister-required-when on an undeclared field) with no screen of its own; asserted by PHPUnit

- **GIVEN** an administrator editing schema `verzoek`
- **WHEN** the administrator saves a property with `x-openregister-required-when: { "field": "soort", "op": "eq", "value": "x" }` while the schema has no `soort`
- **THEN** the schema save is refused with 422 naming the property and `soort`

### Requirement: The object list MUST offer a deleted lens shaped like the archive lens

The object list, its count and its facets SHALL read `_deleted`: absent or false lists the working set (soft-deleted rows left out), `true` lists the soft-deleted rows alone, and `any` lists both. `_includeDeleted=true` SHALL keep meaning both. A value that is neither a spelling of true nor `any` SHALL list the working set. The lens SHALL NOT change who may read a row.

#### Scenario: A consumer lists the deleted rows of one schema
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}?_deleted=true lists soft-deleted rows) with no screen of its own; the API check is Newman's job

- **GIVEN** a schema with 300 live objects and 10 soft-deleted ones
- **WHEN** `GET /api/objects/{register}/{schema}?_deleted=true` is called by a user who could read them
- **THEN** the 10 soft-deleted objects are returned, each with its `@self.deleted` marker
- **AND** the total is 10

#### Scenario: Nobody asks
@e2e exclude a server-side rule (the object list without _deleted excludes soft-deleted rows) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema
- **WHEN** the list is called without `_deleted`
- **THEN** the 300 live objects are listed and no soft-deleted one

#### Scenario: A typo
@e2e exclude a server-side rule (an unparseable _deleted value lists the working set) with no screen of its own; asserted by PHPUnit

- **WHEN** the list is called with `_deleted=yes please`
- **THEN** the working set is listed

### Requirement: Every lifecycle action reached leaves an outcome record

A declared lifecycle action MAY carry a `key`. For every declared action the executor reaches on a transition, the system SHALL write one automation record with kind `lifecycle-action`, the key, the action name, the transition, the schema, the object uuid, the time, an outcome `succeeded`, `failed` or `skipped` and a message. A false condition SHALL record `skipped`.

#### Scenario: a set-fields action succeeded

- **GIVEN** a transition `indienen` with an action `set-fields` declared with `key` `aut-91c0`
- **WHEN** an object makes that transition
- **THEN** one record with key `aut-91c0`, action `set-fields`, transition `indienen` and outcome `succeeded` exists for the object
- @e2e exclude {backend; task 3.1 adds a Newman case}

### Requirement: Lifecycle action records are read like notification records

Lifecycle action records SHALL be readable through `GET /api/automation-records` with `kind=lifecycle-action`, under the same filters and access rule as notification records.

#### Scenario: an app reads its lifecycle runs by key
@e2e exclude an HTTP contract (GET /api/automation-records?kind=lifecycle-action&key= returns lifecycle records) with no screen of its own; the API check is Newman's job

- **GIVEN** a `succeeded` record of a `set-fields` action declared with `key` `aut-91c0`
- **WHEN** the caller, who may read the object, reads `GET /api/automation-records?kind=lifecycle-action&key=aut-9`
- **THEN** that record is returned and no notification record is

### Requirement: A failed or rolled-back transition leaves no succeeded action record

A handler that throws SHALL record `failed` with its message, and the executor SHALL still fail the transition. A transition that rolls back SHALL NOT leave a `succeeded` record for any of its actions.

#### Scenario: a failing action is recorded and still fails
@e2e exclude a server-side rule (a failing lifecycle action is recorded and the transition is still refused) with no screen of its own; asserted by PHPUnit

- **GIVEN** a transition whose second action throws
- **WHEN** an object attempts the transition
- **THEN** the transition is refused as today
- **AND** the first action's record is not `succeeded`, and the second's is `failed` with the handler's message

### Requirement: A preservation regime sits between active and transferred (REQ-APS-006)

A nominated object SHALL be able to enter a preservation state distinct
from the archive state that takes a finished object out of the working
views. In the preservation state an object SHALL leave the working views,
SHALL refuse writes to its content, SHALL keep its references resolvable
and SHALL remain readable. A schema SHALL be able to offer the archive
state, the preservation state, both or neither, and the two SHALL be
reported separately wherever a state is shown.

#### Scenario: a closed dossier and a static dossier are not the same thing
@e2e exclude an HTTP contract (a closed and a preserved dossier report distinct states) with no screen of its own; the API check is Newman's job

- **GIVEN** one object in the archive state and one in the preservation state
- **WHEN** both are read
- **THEN** each reports its own state and they are distinguishable

#### Scenario: a preserved object refuses a content write and still resolves
@e2e exclude a server-side rule (a preserved object refuses a content write and still resolves) with no screen of its own; asserted by PHPUnit

- **GIVEN** an object in the preservation state that another object references
- **WHEN** a write to its content is attempted and the reference is resolved
- **THEN** the write is refused naming the preservation state
- **AND** the reference resolves normally

### Requirement: A lifecycle end may be a referenced row, not only a listed value (REQ-APS-007)

`x-openregister-lifecycle.final` SHALL accept the reference form
`{ "from": "<schema>", "field": "<property>" }` beside the static list of
state values it already accepts. `from` SHALL name the schema the
lifecycle field references, and `field` SHALL name the property on that
row that says whether the lifecycle ends there. A schema save SHALL
refuse any other shape, naming the shape rather than the field's enum. A
reference form SHALL NOT be checked against the field's enum, because a
lifecycle field that is a `$ref` declares none.

The reference form SHALL be resolved by reading the referenced row and
taking the named property, resolved once per state per request. A state
that resolves to no row, to a row outside the declared schema, or to a
row without the named property SHALL NOT be terminal and SHALL be
reported in the log.

A lifecycle field that is a `$ref` carries the identifier of a row each
tenant creates for itself. A static list can only name values written
into the schema, so it names nothing, nothing is terminal, and an object
closes with no archival future and no error. That silence is what this
requirement ends.

#### Scenario: a case closes because its status row says the case is over
@e2e exclude a server-side rule (a status row with isFinal true makes the state terminal) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose lifecycle field references a status schema, declaring `final` as `{ from: statusType, field: isFinal }`
- **WHEN** an object reaches a status whose row carries `isFinal: true`
- **THEN** the state is terminal and the object is nominated

#### Scenario: a status row that is not an end leaves the case open
@e2e exclude a server-side rule (a status row with isFinal false leaves the state open) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema
- **WHEN** an object reaches a status whose row carries `isFinal: false`
- **THEN** the state is not terminal and nothing is nominated

#### Scenario: a state nobody can resolve is reported, not treated as an end
@e2e exclude a server-side rule (an unresolvable status row is not treated as an end) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema
- **WHEN** an object reaches a value that resolves to no row, or to a row in another schema
- **THEN** the state is not terminal
- **AND** the reason is written to the log naming the value and the declared schema

#### Scenario: half a reference is refused at schema save

- **GIVEN** a schema declaring `final` as `{ from: statusType }`
- **WHEN** the schema is saved
- **THEN** the save is refused with `lifecycle-final-malformed`
- **AND** the message names the two keys the reference form needs
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Lifecycle\LifecycleAnnotationValidatorTest::testHalfAFinalReferenceIsRefusedNamingTheShape

#### Scenario: a graph block already names the end and is read there
@e2e exclude a server-side rule (a graph block's end property decides terminal states) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose lifecycle declares `graph.schema` and `graph.finalField` and no `final`
- **WHEN** an object reaches a state whose row carries that property as true
- **THEN** the state is terminal, without the schema declaring the same thing twice

#### Scenario: a static list of states still decides
@e2e exclude a server-side rule (a static list of end states decides without reading rows) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema declaring `final` as a list of state values
- **WHEN** an object reaches one of them
- **THEN** the state is terminal, and no row is read

### Requirement: An administrator adds a validation with its own message (REQ-RCT-004)

A schema MAY declare validations. Each declares a condition in the shared
expression vocabulary, a severity of `refuse` or `warn`, the properties the
message concerns, and a message as translatable content. A `refuse`
validation whose condition holds SHALL refuse the save with HTTP 422
carrying the administrator's message verbatim and the named properties. A
`warn` validation SHALL save and return the message. A validation naming a
property the schema does not declare, or carrying no message, SHALL be
refused at schema save.

#### Scenario: the handler reads the sentence somebody wrote
@e2e exclude a server-side rule (an administered refuse validation answers 422 with its message) with no screen of its own; asserted by PHPUnit

- **GIVEN** a validation refusing a save when `bedrag` is above 50000 and `mandaat` is empty, with the message "Boven 50.000 euro is een mandaat verplicht"
- **WHEN** such an object is saved
- **THEN** the save fails with HTTP 422
- **AND** the response carries that message and names `mandaat`

#### Scenario: a warning does not block the work
@e2e exclude a server-side rule (an administered warn validation saves and returns its message) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same condition declared with severity `warn`
- **WHEN** such an object is saved
- **THEN** the save succeeds and the response carries the message

#### Scenario: a validation without a message is refused
@e2e exclude a server-side rule (schema save refuses an administered validation without a message) with no screen of its own; asserted by PHPUnit

- **GIVEN** a validation declaring a condition and no message
- **WHEN** the schema is saved
- **THEN** the save fails naming the validation

#### Scenario: the message is translatable content
@e2e exclude an HTTP contract (a refused validation returns the message in the caller's language) with no screen of its own; the API check is Newman's job

- **GIVEN** a validation whose message is declared in Dutch and English
- **WHEN** a save is refused for a caller whose language is English
- **THEN** the English message is returned

### Requirement: An administered validation is evaluated on every write path (REQ-RCT-005)

Declared validations SHALL be evaluated at the same point in the save
pipeline as the other declared rules, so that the object API, an import, a
flow node write and a bulk job write all reach them. The write-path
enumeration test SHALL cover the validations, so a path added later that
skips them fails.

#### Scenario: an import meets the same check
@e2e exclude a server-side rule (an import row violating an administered validation is refused) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with a refusing validation
- **WHEN** an import row would violate it
- **THEN** the row is refused with the administrator's message and no object is created

#### Scenario: a new write path that skips validations fails the test
@e2e exclude a test-suite property (the write-path enumeration test names a path that skips validations) with no screen of its own; asserted by PHPUnit

- **GIVEN** the enumerated write paths
- **WHEN** a write path is added that bypasses the save pipeline
- **THEN** the enumeration test fails and names the path

### Requirement: A bulk job can move selected records through one lifecycle action

The bulk job framework SHALL offer `openregister:transition` with an `action`
and its `data`. Each selected object SHALL be moved through the same engine
call a single move uses, as the job's actor, and its outcome SHALL be
`applied`, `skipped` when the object is already in the target state, or
`failed` with the message a single move would answer.

#### Scenario: a case handler starts forty requests at once

- **GIVEN** a case handler with `update` rights on schema `aanvraag`, and forty `aanvraag` records in state `ontvangen`, two of them already `in behandeling`
- **WHEN** the handler creates a bulk job through `POST /api/bulk-jobs` with action `openregister:transition`, `action: "start"`, over all forty
- **THEN** thirty-eight records are `in behandeling` with one audit entry each naming the handler
- **AND** the job lists thirty-eight `applied` and two `skipped`
- @e2e tests/e2e/ci/bulk-transition.spec.ts — three records selected on the tables page, previewed (two move, one already there) and committed through the Change status dialog

#### Scenario: a move the lifecycle refuses is reported, not forced

- **GIVEN** the same job where one record's lifecycle requires an input `reden` that the job's `data` lacks
- **WHEN** the job runs
- **THEN** that record stays where it was and its outcome is `failed` with the missing-input message
- @e2e exclude {a bulk-job member outcome with no screen of its own; asserted by phpunit:BulkAction\TransitionActionTest::testARefusedMoveFailsWithTheEnginesMessage (a move refused for a missing input 'reden' fails that member with the engine's missing-input message; nothing is forced)}

#### Scenario: the preview shows what would move

- **GIVEN** the same selection
- **WHEN** the handler previews the job before committing
- **THEN** each record is listed as available or not for `start`, and nothing changes
- @e2e exclude {a bulk-job preview with no screen of its own; asserted by phpunit:BulkAction\TransitionActionTest::testThePreviewAsksTheAvailableActionsAsTheActor (each member is reported available or not for start, transition() never runs) and testAMemberAlreadyThereIsSkipped}

### Requirement: A transition guard can judge the stored object

The system SHALL call a transition guard that implements
`LifecycleTransitionGuardInterface` with a `LifecycleGuardContext` holding the
incoming data, the entity being saved as it is stored, the transition action
and the caller's uid. The context's `uuid()` SHALL come from the stored
entity, never from the incoming data, so a guard never resolves the object
it judges from client data. A guard that implements only
`LifecycleGuardInterface` SHALL be called with `check()` and the incoming
data, as before.

#### Scenario: a guard reads the applicant from the stored object

- **GIVEN** a stored request filed by `alice`, and a guard that refuses when the stored applicant is the caller
- **WHEN** `alice` moves it to the next state with a payload that names `bob` as the applicant
- **THEN** the guard sees `alice` as the stored applicant and the transition is refused
- @e2e exclude {needs an app guard; covered by `LifecycleValidationListenerTest::testAStoredObjectGuardCannotBeFooledByThePayload`}

#### Scenario: a payload id that names another object does not move the guard

- **GIVEN** a stored request `real-request` filed by `alice`
- **WHEN** a write to it sends `id: someone-elses-request` in its payload
- **THEN** the guard's context names `real-request` and its stored data says `alice` filed it
- @e2e exclude {covered by `LifecycleValidationListenerTest::testAPayloadIdNamingAnotherObjectDoesNotMoveTheGuard`}

#### Scenario: a payload guard is unchanged

- **GIVEN** a guard that implements only `check()`
- **WHEN** the transition runs
- **THEN** `check()` receives the incoming data, the action and the caller
- @e2e exclude {covered by `LifecycleValidationListenerTest::testAPayloadGuardStillReceivesThePayload`}

### Requirement: A create starts in the declared initial state

When a schema declares `x-openregister-lifecycle.initial` and a create sets
the lifecycle field, the system SHALL refuse the create with
`lifecycle-invalid-initial` unless the value equals the resolved initial
state or is one of the states listed in `x-openregister-lifecycle.createStates`.
The comparison SHALL be strict. When a dynamic initial cannot be resolved,
only a `createStates` value SHALL be accepted. A `createStates` that is not a
list of strings SHALL allow nothing extra, and the annotation validator SHALL
report it, as it SHALL report a listed state outside the field's enum. A
create that leaves the field empty SHALL get the initial state. A write
inside `SystemOperationContext` SHALL NOT be refused by this check.
`createStates` SHALL survive a schema save, export and update.

#### Scenario: a client creates an object in a later state

- **GIVEN** a lifecycle with `initial: open`
- **WHEN** a client creates an object with `status: closed`
- **THEN** the create is refused with `lifecycle-invalid-initial` and nothing is stored
- @e2e exclude {covered by `LifecycleInitialStateListenerTest::testACreateInAnotherStateIsRefused`}

#### Scenario: a seed creates an object in a later state

- **WHEN** the same create runs inside `SystemOperationContext`
- **THEN** it is stored with `status: closed`
- @e2e exclude {covered by `LifecycleInitialStateListenerTest::testTheSystemMayCreateInAnyState`}

#### Scenario: a dynamic initial is compared

- **GIVEN** a lifecycle whose initial comes from the case type, which says `intake`
- **WHEN** a client creates a case with `status: closed`, and another with `status: intake`
- **THEN** the first is refused and the second is stored
- @e2e exclude {covered by `LifecycleInitialStateListenerTest::testADynamicInitialIsComparedWithTheCallersValue`}

#### Scenario: a schema lets a create start in a later state

- **GIVEN** a lifecycle with `initial: draft` and `createStates: [published]`
- **WHEN** an app creates a version with `status: published`, and another with `status: archived`
- **THEN** the first is stored and the second is refused, naming the allowed states
- @e2e exclude {covered by `LifecycleInitialStateListenerTest::testADeclaredCreateStateMayBeChosen` and `SchemaLifecycleCreateStatesRoundTripTest`}

### Requirement: An administrator can import historic data in its own states

The system SHALL accept a `historic` flag on the register import
(`POST /api/registers/{id}/import`). When it is set and the caller is an
administrator, each row SHALL keep its own lifecycle state: the import runs
inside `KeepLifecycleStatesScope`, which lifts only the initial-state check on
creates. The import SHALL NOT be elevated: it runs as the administrator, and
permissions, guards and validation still apply (ADR-099). When it is set and the caller is not an
administrator, the import SHALL be refused with 403 before any row is read.
Without the flag, every row SHALL be checked as an ordinary create.

#### Scenario: an administrator imports closed cases
@e2e exclude no screen exists yet for a historic import option; the import keeping states outside SystemOperationContext is asserted by PHPUnit

- **GIVEN** an administrator and a CSV whose rows are in later states
- **WHEN** the administrator imports it with `historic=true`
- **THEN** the rows keep their states, and the import does not run inside `SystemOperationContext`

#### Scenario: a register manager asks for a historic import
@e2e exclude no screen exists yet for a historic import option; the 403 for a register manager is asserted by PHPUnit

- **GIVEN** a user who may manage the register but is not an administrator
- **WHEN** the user imports with `historic=true`
- **THEN** the answer is 403 and nothing is imported

### Requirement: A consuming app asks which moves an object may make

OpenRegister SHALL publish `LifecycleActionsInterface::availableActions(objectId)` as a kernel contract, answered by the engine behind the transitions endpoint, so an app can refuse a move by the schema's declared lifecycle before a side effect it cannot take back, without a copy of the transition table.

#### Scenario: An app reads the moves of a declared lifecycle
@e2e exclude a PHP service call (LifecycleActionsInterface answers an object's available moves) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose `x-openregister-lifecycle` lets `signed` move only to `sent`
- **WHEN** an app resolves `LifecycleActionsInterface` and asks for a signed object's actions
- **THEN** the answer SHALL hold one action whose `to` is `sent`

### Requirement: A refused write rule names its property and rule

An update refused because it changes a `readOnly` or an `immutable` property SHALL be raised as a `WriteRuleRefusedException`, a `ValidationException` that carries, per offending property, the property name, the rule it broke (`readOnly` or `immutable`) and the message, so an app can answer the refusal without parsing text. The object API's answer SHALL be unchanged.

#### Scenario: An app reads which property broke which rule
@e2e exclude a PHP service call (WriteRuleRefusedException names the property and the broken rule) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose `caseNumber` is `immutable` and holds a value
- **WHEN** an update changes `caseNumber`
- **THEN** the refusal SHALL be a `WriteRuleRefusedException` whose violations hold `{property: caseNumber, rule: immutable}`

### Requirement: A lifecycle state may refuse delete

`x-openregister-lifecycle.states.<state>` MAY declare `refusesDelete: true` and an optional `refusesDeleteMessage`. Deleting an object whose lifecycle field holds that state SHALL be refused with 409 and code `state-refuses-delete`, for every caller including a system operation, whether the delete is permanent or soft, and a move of the object out of its schema SHALL be refused the same way. Only the retention machinery's destruction at the end of the record's term SHALL go through. A block with `enabled: false` SHALL declare nothing. Schema validation SHALL refuse a `refusesDelete` that is not a boolean and a `refusesDeleteMessage` that is not text.

#### Scenario: A signed decision cannot be deleted

- **GIVEN** a schema whose state `signed` declares `refusesDelete: true` with a message
- **WHEN** an administrator deletes an object in state `signed`, soft or permanently
- **THEN** the delete SHALL be refused with 409 and the declared message, and the object SHALL remain
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Listener\StateDeleteGuardListenerTest::testAStateThatRefusesDeleteStopsItWithA409AndTheAuthorsWords

#### Scenario: Another state deletes as before

- **GIVEN** the same schema
- **WHEN** an object in state `draft` is deleted
- **THEN** the delete SHALL succeed
- @e2e exclude {asserted in tests/Unit/Listener/StateDeleteGuardListenerTest.php; live in the change's tasks.md}

### Requirement: An object can be archived and restored (REQ-OAS-001)

A caller with `update` on an object whose schema declares
`x-openregister-archive` SHALL be able to archive it and to restore it.
Archiving SHALL write `@self.archived` with the archiving user, the time
and an optional reason, SHALL NOT change the object's own data, and SHALL
write one audit entry. Restoring SHALL clear the marker and write a second
audit entry. A schema that does not declare the annotation SHALL refuse
both with HTTP 422.

#### Scenario: archiving leaves the data alone
@e2e exclude no screen exists yet for archiving an object; the @self.archived marker is asserted by PHPUnit

- **GIVEN** an object with four audit entries and two versions
- **WHEN** a user with `update` archives it with the reason "afgehandeld"
- **THEN** `@self.archived` names that user, the time and the reason
- **AND** the object's data and its two versions are unchanged
- **AND** it has five audit entries

#### Scenario: restoring brings it back into the working set
@e2e exclude no screen exists yet for restoring an archived object; the cleared marker is asserted by PHPUnit

- **GIVEN** an archived object
- **WHEN** a user with `update` restores it
- **THEN** `@self.archived` is absent and the object appears in the default list again
- **AND** the audit trail holds both the archive and the restore entry

#### Scenario: a schema that does not offer archiving refuses
@e2e exclude an HTTP contract (the archive endpoint answers 422 for a schema without archiving) with no screen of its own; the API check is Newman's job

- **GIVEN** a schema without `x-openregister-archive`
- **WHEN** the archive endpoint is called on one of its objects
- **THEN** the response is HTTP 422 and nothing is written

#### Scenario: a caller with read only cannot archive
@e2e exclude an HTTP contract (the archive endpoint refuses a caller with read only) with no screen of its own; the API check is Newman's job

- **GIVEN** a user who may read but not update the object
- **WHEN** they call the archive endpoint
- **THEN** the response is a refusal and `@self.archived` is absent

### Requirement: An archived object refuses writes to its data (REQ-OAS-002)

A write to the data of an archived object SHALL be refused with a message
naming the archive, the archiving user and the time. A delete of an archived
object SHALL be refused the same way, on the single and the bulk path and for
a cascade that reaches it. Restoring SHALL be accepted. The retention machinery SHALL keep working on an archived
object: setting a destruction date, placing a legal hold and destroying on
the date SHALL behave exactly as on an open object.

#### Scenario: an edit is refused and says why

- **GIVEN** an object archived by Anna on 12 September
- **WHEN** a user saves a change to one of its fields
- **THEN** the write is refused and the message names the archive, Anna and that date
- **AND** the object is unchanged
- @e2e exclude covered by tests/Unit/Service/Object/SaveObjectArchiveGuardTest.php::testWriteToAnArchivedObjectIsRefusedAndSaysWhy and tests/Unit/Exception/ObjectStateWriteExceptionGoldenTest.php::testArchivedWithAFullMarker (phpunit)

#### Scenario: an archived object is not deleted

- **GIVEN** an object archived by Anna on 12 September
- **WHEN** a user deletes it, alone, in a bulk delete, or through a cascade from its parent
- **THEN** the delete is refused and the message names the archive, Anna and that date
- @e2e exclude {guard-internal, covered by ObjectStateDeleteGuardListenerTest}

#### Scenario: a flow writing to an object archived under it is refused the same way
@e2e exclude a server-side rule (a flow write to an object archived under it is refused and recorded) with no screen of its own; asserted by PHPUnit

- **GIVEN** a running flow that writes to an object archived after the run started
- **WHEN** the write step executes
- **THEN** it is refused with the same message and the run records it

#### Scenario: retention still reaches an archived object
@e2e exclude a background job (the destruction job places an archived object on the destruction list) with no screen of its own; asserted by PHPUnit

- **GIVEN** an archived object with an `archiefactiedatum` in the past
- **WHEN** the destruction job runs
- **THEN** the object is placed on the destruction list exactly as an open object would be

### Requirement: Archived objects leave the working views and search (REQ-OAS-003)

The object list, the object query, the aggregation endpoint and every
search provider SHALL exclude archived objects unless the caller asks for
them. `_archived=true` SHALL return only archived objects and
`_archived=any` SHALL return both. Reads by id, relation resolution and
`$ref` expansion SHALL be unaffected, so an archived object still answers
when another object points at it.

#### Scenario: the default list hides them
@e2e exclude an HTTP contract (the object list without _archived excludes archived objects) with no screen of its own; the API check is Newman's job

- **GIVEN** ten objects of which three are archived
- **WHEN** the object list is read without an `_archived` parameter
- **THEN** seven objects are returned

#### Scenario: the archived lens shows them
@e2e exclude an HTTP contract (the object list with _archived=true returns only archived objects) with no screen of its own; the API check is Newman's job

- **GIVEN** the same ten objects
- **WHEN** the list is read with `_archived=true`
- **THEN** the three archived objects are returned and the other seven are not

#### Scenario: a tile and its list agree
@e2e exclude an HTTP contract (the aggregation endpoint count excludes archived objects) with no screen of its own; the API check is Newman's job

- **GIVEN** the same ten objects
- **WHEN** the aggregation endpoint counts them without an `_archived` parameter
- **THEN** the count is seven

#### Scenario: search does not find an archived object

- **GIVEN** an archived object whose title contains "Bouwvergunning"
- **WHEN** a user searches for that word
- **THEN** the archived object is not in the results
- @e2e exclude the working-list predicate is a SQL condition with no screen of its own; covered by MagicSearchHandlerArchiveLensTest::testASearchForAWordExcludesArchivedRows (phpunit)

#### Scenario: a reference into an archived object still resolves
@e2e exclude an HTTP contract (an expanded reference into an archived object still resolves) with no screen of its own; the API check is Newman's job

- **GIVEN** an open object whose `contact` property points at an archived contact
- **WHEN** the open object is read with its references expanded
- **THEN** the archived contact's name is returned

### Requirement: An object can be frozen while staying visible and searchable (REQ-OAS-004)

An object MAY be frozen. A frozen object SHALL stay in working views and
in search results, SHALL refuse every write to its data, and SHALL be
unfrozen by an authorised principal. Freezing and unfreezing SHALL be
audit facts. A lifecycle state MAY declare that entering it freezes the
object.

#### Scenario: a zaak in bezwaar is findable and unchangeable

- **GIVEN** an object that is frozen
- **WHEN** a user lists and searches the register
- **THEN** the object appears, and a write to it is refused naming the frozen state

#### Scenario: closing a phase freezes its registration data
@e2e exclude a server-side rule (entering a freezing lifecycle state freezes the object with an audit entry) with no screen of its own; asserted by PHPUnit

- **GIVEN** a lifecycle state declaring that entering it freezes the object
- **WHEN** the object enters that state
- **THEN** the object is frozen, with an audit entry naming the state

#### Scenario: frozen is not archived
@e2e exclude an HTTP contract (the working list includes a frozen object and excludes an archived one) with no screen of its own; the API check is Newman's job

- **GIVEN** one frozen object and one archived object
- **WHEN** the working list is read
- **THEN** the frozen one is present and the archived one is not

### Requirement: A property may be immutable once set (REQ-OAS-005)

A property MAY be declared immutable once set. An update that changes such
a property SHALL be refused, naming the property, whatever the object's
state and whoever the actor is. A property that has no value yet SHALL
still be settable.

#### Scenario: a vastgesteld besluit keeps its date
@e2e exclude a server-side rule (an update changing an immutable property is refused; the object form renders it read-only, so a browser cannot send the change) with no screen of its own; asserted by PHPUnit

- **GIVEN** an immutable date property carrying a value
- **WHEN** an update sends a different value
- **THEN** the write is refused, naming the property

#### Scenario: an unset immutable property can still be set once
@e2e exclude a server-side rule (an unset immutable property is settable once and then refused) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same property with no value
- **WHEN** a value is written
- **THEN** it is accepted, and a later change is refused

### Requirement: A record closes to new entries, and an entry can be withdrawn or locked (REQ-OAS-006)

An object MAY be closed to new timeline entries and comments while staying
readable, with existing entries unchanged. An individual entry MAY be
withdrawn: it leaves the working timeline, stays in the record, and is
readable with its withdrawal, actor and reason by an authorised principal.
A note MAY be locked, after which edits to it are refused. Closing,
withdrawing and locking SHALL be audit facts.

#### Scenario: a dossier under beroep stops accepting correspondence
@e2e exclude a server-side rule (a closed record refuses a new entry) with no screen of its own; asserted by PHPUnit

- **GIVEN** an object closed to new entries
- **WHEN** a new entry is written
- **THEN** it is refused, and the existing entries are unchanged

#### Scenario: a wrongly filed stuk goes without its arrival going
@e2e exclude an HTTP contract (the working timeline omits a withdrawn entry an authorised reader still sees) with no screen of its own; the API check is Newman's job

- **GIVEN** an entry that is withdrawn
- **WHEN** the working timeline is read
- **THEN** it is absent, and an authorised reader still sees it with the withdrawal and its actor

#### Scenario: a locked note is evidence
@e2e exclude a server-side rule (a locked entry refuses an edit naming the lock) with no screen of its own; asserted by PHPUnit

- **GIVEN** a locked note
- **WHEN** an edit is attempted
- **THEN** it is refused, naming the lock

### Requirement: File writes honour the frozen and archived marker (REQ-OAS-007)

Every write to a file attached to a frozen or archived object SHALL be refused: creating, replacing, updating, renaming, moving out or in, deleting, locking and unlocking, through the OpenRegister file API, through the object-folder endpoints (`POST/PUT/DELETE .../folder`, `POST .../folder/upload`) and through Nextcloud Files or WebDAV in the object's folder. The refusal SHALL use `ObjectStateWriteException` and SHALL name the state, the actor, the moment and the reason from the marker; the API SHALL answer 409 (`423` is not used, so clients keep one code for a state refusal). Reading, downloading and previewing SHALL stay allowed. When the owning object of a node inside the register folder tree cannot be resolved, the write SHALL be refused.

#### Scenario: a withdrawn publication's attachment cannot be replaced
- **GIVEN** a publication frozen on withdrawal by `functioneel-beheer` with reason "ingetrokken, besluit 2026-114"
- **WHEN** an officer tries to upload a new version of its attachment in the publication's files tab
- **THEN** the upload is refused with a message naming the freeze, who froze it, when and the reason
- **AND** the attachment can still be downloaded

#### Scenario: the object-folder endpoints refuse a frozen object
@e2e exclude an HTTP contract (the object-folder endpoints answer 409 for a frozen object) with no screen of its own; the API check is Newman's job

- **GIVEN** a frozen or archived object and a person who may update it
- **WHEN** they create a folder, upload, rename or delete in its object folder through the folder endpoints
- **THEN** the answer is 409 with `state`, `by`, `at` and `reason`, and nothing in the folder is touched
- **AND** a person who may not update it still gets 403, and listing the folder still works

#### Scenario: a WebDAV write into the frozen folder is aborted
<!-- @e2e exclude WebDAV door; covered by PHPUnit FrozenNodeWriteListenerTest::testAWriteIntoAFrozenObjectFolderIsAborted with the real BeforeNodeWrittenEvent, and by a Newman PUT to remote.php/dav. -->

- **GIVEN** a frozen delivered set whose folder holds `levering-manifest.pdf`
- **WHEN** a user overwrites that file through WebDAV
- **THEN** the request fails and the file's bytes are unchanged

#### Scenario: unfreezing lifts the refusal
@e2e exclude a server-side rule (unfreezing an object lifts the file-write refusal) with no screen of its own; asserted by PHPUnit

- **GIVEN** a frozen object that is then unfrozen
- **WHEN** a file is uploaded to it
- **THEN** the upload succeeds

#### Scenario: an unresolvable owner fails closed
<!-- @e2e exclude Covered by PHPUnit FrozenNodeWriteListenerTest::testAnUnresolvableOwnerInTheRegisterTreeIsRefused. -->

- **GIVEN** a node inside the register folder tree whose owning object cannot be resolved
- **WHEN** a write to it is attempted
- **THEN** the write is refused and the refusal is logged with the node id

### Requirement: Lifecycle edges mode reads the transitions from a definition object

`x-openregister-lifecycle` SHALL support an `edges` block naming a definition
schema (`schema`), how the object finds its one definition (`match`, optional
`where`), the property holding the edge list (`list`, an array or a JSON-encoded
array) and optional edge key names (`keys`). Each edge SHALL become a transition
of the static `transitions` map's shape, keyed by its id, and SHALL be enforced
by the same code as a static transition on both the named-action route and the
ordinary save path.

#### Scenario: Only the declared edges are offered
@e2e exclude a PHP service call (availableActions() in edges mode offers exactly the declared edges) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `case` schema whose `status` lifecycle declares `edges` over `workflowTemplate`, matching `caseType` to the case's `caseType` where `lifecycleStatus` is `published`
- **AND** the one published template of the case's case type lists edges `Ontvangen -> In behandeling` and `Ontvangen -> Buiten behandeling`
- **AND** the case's `status` is `Ontvangen`
- **WHEN** `availableActions()` is called for the case
- **THEN** the result MUST hold exactly the two actions named by those edges' ids
- **AND** no action to `Afgehandeld`

#### Scenario: A direct write outside the edges is refused on the save path
@e2e exclude a server-side rule (a save outside the declared edges is refused like an undeclared static move) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same case at `Ontvangen`
- **WHEN** a caller saves the case through `ObjectService::saveObject()` with `status` `Afgehandeld`
- **THEN** the update MUST be rejected with the code a static map refuses an undeclared move with
- **AND** the stored `status` MUST stay `Ontvangen`

#### Scenario: An edge's authorization and guard run as a static transition's would
@e2e exclude a server-side rule (an edge's authorization and guard run as a static transition's would) with no screen of its own; asserted by PHPUnit
- **GIVEN** an edge `In behandeling -> Afgehandeld` whose `authorization` is `["behandelaars"]` and whose `requires` names a registered guard that denies
- **WHEN** a member of `behandelaars` applies that edge
- **THEN** the move MUST be refused with `lifecycle-guard-denied`
- **AND** a caller outside `behandelaars` MUST be refused with `lifecycle-transition-unauthorized` before the guard runs

#### Scenario: An edge's actions run on either transition form
@e2e exclude a PHP service call (an edge's actions run once on transition() or a plain save) with no screen of its own; asserted by PHPUnit
- **GIVEN** an edge declaring `actions` with one registered action
- **WHEN** the case moves along that edge through `transition()` or through a plain save of the lifecycle field
- **THEN** the action MUST run once

#### Scenario: A JSON-encoded edge list is read
@e2e exclude a server-side rule (a JSON-encoded edge list is decoded) with no screen of its own; asserted by PHPUnit
- **GIVEN** a definition whose `list` property holds the edges as a JSON-encoded string
- **WHEN** the edges are resolved
- **THEN** they MUST be read as if the property held the decoded array

### Requirement: Edges mode fails closed when the definition is missing, ambiguous or empty

With no matching definition, OpenRegister SHALL offer no action and refuse a
direct write of the lifecycle field (`lifecycle-edges-no-definition`); with more
than one it SHALL do the same (`lifecycle-edges-ambiguous-definition`) and MUST
NOT pick one. A malformed edge SHALL be skipped and logged; a list with no usable
edge SHALL count as no definition.

#### Scenario: Two published templates for one case type
@e2e exclude a server-side rule (a save with two published definitions is refused with lifecycle-edges-ambiguous-definition) with no screen of its own; asserted by PHPUnit
- **GIVEN** two definitions that both match the case
- **WHEN** a caller saves a new `status`
- **THEN** the update MUST be rejected with `lifecycle-edges-ambiguous-definition`

#### Scenario: No published template
@e2e exclude a PHP service call (availableActions() is empty without a published definition) with no screen of its own; asserted by PHPUnit
- **GIVEN** no definition matches the case
- **WHEN** `availableActions()` is called
- **THEN** the result MUST be empty
- **AND** a save of a new `status` MUST be rejected with `lifecycle-edges-no-definition`

#### Scenario: A broken edge does not hide the good ones
@e2e exclude a server-side rule (a broken edge does not hide the complete ones) with no screen of its own; asserted by PHPUnit
- **GIVEN** a list with one edge lacking `to` and one complete edge
- **WHEN** the edges are resolved
- **THEN** exactly the complete edge MUST be offered
- **AND** a warning MUST be logged naming the definition and the skipped position

### Requirement: Schema validation accepts the edges block and refuses a second mode beside it

`LifecycleAnnotationValidator` SHALL accept a well-formed `edges` block and SHALL
refuse: a missing or empty `schema`, `match` or `list` with
`lifecycle-edges-missing-key`; a `match` or `where` that is not a map of strings
or scalars, or `keys` with a non-string value, with `lifecycle-edges-malformed`;
and `edges` beside a non-empty `transitions`, `graph` or `provider` with
`lifecycle-edges-mode-conflict`. Whether the definition schema exists SHALL stay
a runtime concern.

#### Scenario: Edges beside a static map
@e2e exclude a server-side rule (schema validation refuses edges beside a static map) with no screen of its own; asserted by PHPUnit
- **GIVEN** a lifecycle declaring both `edges` and a non-empty `transitions` map
- **WHEN** the schema is saved
- **THEN** validation MUST fail with `lifecycle-edges-mode-conflict`

#### Scenario: Edges without a list property
@e2e exclude a server-side rule (schema validation refuses edges without a list property) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `edges` block without `list`
- **WHEN** the schema is saved
- **THEN** validation MUST fail with `lifecycle-edges-missing-key` naming `list`

### Requirement: Edges mode reads the definition an object pins

An `edges` block MAY name `pin`, an object property holding a definition id.
When the object carries a value there, OpenRegister MUST read that definition of
the edges schema and MUST NOT select by `match` or `where`. A pin that names no
readable definition MUST refuse every move with `lifecycle-edges-no-definition`.

#### Scenario: a pinned object keeps its version's edges
@e2e exclude an HTTP contract (available actions of an object pinning a definition version use that version's edges) with no screen of its own; the API check is Newman's job

- GIVEN definitions v3 (inactive, edge a to b) and v4 (active, edge a to c) for the same case type
- AND an object in state a that pins v3
- WHEN its available actions are read
- THEN they are v3's edge a to b only

#### Scenario: an unreadable pin refuses
@e2e exclude a server-side rule (a write with an unreadable definition pin is refused with lifecycle-edges-no-definition) with no screen of its own; asserted by PHPUnit

- GIVEN an object that pins a definition id that does not exist
- WHEN the object's lifecycle field is written
- THEN the write is refused with `lifecycle-edges-no-definition`

#### Scenario: an empty pin selects by match
@e2e exclude a server-side rule (an empty definition pin selects by match and where) with no screen of its own; asserted by PHPUnit

- GIVEN an object whose pin property is empty
- WHEN its edges are resolved
- THEN `match` and `where` select the definition as without a pin

### Requirement: Edges mode fills absent edge keys from defaults

An `edges` block MAY name `defaults`, values for `label`, `authorization`,
`requires`, `actions` and `inputs`. Each edge that does not set one of those keys MUST get
the default; an edge's own value MUST win. Schema validation MUST report
`defaults` for any other key, and a `pin` that is not a non-empty string, as
`lifecycle-edges-malformed`, advisory like the other `lifecycle-edges-*` codes.

#### Scenario: one guard on every edge
@e2e exclude a server-side rule (edges.defaults.requires applies a guard to every edge) with no screen of its own; asserted by PHPUnit

- GIVEN `defaults.requires` names an app guard
- AND a definition whose edges name no guard
- WHEN an edge is performed
- THEN the app guard is called for that edge

#### Scenario: an edge's own guard wins
@e2e exclude a server-side rule (an edge's own guard wins over edges.defaults.requires) with no screen of its own; asserted by PHPUnit

- GIVEN `defaults.requires` names guard g1
- AND an edge that names guard g2
- WHEN that edge is performed
- THEN g2 is called and g1 is not

#### Scenario: defaults for an unknown key are reported
@e2e exclude a server-side rule (schema validation reports edges.defaults naming an unknown key) with no screen of its own; asserted by PHPUnit

- GIVEN a schema whose `edges.defaults` names `from`
- WHEN the schema is saved
- THEN the validator reports `lifecycle-edges-malformed` naming the key
- AND the warning is logged with the schema's slug

### Requirement: A committed move fires the transitioned event, whoever wrote it

When a save changes an object's lifecycle field along exactly one declared
transition, and the save was not made by `TransitionEngine::transition()`,
OpenRegister MUST dispatch `ObjectTransitionedEvent` after the save with that
transition's action, the from and to states and the acting user. A move made by
`transition()` MUST fire the event exactly once. A listener that throws MUST NOT
undo the committed save.

#### Scenario: a plain save along an edge fires the event
@e2e exclude a background listener (a plain save along an edge dispatches ObjectTransitionedEvent) with no screen of its own; asserted by PHPUnit

- GIVEN an object in state a whose lifecycle lists an edge `start` from a to b
- WHEN a client saves the object with its lifecycle field set to b, without calling `transition()`
- THEN the save succeeds
- AND one `ObjectTransitionedEvent` is dispatched with action `start`, from a and to b

#### Scenario: a move through transition() fires the event once
@e2e exclude a background listener (a move through transition() dispatches ObjectTransitionedEvent once) with no screen of its own; asserted by PHPUnit

- GIVEN the same object in state a
- WHEN `transition()` is called with action `start`
- THEN exactly one `ObjectTransitionedEvent` is dispatched for that move

#### Scenario: a save that does not move the state fires nothing
@e2e exclude a background listener (a save that keeps the lifecycle state dispatches no ObjectTransitionedEvent) with no screen of its own; asserted by PHPUnit

- GIVEN the same object in state a
- WHEN a client saves it with another property changed and the lifecycle field still a
- THEN no `ObjectTransitionedEvent` is dispatched

#### Scenario: a listener that throws does not undo the move
@e2e exclude a background listener (a throwing ObjectTransitionedEvent listener does not undo the move) with no screen of its own; asserted by PHPUnit

- GIVEN a listener on `ObjectTransitionedEvent` that throws
- WHEN a client saves the object from a to b along `start`
- THEN the object is stored in state b
- AND the failure is logged at ERROR with the object's uuid and the action

### Requirement: An edge may declare the inputs its move accepts

In the `edges` mode `inputs` MUST be an edge key like `label` or `requires`:
`keys.inputs` MAY rename it inside an edge, an edge that sets it MUST get exactly
that list, and `edges.defaults.inputs` MUST fill it for every edge that does not
set it. The resolved inputs MUST be read, published and enforced as a static
transition's `inputs` are. Schema validation MUST report `edges.defaults.inputs`
that is not a list as `lifecycle-edges-malformed`, advisory like the other
`lifecycle-edges-*` codes.

#### Scenario: a default input on every edge
@e2e exclude an HTTP contract (available actions publish edges.defaults.inputs on every edge) with no screen of its own; the API check is Newman's job

- GIVEN `edges.defaults.inputs` declares an optional `comment`
- AND a definition whose edges declare no inputs
- WHEN the available actions are read
- THEN every edge publishes the `comment` input
- AND a move along an edge that carries a `comment` is accepted

#### Scenario: an edge's own inputs win
@e2e exclude an HTTP contract (an edge's own inputs replace edges.defaults.inputs) with no screen of its own; the API check is Newman's job

- GIVEN `edges.defaults.inputs` declares `comment`
- AND an edge that declares a required `reason`
- WHEN that edge's available action is read
- THEN it publishes `reason` and not `comment`

#### Scenario: defaults inputs that are not a list are reported
@e2e exclude a server-side rule (schema validation reports edges.defaults.inputs that is not a list) with no screen of its own; asserted by PHPUnit

- GIVEN a schema whose `edges.defaults.inputs` is a map
- WHEN the schema is saved
- THEN the validator reports `lifecycle-edges-malformed` naming `inputs`

### Requirement: Edges mode may name the value an empty match stands for

An `edges` block MAY name `matchIfEmpty`, definition property to constant. When
an object's value for a `match` pair is empty, the definition MUST be matched on
that constant; a non-empty value MUST be matched as it is. A `matchIfEmpty` that
is not a map of scalars MUST be reported as `lifecycle-edges-malformed`.

#### Scenario: an object without a route uses the default route's definition
@e2e exclude a server-side rule (edges.matchIfEmpty selects the default route's definition) with no screen of its own; asserted by PHPUnit

- GIVEN `match` pairs the definition's `variant` with the object's `variant`
- AND `matchIfEmpty` names `variant: standaard`
- AND one active definition with `variant: standaard`
- WHEN an object without a variant asks for its edges
- THEN it gets the edges of that definition

#### Scenario: a set value is matched as it is
@e2e exclude a server-side rule (a set match value selects its own definition) with no screen of its own; asserted by PHPUnit

- GIVEN the same block
- WHEN an object with `variant: spoed` asks for its edges
- THEN it gets the edges of the `spoed` definition

#### Scenario: a malformed value is reported
@e2e exclude a server-side rule (schema validation reports a malformed edges.matchIfEmpty) with no screen of its own; asserted by PHPUnit

- GIVEN a schema whose `edges.matchIfEmpty` is a list
- WHEN the schema is saved
- THEN the validator reports `lifecycle-edges-malformed`

### Requirement: An app may move an object off its declared transitions, audited

OpenRegister MUST offer `LifecycleOffEdgeMoveInterface::moveOffTheEdges()`,
which writes only the lifecycle field to a state the lifecycle knows, as the
system for the calling app, without judging the move against the declared
transitions. It MUST refuse an unknown state, the current state, an object
without a lifecycle, and an empty app or reason. No guard, action or
`ObjectTransitionedEvent` runs. The audit row MUST name the app and the reason.

#### Scenario: a stuck object is moved to a state no edge reaches
@e2e exclude a PHP service call (moveOffTheEdges() moves an object off its edges with an audit row) with no screen of its own; asserted by PHPUnit

- GIVEN an object in the edges mode in state a, and a known state c no edge from a reaches
- WHEN an app calls `moveOffTheEdges(object, c, app, reason)`
- THEN the object is in state c
- AND the audit row says it was moved off the transitions for that app, with the reason

#### Scenario: an unknown state is refused
@e2e exclude a PHP service call (moveOffTheEdges() refuses an unknown state) with no screen of its own; asserted by PHPUnit

- GIVEN the same object
- WHEN an app asks to move it to a state the lifecycle does not know
- THEN the move is refused with `lifecycle-off-edge-refused`
- AND the object stays in state a

#### Scenario: an ordinary save of the same move is still refused
@e2e exclude a server-side rule (an ordinary save of an off-edge move is refused with lifecycle-invalid-transition) with no screen of its own; asserted by PHPUnit

- GIVEN the same object
- WHEN a client saves state c without the contract
- THEN the save is refused with `lifecycle-invalid-transition`

### Requirement: Edges mode publishes a refused move as blocked

In the `edges` mode the available actions MUST ask each listed edge's `requires`
guard for the reader. An edge the guard refuses MUST be listed with
`blocked: true` and, when the guard gives one, its message as `description`. An
edge whose guard allows, or that names no guard, MUST be listed as before. A
guard that cannot be resolved or throws MUST leave the edge as listed and be
logged; taking the move is still checked on the save path.

#### Scenario: a refused edge is listed blocked with the reason
@e2e exclude a server-side rule (available actions list a guard-refused edge as blocked with its reason) with no screen of its own; asserted by PHPUnit

- GIVEN an object in the edges mode whose edge out of its state names a guard
- AND the guard refuses the reader with "This case is handled elsewhere."
- WHEN the reader asks for the object's available actions
- THEN the edge is listed with `blocked: true`
- AND its `description` is "This case is handled elsewhere."

#### Scenario: an allowed edge is listed as before
@e2e exclude a server-side rule (available actions list an allowed edge without blocked) with no screen of its own; asserted by PHPUnit

- GIVEN the same object and a guard that allows the reader
- WHEN the reader asks for the available actions
- THEN the edge is listed without `blocked`

#### Scenario: a broken guard does not hide or block the edge
@e2e exclude a server-side rule (available actions keep an edge whose guard cannot be resolved) with no screen of its own; asserted by PHPUnit

- GIVEN an edge whose guard cannot be resolved
- WHEN the reader asks for the available actions
- THEN the edge is listed as before and a warning is logged

### Requirement: A declared input may be accepted without being offered

An `inputs` entry MAY declare `offer: false`. The move MUST accept that field as
any declared input; the available actions MUST NOT list it. Without `offer`, or
with `offer: true`, the input MUST be listed as before.

#### Scenario: an unoffered input is accepted but not listed
@e2e exclude a server-side rule (an input with offer false is accepted but not listed) with no screen of its own; asserted by PHPUnit

- GIVEN a transition declaring `hours` and `note` with `offer: false`
- WHEN a reader asks for the available actions
- THEN the transition lists only `hours`
- AND a move carrying `hours` and `note` stores both

### Requirement: An edge's guard may say what the listed move asks for

In the `edges` mode, when an edge's `requires` guard implements
`LifecycleInputsInterface`, the available actions MUST publish the inputs it
answers for that object and edge in place of the declared ones. An answer of
`null` MUST keep the declared inputs. An answered field the edge does not
declare MUST be dropped and logged. A guard that throws while answering MUST
leave the declared inputs.

#### Scenario: a closing edge asks for a result with the object's own options
@e2e exclude a server-side rule (an edge's guard supplies a required input's options) with no screen of its own; asserted by PHPUnit

- GIVEN an object in the edges mode whose edge declares the input `resultType` with `offer: false`
- AND the edge's guard answers `resultType` required with two options
- WHEN a reader asks for the available actions
- THEN the edge lists `resultType` as required with those two options

#### Scenario: a field the edge does not declare is not offered
@e2e exclude a server-side rule (available actions omit a guard-answered field the edge does not declare) with no screen of its own; asserted by PHPUnit

- GIVEN the guard answers a field `secret` the edge does not declare
- WHEN a reader asks for the available actions
- THEN the edge does not list `secret`

## Cross-References
- **rbac-scopes** — RBAC checks are applied by `PermissionHandler` at the start of every pipeline stage
- **schema-hooks** — schema hooks fire via event dispatcher after each successful save
- **audit-trail-immutable** — `AuditHandler` records every mutation as an immutable audit trail entry
- **linked-entity-types** — `RelationHandler` and `RelationCascadeHandler` resolve and cascade linked entity relations
- **faceting-configuration** — `FacetHandler` builds facet aggregations from queried object sets
- **zoeken-filteren** — `SearchQueryHandler` and `QueryHandler` translate search parameters into database queries

### Requirement: ObjectTransitionedEvent carries the register and schema slugs by default

`ObjectTransitionedEvent` documents its `register` and `schema` as slugs. The
transition engine SHALL advertise the slugs unless the instance sets the
app-config key `transition_event_slug_contract` to `no`, in which case it
SHALL advertise the numeric ids as before. A slug that does not resolve, or is
empty, SHALL fall back to the id; a move never fails on the lookup. On upgrade
the repair step `AdoptTransitionEventSlugContract` SHALL write `yes` on an
instance that never set the key, saying in the upgrade output how to opt out,
and SHALL leave a set value unchanged (Ruben, 8 Dec 2026, #4075).

#### Scenario: An instance that never chose gets slugs
@e2e exclude a background listener (ObjectTransitionedEvent carries register and schema slugs by default) with no screen of its own; asserted by PHPUnit
- **GIVEN** an instance without `transition_event_slug_contract`
- **WHEN** an object of register `zaken`, schema `zaak` transitions
- **THEN** the event carries `zaken` and `zaak`

#### Scenario: An instance that opted out keeps the ids
@e2e exclude a background listener (ObjectTransitionedEvent carries numeric ids after an opt-out) with no screen of its own; asserted by PHPUnit
- **GIVEN** `transition_event_slug_contract` is `no`
- **WHEN** an object transitions
- **THEN** the event carries the numeric register and schema ids

#### Scenario: The upgrade writes the default down once
@e2e exclude a database migration rule (the repair step writes the slug default once) with no screen of its own; asserted by PHPUnit
- **GIVEN** an instance without the key
- **WHEN** the repair step runs
- **THEN** the key is `yes` and the output names the opt-out command
- **AND** a second run, or an instance that set `no`, changes nothing

### Requirement: A system-owned property is written only by the backend

A schema property MAY declare `"x-openregister-system-owned": true` for a value
that only the backend writes: a lifecycle state a transition moves, an actor stamp,
a counter a job maintains, a value a flow derives. A write through the object API
(create, update, patch, by id or by key) SHALL be refused with the object API's
400, carrying a violation `{property, rule: 'systemOwned', message}`, when it sets
such a property on create or changes it on update, whoever the caller is,
administrators included. Sending back the value the property already has is not a
change. Every other write SHALL write it freely: a flow, a transition, a job, a
command, and every save that the client's own save causes (a cascade, a flow fired
by the save's event). Unlike `readOnly`, the backend needs no elevation to write it;
unlike property `authorization`, an administrator cannot bypass it. Decision
(#2644/#3596, 8 Dec 2026): new keyword `x-openregister-system-owned`.

#### Scenario: A client cannot publish a decision by writing the field
@e2e exclude a server-side rule (an object API write of a systemOwned property is refused with 400) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `isPublished` is system-owned and a stored decision with `isPublished: false`
- **WHEN** an administrator updates the decision through the object API with `isPublished: true`
- **THEN** the write MUST be refused with 400 and a `systemOwned` violation on `isPublished`

#### Scenario: A client sends the object back unchanged
@e2e exclude an HTTP contract (an object update echoing a systemOwned property's stored value succeeds) with no screen of its own; the API check is Newman's job
- **WHEN** a client updates the title and sends `isPublished` with its stored value
- **THEN** the write MUST succeed

#### Scenario: A flow publishes the decision
@e2e exclude a server-side rule (a flow or a caused save may write a systemOwned property) with no screen of its own; asserted by PHPUnit
- **WHEN** a flow, or a save caused by the client's save, writes `isPublished: true`
- **THEN** the write MUST succeed

### Requirement: A consuming app asks whether a create keeps its state

OpenRegister SHALL answer `LifecycleStatesQueryInterface::isKeepingStates()`
with true while an operation runs inside `LifecycleStatesKeeperInterface::keepingStates()` (including the
administrator's historic register import) and with false otherwise, so a
consuming app's own create-side listener can leave the state a historic import
carries. Asking SHALL NOT open a scope or lift any check.

#### Scenario: An app's create stamp leaves a historic row alone
@e2e exclude a PHP kernel contract with no screen of its own; asserted by PHPUnit (LifecycleStatesKeeperTest)

- **GIVEN** an operation running inside `keepingStates()`
- **WHEN** an app's create listener asks `isKeepingStates()`
- **THEN** the answer SHALL be true, and after the operation it SHALL be false

#### Scenario: Asking opens nothing
@e2e exclude a PHP kernel contract with no screen of its own; asserted by PHPUnit (LifecycleStatesKeeperTest)

- **GIVEN** no operation running inside `keepingStates()`
- **WHEN** an app asks `isKeepingStates()`
- **THEN** the answer SHALL be false and no create keeps its state because of the question

### Requirement: An update cannot clear a required property that has a default

A property that is in the schema's `required` list, or carries `required: true` itself, and declares a `default` MUST NOT be cleared by an update. On create, an empty value still means "use the default". On update, a value sent as `null` or as an empty string is refused with a validation error that names the property, and a property left out of the update keeps its stored value.

#### Scenario: An update sends an empty string for a required property with a default
@e2e exclude a server-side rule with no screen of its own; asserted by phpunit:Service\Object\SaveObject\PropertyDefaultsClearedRequiredTest::testARequiredPropertyWithADefaultSentAsAnEmptyStringIsNamed
- **GIVEN** a schema whose `required` list names `status` and whose `status` has a `default`
- **WHEN** an object is updated with `status` sent as an empty string
- **THEN** the update is refused and the message names `status`

#### Scenario: An update sends null for a required property with a default
@e2e exclude a server-side rule with no screen of its own; asserted by phpunit:Service\Object\SaveObject\PropertyDefaultsClearedRequiredTest::testARequiredPropertyWithADefaultSentAsNullIsNamed
- **GIVEN** the same schema
- **WHEN** an object is updated with `status` sent as null
- **THEN** the update is refused and the message names `status`

#### Scenario: An update leaves the property out
@e2e exclude a server-side rule with no screen of its own; asserted by phpunit:Service\Object\SaveObject\PropertyDefaultsClearedRequiredTest::testAPropertyLeftOutIsNotNamed
- **GIVEN** the same schema
- **WHEN** an object is updated without `status`
- **THEN** the update is accepted and `status` keeps its stored value
