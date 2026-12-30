---
status: done
---

# register-service-extensions Specification

## Purpose
Exposes serialized `RegisterService` query methods (`searchRegistersSerialized` and `findSerialized`) that apply `_extend` transformations so DI callers get the same payload as the `RegistersController::index()` endpoint. Supports expanding schema IDs into full schema objects and attaching per-schema `@self.stats` object counts, while retaining orphan schema IDs in place on hydration failure, ignoring unknown `_extend` keys silently, and keeping the `Register` entity's serialization ID-only. The expansion logic moves out of the controller into a dedicated `RegisterSerializer` under the `OCA\OpenRegister\Service\Serializer` namespace.

## Requirements

### Requirement: RegisterService SHALL expose serialized query methods that honor `_extend`

`RegisterService` MUST provide `searchRegistersSerialized(RegisterSearch, ...)` and `findSerialized($id, ...)` methods that return arrays of register data with all requested `_extend` transformations applied. These methods MUST produce the same per-register payload that the `RegistersController::index()` endpoint returns for equivalent inputs, with one documented exception: orphan schema IDs are retained (see "Missing schema ID" requirement below).

The entity-returning methods `findAll()` and `find()` MUST keep their current signatures and entity return types; `_extend` has no effect when called through them (it is declared for signature compatibility only).

#### Scenario: DI caller requests expanded schemas

- **GIVEN** a register with schema IDs `[1, 2, 3]` persisted in the database
- **WHEN** a DI caller invokes `$registerService->searchRegistersSerialized(new RegisterSearch(query: ListQuery::unbounded(), extend: ['schemas']))`
- **THEN** the returned array's `schemas` field MUST contain three schema objects (each with `id`, `title`, and the other fields `Schema::jsonSerialize()` produces), not an array of IDs
- **AND** each schema object MUST be retrieved via `SchemaMapper::find()` with `_multitenancy: false`
- @e2e exclude {no screen: RegisterService::searchRegistersSerialized() expanding schema ids is a PHP contract for DI callers, no page in src/ calls it or shows its return value; asserted by RegisterServiceSerializedGoldenTest::testSearchRegistersSerializedPassesTheQueryThroughAndCountsPerRegister and RegisterServiceSerializedGoldenTest::testFindSerializedWithStatsCountsLiveTablesAndSkipsOrphans and RegisterSerializerTest::testExtendSchemasReplacesIdsWithObjects}

#### Scenario: DI caller omits `_extend`

- **WHEN** a DI caller invokes `$registerService->searchRegistersSerialized(new RegisterSearch(ListQuery::unbounded()))` (no `_extend`)
- **THEN** the returned array's `schemas` field MUST be the ID array exactly as produced by `Register::jsonSerialize()` — no expansion applied
- **AND** no additional database queries (beyond the register fetch) MUST be issued
- @e2e exclude {no screen: RegisterService::searchRegistersSerialized() without _extend is a PHP DI-caller contract and its query count is invisible in the browser; asserted by RegisterSerializerTest::testNoExtendKeepsSchemasAsIds and RegisterSerializerStatsCharacterisationTest::testSerializeManyWithoutExtendKeepsIds and RegisterServiceFindAllGoldenTest::testSearchRegistersSerializedHandsTheMapperTheQuery}

#### Scenario: Entity-returning `findAll` is unaffected

- **WHEN** any caller invokes `$registerService->findAll(_extend: ['schemas'])`
- **THEN** the method MUST return `Register[]` entities as before
- **AND** calling `->jsonSerialize()` on each entity MUST return schemas as an ID array (no expansion)
- @e2e exclude {no screen: RegisterService::findAll() returning Register entities is a PHP return-type contract with no UI surface; asserted by RegisterServiceTest::testFindAllDefault and RegisterSerializerTest::testEntityJsonSerializeRemainsIdOnly}

### Requirement: `schemas` extension SHALL replace schema IDs with full schema objects

When `_extend` contains the string `'schemas'`, the serializer MUST replace each schema ID on each serialized register with the corresponding full schema object retrieved from `SchemaMapper`. The ordering of entries in the output `schemas` array MUST match the ordering of IDs on the register entity. The `properties` field of each schema MUST be preserved — the serializer MUST NOT strip it.

#### Scenario: Schema expansion preserves order and shape

