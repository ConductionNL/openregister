# objects-crud Specification

## Purpose
Create, read, update, delete and list objects through the objects API, with list limits clamped and the total count optional, so a list call stays bounded.

## Requirements

### Requirement: List page size is bounded by a hard maximum

Every object list/search endpoint SHALL clamp a client-supplied NUMERIC `_limit`
to a hard maximum. A number above the maximum SHALL be reduced to the maximum;
it SHALL NOT cause the server to load an arbitrarily large result set.

The bound SHALL be escapable only by an EXPLICIT unlimited request (see "`_limit`
supports an explicit unlimited value"). An oversized number is not such a
request: it is a caller who has not considered the size of the result set, and
the clamp exists for exactly that caller.

#### Scenario: Oversized limit is clamped

- **WHEN** a client requests a list with `_limit` far above the maximum (e.g.
  `_limit=1000000`)
- **THEN** at most `MAX_PAGE_SIZE` rows are loaded and returned
- @e2e exclude {no screen, a list API bound; asserted by QueryHandlerLimitClampTest::testOversizedLimitIsClampedToMax and MagicUnionPageClauseTest::testLimitClause}

#### Scenario: An explicit unlimited is not clamped

- **WHEN** a client requests a list with `_limit=false`
- **THEN** no `LIMIT` is applied and every matching row is returned
- @e2e exclude {no screen, a list API bound; asserted by MagicMapperSequentialPagingTest::testAnExplicitUnlimitedReturnsEveryRow and MagicUnionPageClauseTest::testBatchQueryKeepsAnUnlimitedQueryUnlimited}

#### Scenario: Every multi-schema path has the same bound

- **WHEN** a multi-schema search with `_limit` above the maximum runs on the
  sequential path (one table, or a query the UNION cannot express)
- **THEN** at most `MAX_PAGE_SIZE` rows are loaded per table and returned, as on
  the UNION path
- **AND** the response reports `MAX_PAGE_SIZE` as its `limit`, so a client paging
  by that number reaches every row
- @e2e exclude {no screen, mapper path; asserted by MagicMapperSequentialPagingTest::testAnOversizedLimitIsBoundedLikeTheUnion and MagicMapperSequentialPagingTest::testALaterPageOfAnOversizedLimitContinuesAtTheBound}

### Requirement: `_limit` supports an explicit unlimited value

`_limit` SHALL accept `false`, `null`, `0`, `all`, `unlimited` and `none` (any
case) to mean "no limit", and every read path SHALL agree on that meaning.

A value that is not a usable row count — a non-numeric string, or a negative
number — SHALL be treated as unlimited rather than as zero. It SHALL NOT
produce an empty result set.

Rationale: before this requirement the same `_limit=0` meant three different
things depending on which path served the request (no rows on the single-schema
path, one row on the cross-schema path, the provider default against an
external database), and `(int)"abc"` was `0`, so a typo returned a confidently
empty list with HTTP 200.

#### Scenario: Explicit unlimited returns every row

- **WHEN** a client requests a list with `_limit=false` (or `0`, or `all`)
- **THEN** the query carries no `LIMIT` clause
- **AND** every matching row is returned
- @e2e exclude {no screen, a list API parameter; asserted by MagicMapperSequentialPagingTest::testAnExplicitUnlimitedReturnsEveryRow and QueryLimitTest::testUnlimitedSpellings}

#### Scenario: An unusable limit does not empty the result set

- **WHEN** a client requests a list with `_limit=abc` or `_limit=-5`
- **THEN** the value is treated as unlimited
- **AND** the response is NOT an empty list
- @e2e exclude {no screen, a list API parameter; asserted by QueryLimitTest::testNonNumericStringsDoNotBecomeZero and QueryLimitTest::testZeroAndNegativeMeanUnlimited}

### Requirement: The total-count query is optional

A client SHALL be able to request a list without the total count. When the total
is opted out, the endpoint SHALL NOT execute the COUNT query and SHALL return
`total: null`.

#### Scenario: Count can be skipped

- **WHEN** a client requests a list with `_count=false`
- **THEN** no COUNT query is executed
- **AND** the response reports `total: null`
- @e2e exclude {no screen, a list API flag; asserted by ObjectsControllerCoverageTest::testIndexMagicMapperCountFalseSkipsTheCount}

#### Scenario: Default behaviour includes the total

- **WHEN** a client requests a list without the count flag
- **THEN** the total is computed and returned as before
- @e2e exclude {no screen, list API response shape; asserted by ObjectsControllerCoverageTest::testIndexMagicMapperResponseShape}

### Requirement: Partial object updates are protected against lost updates

A partial update (PATCH) of an object SHALL apply optimistic concurrency
control. The object's version captured at read time SHALL be asserted at write
time; if the persisted object changed since it was read, the update SHALL be
rejected with HTTP 409 Conflict rather than overwriting the concurrent change.

#### Scenario: Concurrent PATCHes do not lose data

- **WHEN** two clients read the same object version and each PATCHes a different
  field
- **AND** the first PATCH commits successfully
- **THEN** the second PATCH is rejected with HTTP 409
- **AND** the first client's field is not overwritten or lost
- @e2e exclude {no screen sends an expected version; asserted by ObjectsControllerPatchConcurrencyTest::testPatchReturns409WhenExpectedUpdatedIsStale}

#### Scenario: Conditional update via If-Match

- **WHEN** a client sends a PATCH with an `If-Match` value that no longer matches
  the object's current version
- **THEN** the request is rejected with HTTP 409 and the current version is
  reported
- @e2e exclude {an HTTP header, no screen; asserted by ObjectsControllerVersionConflictGoldenTest::testPlainRefusalMatchesTheRecording and VersionClaimIfMatchTest::testAQuotedIfMatchDateIsNormalised}

#### Scenario: Non-conflicting PATCH succeeds

- **WHEN** a client PATCHes an object whose version has not changed since it was
  read
- **THEN** the update is applied and a new version/etag is returned
- @e2e exclude {no screen sends an expected version; asserted by ObjectsControllerPatchConcurrencyTest::testPatchSucceedsWhenExpectedUpdatedMatches}

### Requirement: List/search relation resolution is batched, not per-row

When rendering a page of objects with `_extend`, related objects SHALL be
preloaded in a bounded number of queries for the whole page, not fetched
per row. The list/search render path SHALL use the same batch-preload used by
`renderEntities()`.

#### Scenario: Extended list does not N+1

- **WHEN** a client requests a page of objects with `_extend` on a relation
- **THEN** the related objects are fetched in O(1) batched queries for the page
- **AND** the number of relation queries does not grow with the page size

### Requirement: Schema-derived and request-invariant values are computed once

Schema-derived and request-invariant values SHALL be computed once per
schema/request and reused across all objects processed in that pass. This
includes property-authorization presence, computed-property presence, the cleaned
validation schema, the compiled validator, and the current user's group ids and
admin status. The prepared validation schema SHALL be cached keyed by schema id
AND schema version, so a schema update (version bump) always produces a fresh
preparation and stale prepared schemas are never served.

#### Scenario: Wide-schema list does per-schema work once

- **WHEN** a page of N objects of one schema is rendered
- **THEN** each schema-derived value is computed once, not N times
- **AND** the current user's group ids are resolved once for the request

#### Scenario: Bulk validation reuses one validator

- **WHEN** many objects of one schema are validated in a bulk operation
- **THEN** the cleaned schema and the validator/format resolvers are constructed
  once, not per object
- @e2e exclude {internal cache, nothing on screen; asserted by ValidateObjectMemoizationTest::testRepeatValidationReusesPreparedSchemaAndValidator}

#### Scenario: Schema version bump invalidates the prepared-schema cache

- **GIVEN** objects were validated against schema version 1.0.0 in this request
- **WHEN** the same schema id is presented at version 2.0.0 (e.g. a new required property)
- **THEN** the preparation pipeline runs again for the new version
- **AND** validation enforces the new version's rules
- @e2e exclude {internal cache, nothing on screen; asserted by ValidateObjectMemoizationTest::testVersionBumpCreatesFreshCacheEntry}

### Requirement: Field selection narrows the SQL projection

When a request specifies `_fields`, the database query SHALL select only those
columns plus the metadata columns required for hydration, rather than selecting
all property columns and trimming in PHP.

#### Scenario: Narrow field request transfers few columns

- **WHEN** a client requests `_fields=id,name`
- **THEN** the generated SQL selects only those fields plus required metadata
  columns

### Requirement: Preserve JSON object key order on write and read (REQ-OBJ-KO-01)

The object create/update path MUST preserve the insertion order of keys within
any JSON object-typed property exactly as submitted, through validation,
storage, and read-back. The write path MUST NOT reorder,
alphabetise, or canonicalise object keys; default values for absent keys MUST be
appended after the submitted keys without reordering existing ones. The read
serializer MUST return object keys in stored order. Preserving key order MUST
NOT alter the PUT-semantic carry-forward of unchanged fields.

**Limit on PostgreSQL (#1720, decision 8 Dec 2026).** On PostgreSQL a JSON
object is stored as `jsonb`, which keeps keys in its own order (shorter keys
first, then byte order), not the order submitted. OpenRegister does not work
around this. A property whose order carries meaning (rules, steps, a ranked
list) MUST be modelled as an array of objects, for example
`[{"key": "beta", "value": "x"}, {"key": "alpha", "value": "y"}]`; consumers
MUST NOT rely on object key order. The scenarios below hold for MySQL, MariaDB
and SQLite, whose JSON columns keep the submitted text.

#### Scenario: Drag-reorder persists across save

- **GIVEN** an object with an object-keyed property `{ "a": 1, "b": 2, "c": 3 }`
- **WHEN** the client reorders it to `{ "c": 3, "b": 2, "a": 1 }` and PUTs the
  object
- **THEN** reading the object back returns the keys in the order
  `c`, `b`, `a`
- **AND** a sibling property that was not changed retains its value.
- @e2e exclude {no screen reorders object keys, and the e2e stack runs PostgreSQL where jsonb does not keep key order (see the limit above); asserted by ObjectKeyOrderRoundTripTest::testADragReorderPersistsAndAnUnchangedSiblingKeepsItsValue and SaveObjectKeyOrderPreserveTest::testDragReorderSurvivesThePreparedUpdate}

#### Scenario: No implicit reordering

- **WHEN** an object with an object-keyed property is saved unchanged
- **THEN** the stored and returned key order is identical to the submitted
  order, with no alphabetisation or canonicalisation applied.
- @e2e exclude {no screen saves object keys, and the e2e stack runs PostgreSQL where jsonb does not keep key order (see the limit above); asserted by SaveObjectKeyOrderPreserveTest::testUnchangedSaveDoesNotReorder (an unchanged save keeps z, m, a) and ObjectKeyOrderRoundTripTest::testSubmittedKeyOrderSurvivesSaveAndRead (stored and read back through MagicMapper in the submitted order, nested keys too)}

### Requirement: REQ-ATOMIC-001 An atomic batch is written whole or not at all

A bulk save with `atomic: true` SHALL write every row or none. A refused row SHALL roll back the batch, the answer SHALL name its index and reason, and no event or webhook SHALL be sent for a rolled back batch.

#### Scenario: one bad row stops the batch

- **GIVEN** an atomic batch of three rows whose third fails validation
- **WHEN** a client posts it to the bulk endpoint
- **THEN** no row is stored, the answer names row index 2, and no webhook fires
- @e2e exclude no screen of its own; asserted by phpunit:Controller\BulkAtomicSaveTest::testOneBadRowStopsAnAtomicBatch

### Requirement: REQ-RFCE-001 The record form gives each declared field its own editor

The record form SHALL render a property with an `enum` (or a `oneOf` of constants) as a select of the declared values, a file property as a file picker, and a property of a register that declares languages as one input per language.

#### Scenario: an enum field is a choice list

- **GIVEN** a schema property `status` with enum `open`, `closed`
- **WHEN** a record editor opens the edit dialog of a record on /tables
- **THEN** the `status` field is a select offering `open` and `closed`, and saving sends the chosen value

#### Scenario: a translatable field has a tab per language

- **GIVEN** a register with languages `nl` and `en` and a schema property `title`
- **WHEN** a record editor opens the edit dialog
- **THEN** the `title` field shows an input for `nl` and one for `en`, and saving stores both variants

### Requirement: REQ-RFCE-002 A cell in the records list can be edited in place

A user with update rights on a record SHALL be able to edit a scalar field directly in its cell on the records list. The save SHALL use the same PATCH as the record form, and a refused save SHALL show the server message in the cell and keep the old value.

#### Scenario: a record editor fixes a value in the list

- **GIVEN** a records list on /tables showing a text column `reference`
- **WHEN** a record editor double clicks the cell, types a new value and presses Enter
- **THEN** the record is saved with the new value and the cell shows it

#### Scenario: a reader cannot edit

- **GIVEN** a user with read rights only
- **WHEN** they double click a cell
- **THEN** the record modal opens as before and no inline editor appears

### Requirement: A single-object read renders exactly once

The single-object read path (`GET .../objects/{register}/{schema}/{id}`) SHALL execute exactly one
render pass per response. The retrieval step (`ObjectService::find()`) MUST be able to return the
raw entity without rendering when the caller is itself the render site, while still performing
object retrieval, the cross-schema uuid fallback, the per-object read permission check, and AVG
read logging. Server-side writeOnly redaction and property read-authorization stripping MUST be
applied by that single render pass on the response path — never zero times, never twice.

#### Scenario: show() is the single render site

- **WHEN** a client requests a single object via the objects API
- **THEN** the controller obtains the raw entity without a render pass (`find(_render: false)`)
- **AND** renders it exactly once with the request's extend/filter/fields/unset parameters
- **AND** writeOnly properties are absent from the response body
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\ObjectsControllerCoverageTest::testShowFindsWithoutRenderAndRendersExactlyOnce

#### Scenario: Internal callers keep rendered reads

- **WHEN** any other caller invokes `ObjectService::find()` without the `_render` argument
- **THEN** the returned entity is rendered exactly as before this change
- @e2e exclude {internal callers, no screen; asserted by ObjectServiceTest::testFindDelegatesToGetHandlerAndRenders}

### Requirement: Single reads resolve inverse properties through the batched machinery

When a single-entity render extends an `inversedBy` property, the system SHALL resolve the
referencing objects through the same schema-targeted batched lookup the list path uses
(`findByRelationBatchInSchema` against the target schema's magic table), populating the inverse
relation cache and serving the properties from it. The preload MUST cover ALL of the schema's
inverse properties — not only the extended ones — because a single read resolves every inverse
property once any one of them is extended; a partial preload would silently empty the others in
the response. The generic cross-table reverse-reference scan (`findByRelation`) SHALL only run as
a resilience fallback when the batched preload cannot populate the cache (e.g. an unresolvable
target schema reference). For the extended inverse property, a single read MUST produce the same
value as a list read of the same object with the same extend.

#### Scenario: Single read uses the schema-targeted batch lookup

- **GIVEN** a schema with an `inversedBy` property and one referencing object in the target schema
- **WHEN** the object is rendered individually with the inverse property extended
- **THEN** the referencing object is found via the schema-targeted batched lookup
- **AND** no cross-table reverse-reference scan is executed
- @e2e exclude {internal lookup path, nothing on screen; asserted by RenderObjectCoverageTest::testSingleReadResolvesInversePropertiesViaBatchedPreloadLikeListRead}

#### Scenario: Single and list reads agree on the extended inverse property

- **WHEN** the same object is rendered once via the single-read path and once via the list path,
  both extending the same inverse property
- **THEN** both renders return an identical value for that inverse property
- @e2e exclude {API read comparison, no screen; asserted by RenderObjectCoverageTest::testSingleReadResolvesInversePropertiesViaBatchedPreloadLikeListRead}

#### Scenario: Non-extended inverse properties keep their resolved values on single reads

- **GIVEN** a schema with two `inversedBy` properties, each with a referencing object
- **WHEN** the object is rendered individually extending only one of the two inverse properties
- **THEN** the extended inverse property contains its referencing object
- **AND** the other inverse property is also populated with its referencing object — it is not
  emptied by the batched preload
- @e2e exclude {API read shape, no screen; asserted by RenderObjectCoverageTest::testSingleReadResolvesInversePropertiesViaBatchedPreloadLikeListRead}

### Requirement: uuid scope resolution is cached per request

The system SHALL keep a request-scoped cache of uuid → resolved (register, schema) contexts.
After a uuid has been resolved once in a request — directly or via the cross-schema fallback —
subsequent `find()` calls for that uuid SHALL target the resolved register/schema directly instead
of re-missing the caller-supplied stale scope and re-running the cross-table search. The cache MUST
NOT change fallback semantics: the first stale-scope read still resolves via the cross-table
fallback, a cache entry that no longer resolves is invalidated and falls back, and permission
checks run on every call.

#### Scenario: Repeated stale-scope read skips the cross-table scan

- **GIVEN** a uuid already resolved once in this request via the cross-schema fallback
- **WHEN** the same uuid is read again under the same stale register/schema scope
- **THEN** exactly one scoped lookup runs, targeting the object's true register and schema
- **AND** no cross-table search is executed
- @e2e exclude covered by tests/Unit/Service/ObjectServiceTest.php::testFindUsesUuidScopeCacheOnRepeatedStaleScopeLookups (phpunit; the second read under the stale scope makes exactly one lookup, scoped to the true register and schema)

#### Scenario: Stale cache entry falls back safely

- **GIVEN** a cached uuid scope whose object has since moved or been deleted
- **WHEN** the cached scoped lookup misses
- **THEN** the cache entry is invalidated and the existing cross-table fallback runs unchanged
- @e2e exclude {internal cache, nothing on screen; asserted by ObjectServiceTest::testFindInvalidatesUuidScopeCacheWhenCachedScopeMisses}

### Requirement: A refused write names the values that conflict (REQ-CSO-001)

When a write is refused for a version mismatch, the HTTP 409 body SHALL
list, for every conflicting property, the value the caller sent, the value
the caller read, and the value now stored, together with the actor and the
moment of the change that caused the refusal. A property SHALL be listed as
conflicting only when the caller changed it and another write changed it
since the caller read it.

#### Scenario: the second person is told what the first one wrote

- **GIVEN** two callers who read the same object, the first saving `status` and the second saving `status` and `summary`
- **WHEN** the second save is refused
- **THEN** the body lists `status` with the value sent, the value read and the value stored
- **AND** `summary` is not listed
- @e2e exclude {no screen sends an expected version or shows the 409 body; asserted by ConflictReportTest::testTheSecondPersonIsToldWhatTheFirstOneWrote}

#### Scenario: an untouched property is not a conflict

- **GIVEN** a caller whose write touches only `summary` and a concurrent write that changed `status`
- **WHEN** the caller's write is refused for the version mismatch
- **THEN** `status` is not listed as a conflicting property of that write
- @e2e exclude covered by tests/Unit/Service/Object/ConflictReportTest.php::testAnUntouchedPropertyIsNotAConflict (phpunit)

#### Scenario: the refusal names who changed it

- **GIVEN** a refused write
- **WHEN** the body is read
- **THEN** it names the actor and the moment of the change that caused the refusal
- @e2e exclude {no screen shows the 409 body; asserted by ConflictReportTest::testTheRefusalNamesTheActorAndTheMoment}

### Requirement: The conflict body discloses no more than a read would (REQ-CSO-002)

The conflict body SHALL be filtered by field-level security for the calling
principal. A conflicting property the caller may not read SHALL be named as
conflicting with no values attached.

#### Scenario: a restricted property conflicts without showing itself

- **GIVEN** a conflicting property restricted to a group the caller is not in
- **WHEN** the caller's write is refused
- **THEN** the property is named as conflicting
- **AND** no sent, read or stored value is present for it
- @e2e exclude covered by tests/Unit/Service/Object/ConflictReportTest.php::testARestrictedPropertyConflictsWithoutShowingItself (phpunit)

### Requirement: Every write path asserts the expected version (REQ-CSO-003)

The version assertion SHALL be made in the save pipeline, so that a full
replace asserts exactly as a partial update does. A write carrying an
expected version or an `If-Match` value that no longer matches SHALL be
refused with HTTP 409 and the conflict body. A write carrying neither SHALL
behave as it does today. A refused write SHALL leave an audit entry naming
the expected and the current version, the actor and the properties that
conflicted.

#### Scenario: a full replace from a stale read is refused

- **GIVEN** a caller who read an object, and a concurrent write that changed it
- **WHEN** the caller sends a full replace with the version they read
- **THEN** the write is refused with HTTP 409 and the conflict body
- **AND** the stored object is unchanged
- @e2e exclude {no screen sends an expected version; asserted by ObjectsControllerUpdateGoldenTest::testAStaleVersionIsRefused and ObjectVersionGuardRefusalTest::testAStaleClaimIsRefusedWithThePlainBody}

#### Scenario: a write without an expected version is unchanged

- **GIVEN** a client that sends no expected version and no `If-Match`
- **WHEN** it writes an object another caller changed
- **THEN** the write behaves exactly as before this change
- @e2e exclude {API contract, no screen; asserted by ObjectsControllerPatchConcurrencyTest::testPatchSucceedsWhenExpectedUpdatedIsOmitted and ObjectVersionGuardRefusalTest::testNoOrMatchingClaimPasses}

#### Scenario: the refusal is on the audit trail

- **GIVEN** a refused write
- **WHEN** the object's audit trail is read
- **THEN** it holds an entry naming the expected version, the current version and the actor
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Controller\Support\ConflictTrailRefusalRowTest::testARefusedWriteLeavesARowNamingBothVersionsAndTheActor (a stale `_expectedUpdated` answers 409 and stores one `refused` row on the object whose `changed` names `expectedUpdated` and `currentUpdated`, attributed to the signed-in user by id and display name)

### Requirement: A write can create or update by a declared key in one call

`POST /api/objects/{register}/{schema}` SHALL accept `_upsertOn=<constraint>` naming a uniqueness constraint the schema declares with action `refuse`, including the legacy `unique` key named by its properties joined with `+`. Open Register SHALL read that constraint's property values from the body and match them under the caller's RBAC and organisation. With no match it SHALL create the record and answer 201. With one match it SHALL update that record with the body and answer 200. With more than one match it SHALL write nothing and answer 409 listing the matches.

#### Scenario: an integration creates then updates a case by its number

- **GIVEN** schema `zaak` in register `zaken` declares the `refuse` constraint `zaaksleutel` over `gemeentecode` and `zaaknummer`, and holds no record with `0363` and `Z-2026-0042`
- **WHEN** a signed-in integration posts `{"gemeentecode": "0363", "zaaknummer": "Z-2026-0042", "omschrijving": "Kapvergunning"}` to `POST /api/objects/zaken/zaak?_upsertOn=zaaksleutel`
- **THEN** the response is 201 with the new record
- **AND WHEN** it posts the same key with `"omschrijving": "Kapvergunning Dorpsstraat"`
- **THEN** the response is 200, the same uuid is returned, and the record carries the new `omschrijving`
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Controller\ObjectsControllerUpsertOnKeyTest::testAKeyNobodyHoldsCreatesWith201 and Controller\ObjectsControllerUpsertOnKeyTest::testAHeldKeyUpdatesThatRecordWith200

#### Scenario: a key that matches two records writes nothing

- **GIVEN** two records in `zaak` that both carry `0363` and `Z-2026-0001`, left from before the constraint was declared
- **WHEN** a signed-in integration posts that key to `POST /api/objects/zaken/zaak?_upsertOn=zaaksleutel`
- **THEN** the response is 409 listing both uuids
- **AND** neither record changes
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Controller\ObjectsControllerUpsertOnKeyTest::testADuplicatedKeyIs409WithItsMatches

### Requirement: Only a declared refuse constraint can be the key

Open Register SHALL answer 400 when `_upsertOn` names no declared constraint, names a constraint with action `report`, or the body lacks a value for one of the constraint's properties. The answer SHALL name the problem and list the schema's `refuse` constraints. `_upsertOn` together with `_failIfExists` SHALL answer 400.

#### Scenario: an integration names a field instead of a constraint

- **GIVEN** schema `zaak` declares only the `refuse` constraint `zaaksleutel`
- **WHEN** a signed-in integration calls `POST /api/objects/zaken/zaak?_upsertOn=status`
- **THEN** the response is 400 with `refuseConstraints` `["zaaksleutel"]`
- **AND** no record is created or changed
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Controller\ObjectsControllerUpsertOnKeyTest::testAnUnknownKeyIs400ListingTheKeys

#### Scenario: a missing key value is named

- **GIVEN** the same schema
- **WHEN** a signed-in integration posts a body without `zaaknummer` to `POST /api/objects/zaken/zaak?_upsertOn=zaaksleutel`
- **THEN** the response is 400 naming `zaaknummer`
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Service\Object\UpsertOnKeyHandlerTest::testAMissingKeyValueIsRefusedNamingTheProperty

### Requirement: An upsert never reveals or changes a record the caller cannot see

Open Register SHALL answer 401 to `_upsertOn` on an anonymous request. When the key is held by a record the caller cannot read, it SHALL answer 409 naming the constraint and SHALL NOT include that record's uuid. When the caller can read the matched record but may not change it, it SHALL answer 403. When the lookup cannot run, it SHALL answer 503 and write nothing.

#### Scenario: an anonymous form cannot overwrite a case by guessing its key

- **GIVEN** a public form that posts anonymously to `POST /api/objects/zaken/zaak`
- **WHEN** the request adds `?_upsertOn=zaaksleutel`
- **THEN** the response is 401 and no record is created or changed
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Controller\ObjectsControllerUpsertOnKeyTest::testAnAnonymousUpsertIs401

#### Scenario: a key held in another organisation is not named

- **GIVEN** a record with key `0363` and `Z-2026-0042` that belongs to an organisation the caller is not a member of
- **WHEN** a signed-in integration of another organisation posts that key with `_upsertOn=zaaksleutel`
- **THEN** the response is 409 naming the constraint `zaaksleutel`
- **AND** the body carries no uuid
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Controller\ObjectsControllerUpsertOnKeyTest::testAnUnseenHolderIs409WithoutItsUuid

### Requirement: Concurrent upserts on one key produce one record

Open Register SHALL serialise upserts that carry the same register, schema, constraint and key values, so concurrent calls with one key create at most one record and update it for the rest. Upserts with different keys SHALL NOT wait on each other. A call SHALL wait only a short, bounded time for the key; a call that cannot have the key in that time SHALL answer 503 with a `Retry-After` header and SHALL write nothing, so a burst never holds a worker for long and a client that retries gets 200.

#### Scenario: twelve synchronisation workers send the same new case

- **GIVEN** no record carries key `0363` and `Z-2026-0099`
- **WHEN** twelve signed-in workers post that key with `_upsertOn=zaaksleutel` at the same moment
- **THEN** one response is 201 and every other response is 200, or 503 with a `Retry-After` header
- **AND** `zaak` holds exactly one record with that key
- @e2e exclude backend upsert contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\UpsertOnKeyTwelveWorkersTest::testTwelveWorkersWithOneNewKeyCreateOnceAndUpdateTheRest (twelve upserts of one new key under the exclusive key lock: one create, eleven updates, one record; it runs the calls in turn, not in parallel) and Controller\ObjectsControllerUpsertOnKeyTest::testAKeyAnotherCallHoldsIs503WithRetryAfter (a call that cannot take the lock is 503 with Retry-After)

#### Scenario: a worker that cannot have the key in time is told when to retry

- **GIVEN** another call holds the key `0363` and `Z-2026-0099` for longer than the wait
- **WHEN** a signed-in worker posts that key with `_upsertOn=zaaksleutel`
- **THEN** the response is 503 with a `Retry-After` header
- **AND** nothing is written
- @e2e exclude backend upsert contract (HTTP status and key handling) with no screen of its own; asserted by phpunit:Controller\ObjectsControllerUpsertOnKeyTest::testAKeyAnotherCallHoldsIs503WithRetryAfter

### Requirement: A multi-schema search orders the same on every path

A search across more than one register and schema SHALL return its rows in
the same order, and cut the same pages, whether it runs as one UNION
statement or table by table (the path taken for `_aggregations`). The order
SHALL be the requested `_order` (including `@self.*` metadata keys, an
unknown one being ignored), else the search score when a search term is
given, and SHALL always end with the uuid ascending as the tiebreaker.

#### Scenario: an aggregating search pages like a plain one

- **GIVEN** two schemas whose objects are ordered by `title` ascending
- **WHEN** the same query is run with and without `_aggregations`, two rows per page
- **THEN** every page holds the same uuids in the same order on both paths
- @e2e exclude {path selection is internal to the mapper; covered by MagicMapperSequentialOrderTest}

#### Scenario: a field no schema has

- **GIVEN** a multi-schema search whose `_order` names `_foo`, or a property under another spelling than its own
- **WHEN** it runs
- **THEN** that field is left out, as on a search of one schema, and the search answers
- **AND** a property only some batches project orders those batches, and is null in the others
- @e2e exclude {a query rule with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicMapperUnionOrderKeysTest::testAnUnknownFieldIsLeftOut and testAPropertyCountsUnderItsExactNameOnly (_foo and another spelling of a property are left out of a multi-schema order) and phpunit:Db\MagicMapper\MagicMapperUnionBatchingTest::testMergeToleratesRowsMissingTheOrderedColumn (a property only some batches project orders those rows, and the rows without it sort as null)}

#### Scenario: no order asked

- **GIVEN** a multi-schema search with no `_order` and no search term
- **WHEN** it runs on the sequential path
- **THEN** the rows come back by uuid ascending across both schemas, not schema by schema
- @e2e exclude {path selection is internal to the mapper; covered by MagicMapperSequentialOrderTest}

### Requirement: The record form gives a date a date picker and a yes or no field a switch, and checks an email or web address on save

The record form SHALL show a date picker for a string property with format `date`, `time` or
`date-time`, and a switch for a boolean property. A property with format `email` or `uri` SHALL
be edited as text, and a save holding a value that does not match the format SHALL be refused
with a message that names the property.

#### Scenario: A date gets a date picker
- **GIVEN** a schema property `ingangsdatum` of type string with format `date`
- **WHEN** a record editor opens the edit dialog of a record
- **THEN** the `ingangsdatum` field is a date picker

#### Scenario: A yes or no field gets a switch
- **GIVEN** a schema property `spoed` of type boolean
- **WHEN** a record editor opens the edit dialog of a record
- **THEN** the `spoed` field is a switch

#### Scenario: A wrong email address is refused
- **GIVEN** a schema property `email` of type string with format `email`
- **WHEN** a record editor saves `email` as `jan-at-example`
- **THEN** the save is refused and the message names `email`
- @e2e exclude the save path's refusal, asserted on the validator the form and the API share; asserted by phpunit:Service\Object\ValidateObjectFormatRefusalTest::testAValueNotMatchingItsFormatIsRefusedByName

### Requirement: An object can move between registers and schemas without changing identity

The system SHALL let a user with `manage` on an object and `create` on the
target move the object to another register and schema in one transaction,
keeping its uuid, its generated identifiers, its audit trail, versions,
relations, files, notes, watchers, favourites and locks. The target schema
SHALL validate the data, or the move SHALL be refused with the validation
errors. The move SHALL write one `moved` audit entry naming both addresses.

#### Scenario: the number and the history come along

- **GIVEN** an object with generated identifier `2026-0042`, six audit entries and two relations
- **WHEN** it is moved to another schema declaring the same generated property
- **THEN** it keeps `2026-0042`, has seven audit entries and both relations resolve

#### Scenario: a target that does not fit refuses the move

- **GIVEN** a target schema requiring a property the object lacks
- **WHEN** the move is requested
- **THEN** the response is 422 with the missing property and the object is unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\MoveObjectTest::testATargetThatDoesNotFitRefusesAndWritesNothing

#### Scenario: a locked, frozen or archived object is not moved

- **GIVEN** an object that is locked (by anyone, the caller included, or by a run), frozen or archived
- **WHEN** it is moved, or a migration takes it
- **THEN** it is refused, names why, and the object stays where it is, unchanged
- @e2e exclude covered by tests/Unit/Service/Object/MoveObjectTest.php::testAKeptObjectStaysWhereItIs and tests/Unit/Service/Object/MoveObjectTest.php::testAMigrationKeepsAKeptObject (phpunit)

### Requirement: The old address keeps answering

After a move the old register, schema and id SHALL resolve to the object
for one year with `@self.movedTo` naming the new address, and relation
records carrying the old deep link SHALL be rewritten.

#### Scenario: a bookmark still opens the case

- **GIVEN** a moved object and its old URL
- **WHEN** the old URL is requested
- **THEN** the object is returned with `@self.movedTo`

### Requirement: Bulk saves record audit trails and lifecycle events with batched writes and real diffs

Bulk object saves MUST classify every persisted row using the bulk mapper's
`object_status` contract (raw magic-table rows with underscore-prefixed
metadata columns), and MUST emit the same side effects as the single-object
save path: an audit-trail row per created/updated object and — when events
are enabled — an `ObjectCreatedEvent`/`ObjectUpdatedEvent` per object. Audit
rows for a chunk MUST be persisted with batched multi-row INSERTs (not one
INSERT per object), and update audit rows and `ObjectUpdatedEvent` MUST carry
the REAL pre-update object state (reconstructed from the pre-upsert row read
the mapper already performs for classification), not the post-update entity
passed twice. Internal bookkeeping fields (`object_status`,
`_pre_update_row`, `operation_start_time`) MUST NOT leak into API responses.

#### Scenario: Bulk create writes batched audits and correct buckets

- **GIVEN** a bulk save of N new objects
- **WHEN** the chunk is persisted via the bulk upsert path
- **THEN** the response's `saved` bucket and `statistics.saved` count all N objects
- **AND** N audit rows with action `create` are written through one batched insert call (chunked multi-row INSERTs)
- **AND** with events enabled, one `ObjectCreatedEvent` is dispatched per object
- @e2e exclude {bulk API side effects, no screen; asserted by SaveObjectsBulkSideEffectsTest::testBulkCreateWritesBatchedAuditAndDispatchesEvents and AuditTrailMapperBulkInsertTest::testInsertAuditTrailsChunksInserts}

#### Scenario: Bulk update audits record a real changeset

- **GIVEN** a bulk save that updates an existing object's `title`
- **WHEN** the audit row is written
- **THEN** its `changed` diff records the pre-update value as `old` and the persisted value as `new`
- **AND** the dispatched `ObjectUpdatedEvent`'s `oldObject` carries the pre-update state
- @e2e exclude {bulk API side effects, no screen; asserted by SaveObjectsBulkSideEffectsTest::testBulkUpdateCarriesRealPreUpdateState}

#### Scenario: Unchanged rows produce no side effects

- **WHEN** a bulk upsert classifies a row as `unchanged`
- **THEN** no audit row is written and no lifecycle event is dispatched for it
- @e2e exclude {bulk API side effects, no screen; asserted by SaveObjectsBulkSideEffectsTest::testUnchangedRowsAndEventSuppression}

#### Scenario: Events disabled still writes audits

- **WHEN** a bulk save runs with events disabled (the bulk API default)
- **THEN** audit rows are still written for created/updated objects
- **AND** no lifecycle events are dispatched
- @e2e exclude {a bulk API option, no screen; asserted by SaveObjectsBulkSideEffectsTest::testUnchangedRowsAndEventSuppression}

### Requirement: An object can be copied with the links the caller chooses

`POST /api/objects/{register}/{schema}/{id}/copy` SHALL create a new object
with a new uuid from the source's fields and the given `overrides`, through the
normal create path. With `include`, it SHALL also re-create the source's
relation rows (`relationRows`), add the copy beside the source in array-valued
references that point at the source (`incoming`), and copy the attached files
(`files`), each under the caller's own rights. The response SHALL list every
link with `copied` or `skipped` and a reason.

#### Scenario: a catalogue editor copies an application with its links

- **GIVEN** a catalogue editor with `create` on schema `module`, and module "Zaaksysteem A" with two relation rows, listed in suite "Basis" through the array reference `applications`
- **WHEN** the editor calls `POST /api/objects/catalogus/module/{id}/copy` with `overrides: { "naam": "Zaaksysteem B" }` and `include: ["relationRows", "incoming"]`
- **THEN** the answer is 201 with the new module "Zaaksysteem B" and a new uuid
- **AND** the copy has both relation rows, suite "Basis" lists both modules, and "Zaaksysteem A" is unchanged

#### Scenario: a link the editor may not write is reported, not forced

- **GIVEN** the same copy, where suite "Basis" belongs to an organisation the editor may read but not update
- **WHEN** the copy runs
- **THEN** the copy is created and its relation rows are copied
- **AND** the `incoming` entry for "Basis" is `skipped` with the reason that the editor may not update it
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Object\CopyObjectTest::testRelationRowsAreRecreatedOnTheCopy and Service\Object\CopyObjectTest::testAReferrerTheCallerMayNotUpdateIsSkipped

#### Scenario: a failed create leaves nothing behind

- **GIVEN** a copy whose `overrides` violate the schema
- **WHEN** the copy runs
- **THEN** the copy is refused exactly as the create path refuses the same body (400 with the validation errors, as every object create answers a schema validation), and no object, relation row or reference was written
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\ObjectsControllerCopyTest::testOverridesTheSchemaRefusesAnswer400AndWriteNothing (the create path's validation answer, 400 with the errors, is returned, the transaction rolls back, and no link or file is copied)

### Requirement: A record can be validated without saving it

OpenRegister SHALL offer `validateObject()` on `ObjectServiceInterface` and
`POST /api/objects/{register}/{schema}/validate`, which check a sample record,
as a create or as an update of a named object, against the schema and every
save rule that decides acceptance, and answer whether it is valid with one
error per failing property and the rule that failed. The call SHALL write
nothing and dispatch no object event. Validate SHALL call a sample invalid
exactly when a save of it would be refused for a rule.

#### Scenario: a maker's release test checks a sample record

- **GIVEN** a maker with `create` rights on schema `aanvraag`, whose property `gemeente` only allows values from a coded list
- **WHEN** buildiq calls `POST /api/objects/{register}/aanvraag/validate` with a sample whose `gemeente` is "Atlantis"
- **THEN** the answer is 200 with `valid` false and one error on `gemeente` with rule `coded-value`
- **AND** no `aanvraag` object, audit entry or event was created
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: validate and save agree

- **GIVEN** the same sample
- **WHEN** it is saved through `POST /api/objects/{register}/aanvraag`
- **THEN** the save is refused with 422 naming `gemeente`, the property validate named
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: A refused save names the field that broke the rule (REQ-MSR-001)

When an object create or update fails validation against its schema, the system SHALL refuse the write with HTTP 400 and SHALL NOT store any part of it. The response SHALL carry one message per failure, and each message SHALL name the property path that failed (for a nested property the full path, such as `adres.postcode`) and the rule it broke (required, type, format, enum, length, item count or pattern).

#### Scenario: A required field is missing
- **GIVEN** a schema `melding` with `omschrijving` required
- **WHEN** a client creates a `melding` without `omschrijving`
- **THEN** the response is 400
- **AND** the message names `omschrijving` as required
- **AND** no object is stored

#### Scenario: A nested field has the wrong format
- **GIVEN** a schema with an object property `adres` whose `postcode` has `pattern: ^[1-9][0-9]{3}[A-Z]{2}$`
- **WHEN** a client saves `adres.postcode` as `12AB`
- **THEN** the message names `adres.postcode` and the pattern rule
- @e2e exclude a validation message with no screen of its own; asserted by phpunit:Service\Object\ValidateObjectStatedRequirementsTest::testARefusedSaveNamesTheFieldAndTheRule (case 'nested pattern')

### Requirement: An object-typed property is validated against its own JSON Schema (REQ-MSR-002)

A property of type `object` or an array of objects MAY carry its own JSON Schema (`properties`, `required`, `format`, `enum`, nested `$ref`). The system SHALL validate the property's value against that schema before save, as part of validating the whole object, and SHALL refuse the save under REQ-MSR-001 when the value does not conform. A property of type `object` without its own schema SHALL accept any JSON object.

#### Scenario: A JSON field that misses a nested required key
- **GIVEN** a schema with a property `contactgegevens` of type `object` that requires `email`
- **WHEN** a client saves `contactgegevens` as `{"telefoon": "0612345678"}`
- **THEN** the save is refused and the message names `contactgegevens.email`
- @e2e exclude a validation message with no screen of its own; asserted by phpunit:Service\Object\ValidateObjectStatedRequirementsTest::testANestedRequiredKeyIsNamedByItsPath

#### Scenario: A free JSON field
- **GIVEN** a property of type `object` with no nested schema
- **WHEN** a client saves any JSON object in it
- **THEN** the save succeeds
- @e2e exclude a validation result with no screen of its own; asserted by phpunit:Service\Object\ValidateObjectStatedRequirementsTest::testAFreeObjectPropertyAcceptsAnyObject

### Requirement: A write a hook stops answers the client-error status the hook names

When a listener stops a create or an update (`ObjectCreatingEvent`, `ObjectUpdatingEvent`), OpenRegister
SHALL answer with `{error, errors}` and status 422. When the hook's `errors.status` is a whole number from
400 to 499, OpenRegister SHALL answer that status instead. Any other value SHALL keep 422. A held change
SHALL answer as before (202, or 409 while a pending change of the same gate is open).

#### Scenario: A taken identifier is a conflict
- **GIVEN** a listener that refuses a create with `{"code": "identifier-taken", "status": 409}`
- **WHEN** a caller creates the object
- **THEN** the answer is 409 with the hook's message and errors
- @e2e exclude {a hook's HTTP status, no screen; asserted by ObjectsControllerHeldChangeTest::testAHookThatNamesAClientErrorStatusGetsIt}

#### Scenario: A hook cannot turn a refusal into a success
- **GIVEN** a listener that refuses an update with `{"status": 200}`
- **WHEN** a caller updates the object
- **THEN** the answer is 422
- @e2e exclude {a hook's HTTP status, no screen; asserted by ObjectsControllerHeldChangeTest::testAStatusThatIsNotAClientErrorKeeps422}

### Requirement: Every schema is served as a REST collection (REQ-RAT-001)

For every schema in a register, the system SHALL serve `/api/objects/{register}/{schema}` with `GET` to list and `POST` to create, and `/api/objects/{register}/{schema}/{id}` with `GET` to read, `PUT` to replace, `PATCH` to change named fields and `DELETE` to delete. `{register}` and `{schema}` SHALL accept an id or a slug, and `{id}` a uuid, an id or the object's slug. The routes SHALL exist as soon as the schema is saved, with no code or restart, and SHALL apply the schema's validation and the caller's rights on every verb.

#### Scenario: A new schema is usable over the API at once
- **GIVEN** a functional administrator saves a new schema `boom` in register `groen`
- **WHEN** a client posts `{"soort": "eik"}` to `/api/objects/groen/boom`
- **THEN** the response is 201 with the stored object and its uuid
- **AND** `GET /api/objects/groen/boom/{uuid}` returns it
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-crud (tests/integration/openregister-crud.postman_collection.json, the first default run-all.sh domain; Newman API Test Suite green on main 51701139), requests '2. Create Schema' (201), '5. Create Object 1' (201 with a uuid, posted to the new schema at once) and '5. Read Object 1' (200 with the stored data)}

#### Scenario: A patch changes only the named field
- **GIVEN** an object with `soort: eik` and `hoogte: 12`
- **WHEN** a client sends `PATCH` with `{"hoogte": 14}`
- **THEN** `hoogte` is 14 and `soort` is still `eik`
- @e2e exclude a PATCH merge with no screen of its own; asserted by phpunit:Service\ObjectServicePatchObjectTest::testAnOmittedKeyIsPreserved and Service\ObjectServicePatchObjectTest::testTheMergedResultIsWhatTravelsOnToTheSave

#### Scenario: A caller without rights is refused
- **GIVEN** a schema with `delete: ["beheer"]` and a caller outside `beheer`
- **WHEN** the caller sends `DELETE` for one of its objects
- **THEN** the response is 403 and the object still exists

### Requirement: Several object list reads can be asked in one request

OpenRegister SHALL serve `POST /api/objects/reads` to an authenticated caller
with a body `{reads: [{register, schema, query}]}`, `query` the query string
of the read's `GET /api/objects/{register}/{schema}`. It SHALL answer
`{results: [{status, data, headers}]}` with one result per read in the order
asked. Identical reads SHALL run once. A batch that is not a list, carries
more than 50 reads, or has a read without a scalar register and schema or
with a query that is not a string SHALL be refused whole with 400 and run
nothing. The route SHALL be sheddable under database pressure, like the
reads it carries.

#### Scenario: a dashboard asks its lists together
- **GIVEN** a register `crm` with schemas `lead` and `deal`
- **WHEN** a caller posts reads of `crm/lead` with `_limit=3&_order[created]=desc` and of `crm/deal` with `_limit=1&stage=won`
- **THEN** the reply SHALL carry two results in that order, each with the status and body its GET returns
- @e2e exclude {no screen of its own; covered by ObjectReadBatchTest and the live comparison against the GETs}

#### Scenario: a malformed batch runs nothing
- **WHEN** a caller posts 51 reads, or a read without a schema
- **THEN** the reply SHALL be 400 and no read SHALL run
- @e2e exclude no screen of its own; asserted by phpunit:Controller\Support\ObjectReadBatchTest::testAMalformedBatchRunsNothing

### Requirement: A batched read answers what its GET answers

Each read SHALL be answered by the action its GET reaches, as the same
caller, with the read's own parameters, path and URI, so RBAC, multitenancy,
paging links and refusals are its GET's. Its exception and its response SHALL
pass through OpenRegister's middlewares in the order Nextcloud's dispatcher
uses, so a refusal is the same problem document (its `instance` the read's
path) and a redacted read stays redacted. Each read SHALL count against the
user rate limit of its GET when its GET declares one; a read over it SHALL
answer 429 while the others still answer. The plain object reads declare no
OpenRegister rate limit (13 Dec 2026), so a batch of them counts nothing. A read that fails SHALL answer its own status; a read that
throws unanswered SHALL answer 500 without the exception's message.

#### Scenario: a read of an unknown schema
- **WHEN** a batch carries a read of `crm/nosuchschema` next to a read of `crm/lead`
- **THEN** the first result SHALL be the 404 problem document its GET returns, and the second the list
- @e2e exclude {an API batch with no screen of its own; asserted by phpunit:Controller\Support\ObjectReadBatchTest::testAReadOfAnUnknownSchemaIsItsGetsNotFoundBesideAList (the batch hands the GET's 404 problem through as the first result and the list as the second) and Controller\ObjectsControllerTest::testIndexReturns404WhenSchemaNotFound (the GET of an unknown schema answers 404)}

### Requirement: A read the batch cannot answer like its GET is sent as its GET

A read whose query carries a parameter that is read from the request below
the controller (`_translations`, `_translationMeta`, `_lang`, `language`,
`_purpose`, `_validate`, `recurrenceOccurrences`) with a value the batch
request does not carry itself, a read that lacks such a parameter the batch
request carries, a read with a route key, and every read of a batch sent with
the portal subject header, SHALL answer 422 with `batchable: false` and SHALL
NOT run, so the client sends it as its GET. A read whose request-read
parameters are exactly the batch request's own (for example
`POST /api/objects/reads?_lang=nl` with reads carrying `_lang=nl`) SHALL be
batched: the code below the controller reads the batch request and so sees the
read's own values.

#### Scenario: a translated list
- **WHEN** a batch carries a read with `_translations=all`
- **THEN** that result SHALL be 422 with `batchable: false` and the other reads SHALL still answer
- @e2e exclude covered by tests/Unit/Controller/Support/ObjectReadBatchTest.php::testAReadWithARequestReadParameterIsSentAsItsGet (phpunit)

#### Scenario: a list in the page's language
- **WHEN** a batch is posted to `/api/objects/reads?_lang=nl` with one read carrying `_lang=nl`, one carrying `_lang=en` and one carrying no `_lang`
- **THEN** the first SHALL be answered like its GET and the other two SHALL be 422 with `batchable: false`
- @e2e exclude covered by tests/Unit/Controller/Support/ObjectReadBatchTest.php::testARequestReadParameterTheBatchCarriesWithTheSameValueIsBatched (phpunit)

### Requirement: A client can tell whether the batch is served

The platform capability SHALL publish `objectReadBatch: true`, so a client
only posts the batch to an OpenRegister that serves it.

#### Scenario: the capability names the batch
- **WHEN** a client reads the capabilities
- **THEN** the OpenRegister platform block SHALL carry `objectReadBatch: true`
- @e2e exclude capabilities payload, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Capabilities\PlatformCapabilityTest::testTheObjectReadBatchIsAdvertised

<!-- Added by change modelling-composite-identity (archived 2026-12-05). -->

### Requirement: A schema may declare one identity over a combination of fields

A named uniqueness constraint with action `refuse` MAY carry `identity: true`. A
schema SHALL have at most one identity constraint, and the system MUST refuse at
schema save an identity on a `report` constraint or a second identity.

#### Scenario: A functional administrator declares a composite key

- **GIVEN** a functional administrator editing the schema `zaken`
- **WHEN** they save the constraint `zaaksleutel` over `gemeentecode` and `zaaknummer` with action `refuse` and `identity: true`
- **THEN** `GET /api/schemas/{id}` returns the constraint with `identity: true`

#### Scenario: A report constraint cannot be the identity

- **GIVEN** a schema with a constraint whose action is `report`
- **WHEN** an administrator sets `identity: true` on it and saves
- **THEN** the response is 400 and names the constraint
- @e2e exclude covered by tests/Unit/Controller/SchemasControllerTest.php::testAReportConstraintSetAsIdentityIsAnswered400NamingIt and tests/Unit/Db/SchemaMapper/IdentityDeclarationCheckTest.php::testAnIdentityOnAReportConstraintIsRefused (phpunit)

### Requirement: An object can be addressed by its key

The system SHALL answer `GET`, `PUT`, `PATCH` and `DELETE` on
`/api/objects/{register}/{schema}/by-key` with the identity properties as query
parameters, acting on the one object whose identity values match. It MUST answer
400 when a property is missing, 404 when no readable object matches, and 409 with
the matching uuids when more than one does. RBAC and multitenancy MUST apply as on
`objects#show`.

#### Scenario: An outside system fetches a case by its number
@e2e exclude covered by tests/Unit/Service/Object/ObjectKeyResolverTest.php::testOneMatchIsLookedUpByTheIdentityUnderTheCallersAccess, tests/Unit/Controller/ObjectsControllerByKeyTest.php::testOneMatchGoesOnToTheActionWithItsUuid and tests/Unit/Service/Object/RecordAnnotationsKeyTest.php::testTheKeyJoinsTheIdentityValuesInDeclaredOrder (phpunit)

- **GIVEN** a case in schema `zaken` with `gemeentecode` 0363 and `zaaknummer` Z-2026-0042
- **WHEN** a synchronisation client with read access requests `GET /api/objects/zaken-register/zaken/by-key?gemeentecode=0363&zaaknummer=Z-2026-0042`
- **THEN** the response is 200 with the same body `objects#show` returns for that case
- **AND** the body carries `@self.key` `0363:Z-2026-0042`

#### Scenario: A caller who may not read the case gets not found
@e2e exclude covered by tests/Unit/Service/Object/ObjectKeyResolverTest.php::testOneMatchIsLookedUpByTheIdentityUnderTheCallersAccess (the lookup runs under the caller's RBAC) and tests/Unit/Controller/ObjectsControllerByKeyTest.php::testAKeyNoObjectHasIsNotFound (phpunit)

- **GIVEN** the same case and a user without read access to it
- **WHEN** the user requests the same by-key URL
- **THEN** the response is 404

#### Scenario: A key that matches two legacy records is refused

- **GIVEN** two objects from before the identity was declared with the same `gemeentecode` and `zaaknummer`
- **WHEN** a client sends `PATCH` to the by-key URL
- **THEN** the response is 409 and lists both uuids
- **AND** neither object is changed
- @e2e exclude no screen of its own; asserted by phpunit:Service\Object\UpsertOnKeyHandlerTest::testTwoMatchesAreRefusedWithTheMatches

### Requirement: Identity values do not change after creation

The system MUST refuse, with 422 naming the property, a write that changes an
identity property of an existing object. Only the audited schema migration path
SHALL rewrite identity values.

#### Scenario: A caseworker cannot renumber a case by editing it
@e2e exclude covered by tests/Unit/Listener/IdentityGuardListenerTest.php::testARenumberingPatchIsAnswered422NamingTheProperty (phpunit)

- **GIVEN** an existing case with `zaaknummer` Z-2026-0042
- **WHEN** a caseworker sends `PATCH /api/objects/zaken-register/zaken/{id}` with `zaaknummer` Z-2026-0043
- **THEN** the response is 422 and names `zaaknummer`
- **AND** the case keeps Z-2026-0042

### Requirement: A read by id answers only an object that lives at the asked address

`GET /api/objects/{register}/{schema}/{id}` SHALL answer 404 when the id belongs to an object of another
register or schema that did not move from the asked register and schema. The body SHALL be the same as for a
missing object.

#### Scenario: a uuid of another schema is not found under this one

- **GIVEN** an object of schema `kvkCompany` in register `dossiq`
- **WHEN** `GET /api/objects/dossiq/brpPerson/{its uuid}` is requested
- **THEN** the answer is 404 `{"error": "Not Found"}`
- @e2e exclude {API address, no screen; asserted by phpunit:Controller\ObjectsControllerTest::testShowAnswers404ForAnObjectOfAnotherSchema}

#### Scenario: the object's own address still answers

- **GIVEN** the same object
- **WHEN** `GET /api/objects/dossiq/kvkCompany/{its uuid}` is requested
- **THEN** the object is returned with 200
- @e2e exclude {API address, no screen; asserted by ObjectsControllerMovedAddressTest::testAnObjectThatLivesHereIsNotLookedUp and ObjectsControllerShowGoldenTest::testReadMatchesTheRecording}

#### Scenario: a moved object still answers at its old address

- **GIVEN** an object moved from schema `a` to schema `b`
- **WHEN** its old address under `a` is requested
- **THEN** the object is returned with `@self.movedTo` naming `b`
- @e2e exclude {API address, no screen; asserted by ObjectsControllerMovedAddressTest::testTheOldAddressAnswersWithTheNewAddressNamed and MovedObjectLookupTest::testTheOldAddressAnswersWithTheNewOne}

### Requirement: `searchObjectsBySlug` MUST resolve the schema slug within the named register only

`ObjectService::searchObjectsBySlug()` takes a register slug and a schema slug. It
previously resolved the schema slug register-scoped first and fell back to a
multi-tenancy-scoped global `SchemaMapper::find()` when the register did not carry
the slug. That fallback MUST be removed.

The organisation filter the fallback applied is not a sufficient guard: on the
measured instance nine schemas with slug `anonymizationLink` are owned by the same
application, so a same-organisation fallback still selects the wrong schema. The
register is the only context that disambiguates them.

When the named register carries no schema with the requested slug, the method MUST
throw `SchemaNotInRegisterException` naming both slugs. The register-slug
resolution itself is unchanged.

#### Scenario: Searching a slug the register does not carry is refused

- **GIVEN** register slug `document` resolves to register `6` carrying schemas `[9173, 9174, 9177]`
- **AND** schema slug `generatedDocument` exists on the instance but not in register `6`
- **WHEN** `searchObjectsBySlug('document', 'generatedDocument')` is called
- **THEN** the method MUST throw `SchemaNotInRegisterException`
- **AND** the message MUST name register `document` and schema `generatedDocument`
- **AND** the method MUST NOT return results from a schema outside register `6`
- @e2e exclude {service lookup, no screen; asserted by ObjectServiceSearchBySlugTest::testSearchObjectsBySlugRefusesSchemaSlugOutsideTheRegister}

#### Scenario: Searching a slug the register carries returns that register's objects

- **GIVEN** register `6` carries schema `9177` with slug `anonymizationLink`
- **AND** `oc_openregister_table_6_9177` holds 4 rows
- **WHEN** `searchObjectsBySlug('document', 'anonymizationLink')` is called
- **THEN** the method MUST search schema `9177`
- **AND** MUST return the 4 rows, rather than the empty set that schema `5084` would yield
- @e2e exclude {service lookup, no screen; asserted by ObjectServiceSearchBySlugTest::testDocumentRegisterResolvesItsOwnAnonymizationLinkSchema}

#### Scenario: An unknown register slug still throws its own error

- **GIVEN** no register carries slug `nonexistent`
- **WHEN** `searchObjectsBySlug('nonexistent', 'anything')` is called
- **THEN** the method MUST throw the existing register-not-found `DoesNotExistException`
- **AND** MUST NOT throw `SchemaNotInRegisterException`, because the failure is register resolution, not schema scoping
- @e2e exclude {service lookup, no screen; asserted by ObjectServiceSearchBySlugTest::testSearchObjectsBySlugThrowsWhenRegisterSlugUnknown}