- **GIVEN** a register with schemas `[10, 20]`, where schema 10 and schema 20 both exist
- **WHEN** the serializer is invoked with `_extend: ['schemas']`
- **THEN** the output `schemas` MUST be `[<schema-10-json>, <schema-20-json>]` in that order
- **AND** each element MUST equal `$schemaMapper->find($id, _multitenancy: false)->jsonSerialize()`
- **AND** the `properties` field of each schema MUST be present in the output
- @e2e exclude {no screen: RegisterSerializer's array order and per-schema jsonSerialize shape is a payload contract no page in src/ displays as such; asserted by RegisterSerializerTest::testExtendSchemasReplacesIdsWithObjects and RegistersControllerIndexGoldenTest::testIndexMatchesTheRecording}

#### Scenario: Register with empty schemas array

- **GIVEN** a register with `schemas = []`
- **WHEN** the serializer is invoked with `_extend: ['schemas']`
- **THEN** the output `schemas` MUST be an empty array
- **AND** no calls to `SchemaMapper::find()` MUST be made
- @e2e exclude {no screen: RegisterSerializer skipping SchemaMapper::find() for an empty schemas list is a mapper-call contract with no visible outcome; asserted by RegisterSerializerTest::testEmptySchemasArrayResultsInEmptyOutput}

### Requirement: Missing schema ID SHALL be retained in place, not dropped

When `SchemaMapper::find()` throws `DoesNotExistException` for a schema ID referenced by a register, the serializer MUST keep the original ID in its original position within the output `schemas` array, producing a mixed array of objects and IDs. This diverges from `RegistersController::index()`'s pre-refactor behavior, which dropped the missing schema; the new behavior aligns with OpenRegister's established "preserve original identifier on hydration failure" convention (e.g. `RenderObject` preserves the UUID when cache lookup fails). The wire-format implications for typed JSON consumers are documented in the proposal and changelog.

The serializer MUST log a warning via the injected `LoggerInterface` with the failed schema ID in context.

#### Scenario: Orphan schema ID is preserved

- **GIVEN** a register with schemas `[10, 999, 20]`, where schema 10 and schema 20 exist but schema 999 has been deleted
- **WHEN** the serializer is invoked with `_extend: ['schemas']`
- **THEN** the output `schemas` MUST equal `[<schema-10-json>, 999, <schema-20-json>]` — the missing ID preserved in its original position
- **AND** a warning MUST be logged with the failing schema ID (`999`) in context
- **AND** no exception MUST propagate to the caller
- @e2e exclude {no screen: RegisterSerializer retaining an unresolvable schema id and logging a warning happens server-side, and RegisterDetail.vue drops ids it cannot fetch so no page shows the retained id; asserted by RegisterSerializerTest::testOrphanIdIsRetainedAtOriginalPosition and RegisterServiceSerializedGoldenTest::testFindSerializedWithStatsCountsLiveTablesAndSkipsOrphans}

#### Scenario: ID type is preserved for orphan schemas

- **GIVEN** a register with schemas `["uuid-abc-123", 20]`, where the UUID-referenced schema cannot be resolved
- **WHEN** the serializer is invoked with `_extend: ['schemas']`
- **THEN** the output `schemas` MUST equal `["uuid-abc-123", <schema-20-json>]` — the orphan entry retains its original type (string UUID stays a string; numeric ID stays numeric)
- @e2e exclude {no screen: RegisterSerializer keeping a string orphan id as a string is a JSON type contract no page in src/ renders; asserted by RegisterSerializerTest::testOrphanStringIdRetainsItsType}

### Requirement: `@self.stats` extension SHALL attach per-schema object counts to expanded schemas only

When `_extend` contains both `'schemas'` and `'@self.stats'`, each *successfully expanded* schema object in the output MUST receive a `stats.objects.total` field populated from `RegisterService::getSchemaObjectCounts()`. Expanded schemas not present in the counts result MUST receive `stats.objects.total = 0` (matching the current controller behavior). Orphan schema IDs (the bare-ID entries retained per the previous requirement) MUST NOT be augmented — they remain bare IDs.

Stats MUST be pre-computed by `RegisterService` before being passed to the serializer, so that the serializer itself does not depend on `RegisterService` (avoiding circular DI).

#### Scenario: Stats are attached to expanded schemas

- **GIVEN** a register with schemas `[10, 20]`, where schema 10 has 5 objects and schema 20 has 0 objects
- **WHEN** the serializer is invoked with `_extend: ['schemas', '@self.stats']`
- **THEN** the output schema with `id: 10` MUST have `stats.objects.total == 5`
- **AND** the output schema with `id: 20` MUST have `stats.objects.total == 0`
- @e2e exclude {serializer output with no screen of its own; asserted by RegisterSerializerTest::testStatsExtendAttachesPerSchemaTotals (phpunit)}

#### Scenario: Stats are NOT attached to orphan IDs

- **GIVEN** a register with schemas `[10, 999]`, where schema 10 exists and schema 999 does not
- **WHEN** the serializer is invoked with `_extend: ['schemas', '@self.stats']`
- **THEN** the output MUST be `[<schema-10-json-with-stats>, 999]` — the orphan entry is still a bare ID with no stats attached
- @e2e exclude {no screen: RegisterSerializer leaving orphan schema ids bare needs a register referencing a deleted schema row, which no page in src/ can create or show; asserted by RegisterSerializerTest::testStatsAreNotAttachedToOrphanIds}

#### Scenario: `@self.stats` without `schemas` has no effect on schemas

- **WHEN** the serializer is invoked with `_extend: ['@self.stats']` (no `'schemas'`)
- **THEN** the `schemas` field MUST remain an ID array (not expanded, not annotated)
- **AND** no schema-level stats MUST be attached
- @e2e exclude {no screen: RegisterSerializer leaving schema ids unexpanded for _extend=@self.stats alone is an API parameter contract with no page of its own; asserted by RegisterSerializerTest::testStatsAloneHasNoEffectOnSchemas}

### Requirement: Unknown `_extend` keys SHALL be ignored silently

The serializer MUST accept any string values in `_extend` without error. Keys that are not recognized (anything other than `'schemas'` and `'@self.stats'`) MUST be silently ignored — no exception, no log entry. This matches the current `RegistersController::index()` behavior.

#### Scenario: Unknown key does not affect output

- **WHEN** the serializer is invoked with `_extend: ['schemas', 'nonexistent-key']`
- **THEN** the output MUST be identical to `_extend: ['schemas']`
- **AND** no warning or error MUST be emitted
- @e2e exclude {no screen: RegisterSerializer ignoring unknown _extend keys is an API parameter contract no page in src/ sends; asserted by RegisterSerializerTest::testUnknownExtendKeyIsIgnoredSilently}

### Requirement: Controller SHALL delegate `_extend` handling to the service

`RegistersController::index()` MUST obtain its final response body via `RegisterService::searchRegistersSerialized(...)` (or the equivalent injected serializer path). The controller MUST NOT contain inline schema-expansion logic or inline per-schema stats loops.

#### Scenario: HTTP endpoint response shape is preserved for the happy path

- **GIVEN** a set of registers whose schema references all resolve successfully, and a request `GET /api/registers?_extend=schemas&_extend=@self.stats`
- **WHEN** the endpoint is called before and after this refactor
- **THEN** the JSON response body MUST be byte-equal (same keys, same ordering, same values) for identical database state
- @e2e exclude {no screen: byte-equality of the RegistersController::index() JSON body is a wire-format contract, not something a page displays; asserted by RegistersControllerIndexGoldenTest::testIndexMatchesTheRecording}

#### Scenario: HTTP endpoint response diverges only on orphan schema IDs

- **GIVEN** a register referencing a schema ID that has been deleted from the database
- **WHEN** `GET /api/registers?_extend=schemas` is called
- **THEN** the response's `schemas` array MUST contain the orphan ID in its original position
- **AND** pre-refactor behavior (dropping the orphan) MUST NOT be restored — this change is permanent
- @e2e exclude {no screen: the orphan id kept in the RegistersController::index() schemas array is wire format that RegisterDetail.vue drops after a failed fetch, so no page shows it; asserted by RegistersControllerTest::testIndexWithExtendSchemasSkipsMissingSchema}

#### Scenario: Controller contains no expansion logic

- **WHEN** `RegistersController::index()` is inspected after the refactor
- **THEN** it MUST NOT directly call `SchemaMapper::find()` for schema expansion
- **AND** it MUST NOT iterate over register arrays to mutate their `schemas` field
- **AND** per-schema stats attachment logic MUST live in the serializer, not the controller
- @e2e exclude {code structure with no screen of its own; asserted by RegistersControllerIndexGoldenTest::testTheControllerContainsNoExpansionLogic (no SchemaMapper::find() from the controller, every index case) and testTheControllerWritesNoSchemasField (phpunit)}

### Requirement: Register entity contract SHALL remain ID-only

`Register::jsonSerialize()` MUST continue to serialize `schemas` as an array of IDs (ints or strings). This spec change MUST NOT modify the entity's `jsonSerialize()` behavior.

#### Scenario: Direct entity serialization returns IDs

- **GIVEN** a Register entity with schemas `[10, 20]`
- **WHEN** `$register->jsonSerialize()` is called directly
- **THEN** the `schemas` field in the result MUST be `[10, 20]` (or the string-form equivalents)
- **AND** the result MUST NOT contain expanded schema objects
- @e2e exclude {no screen: Register::jsonSerialize() returning schema ids is a PHP entity contract with no UI surface; asserted by RegisterSerializerTest::testEntityJsonSerializeRemainsIdOnly}

### Requirement: Serializer SHALL live in a dedicated namespace

The entity serializer introduced by this change MUST live under `lib/Service/Serializer/` (consistent with the existing subfolder convention in `lib/Service/`: `Archival/`, `Chat/`, `Configuration/`, `Edepot/`, `File/`). The namespace MUST be `OCA\OpenRegister\Service\Serializer`. This establishes a stable home for future entity serializers (`SchemaSerializer`, `ObjectSerializer`, etc.).

#### Scenario: RegisterSerializer is placed in the Serializer namespace

- **WHEN** the new serializer class is created
- **THEN** its filesystem path MUST be `lib/Service/Serializer/RegisterSerializer.php`
- **AND** its fully-qualified class name MUST be `OCA\OpenRegister\Service\Serializer\RegisterSerializer`
- @e2e exclude {no screen: the OCA\OpenRegister\Service\Serializer\RegisterSerializer class location is code structure, not behaviour; asserted by C03MiscInterfaceBindingsTest::testTheClassImplementsItsInterface}

### Requirement: The registers list with stats reads its schemas and audit totals once

A list of registers asked with `_extend[]=schemas` and `_extend[]=@self.stats`
SHALL read the schemas of its registers once per request, for the per-schema
object counts and the schema expansion alike. For an administrator it SHALL read
the audit totals of its registers with one grouped query. When that query fails,
each register SHALL be counted on its own. The answer SHALL be the same as before.

#### Scenario: The registers page on a fleet install reads schemas once
- **GIVEN** 35 registers with 529 schemas
- **WHEN** an administrator lists the registers with schemas and stats
- **THEN** the schemas SHALL be read once, not twice
- **AND** the audit totals SHALL come from one statement, not one per register
- @e2e exclude {read counts have no screen; covered by RegisterSerializerWarmCacheTest, RegistersControllerTest and the live byte comparison}

#### Scenario: a non-admin lists the registers with stats
- **WHEN** a signed-in non-admin lists the registers with stats
- **THEN** no audit trail SHALL be read and each register's audit totals SHALL be zero
- @e2e exclude covered by tests/Unit/Controller/RegistersControllerTest.php::testIndexWithSelfStatsReadsNoAuditTrailForANonAdmin (phpunit)

### Requirement: The registers boot read carries schema ids with their object totals

A list of registers asked with `_extend[]=@self.stats` and `_extend[]=@self.schemaStats`
(without `schemas`) SHALL keep each register's schema ids as ids and SHALL add a
`schemaStats` map from each schema id the batched schema read resolved to
`{objects: {total}}`, the same total the expanded read attaches to that schema. The
register `stats` block SHALL be the one the expanded read with `@self.stats` returns.
`@self.schemaStats` without `@self.stats`, or together with `schemas`, SHALL change
nothing. OpenRegister's own pages SHALL read the registers this way and put the schemas
in place from the schema list they read in the same wave; when that list does not hold
a schema a register names (one hidden from the reader, or an orphan id), or either read
fails, they SHALL read the expanded list instead, so the register list they hold is the
same as before.

#### Scenario: The registers boot on a fleet install carries schema ids
- **GIVEN** 32 registers with 397 schemas
- **WHEN** an OpenRegister page boots
- **THEN** the register read SHALL carry schema ids and their totals instead of every schema in full
- **AND** the register list the page holds SHALL equal the expanded read's
- @e2e exclude {a transport change with no screen of its own; covered by RegistersControllerIndexGoldenTest, registerSchemaJoin.spec.js and the live answer comparison}

#### Scenario: a register names a schema the reader's schema list does not hold
- **WHEN** a register lists a schema id that is not in the schema list
- **THEN** the page SHALL read the registers with `_extend[]=schemas` and `_extend[]=@self.stats`
- @e2e exclude a client-side store read with no screen of its own; asserted by jest:src/store/modules/registerSchemaJoin.spec.js 'reads the expanded list when a schema is not in the schema list'
