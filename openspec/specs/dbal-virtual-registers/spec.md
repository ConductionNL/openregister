---
status: done
---

# dbal-virtual-registers Specification

## Purpose

Expose external relational databases as read-only **virtual registers** over Doctrine DBAL: the database becomes a Register, its tables and views become Schemas, and objects are served live through the existing object-source-provider seam (`x-openregister-object-source`, ADR-049 mechanism) — no copy or sync. SQL structure is introspected into JSON Schema so virtual schemas follow the same validation rules and relations as the underlying tables (columns → properties, NOT NULL → required, foreign keys → `$ref` relations resolvable via `_extend`). Credentials are custodied per ADR-004; reads enforce RBAC parity and 502/503 failure semantics.

**OpenSpec changes**: [dbal-virtual-registers](../../changes/archive/2026-07-09-dbal-virtual-registers/) _(archived 2026-07-09)_, [dbal-virtual-registers-crud](../../changes/archive/2026-07-09-dbal-virtual-registers-crud/) _(archived 2026-07-09)_

## Requirements

### Requirement: Connect to an external database as a virtual register
The system SHALL allow an administrator to configure a `Source` of type `database` that references an external relational database over Doctrine DBAL, and SHALL build a read-only connection to it on demand. Supported drivers SHALL be `pdo_mysql`, `pdo_pgsql`, and `pdo_sqlite`. The database password SHALL be custodied through the `CredentialStore` abstraction resolved via `CredentialStoreResolver` (Doriath custody leaf when eligible, Nextcloud vault fallback — ADR-004) and referenced from the Source by credential UUID; it SHALL NOT be stored in plaintext in the Source row or any OpenRegister object.

#### Scenario: Admin creates a database source and tests the connection
- **WHEN** an administrator submits a database source (driver, host, port, dbname, user, credential reference) and invokes the test-connection action
- **THEN** the system resolves the password through the credential custody seam, opens a DBAL connection, runs a trivial read, and returns success without exposing the password in the response
- @e2e exclude no external database exists in the Playwright e2e stack; covered by SourcesControllerTest contract tests against the SQLite permits fixture

#### Scenario: Test connection fails without leaking secrets
- **WHEN** the test-connection action runs against an unreachable host or with wrong credentials
- **THEN** the system returns a 503 (unreachable) or 502 (upstream error) with a non-sensitive message and no bare 500 and no credential value in the response or logs
- @e2e exclude requires an unreachable external host in the e2e stack; covered by SourcesControllerTest (unreachable → 503, no secret leakage)

#### Scenario: Missing or undecryptable credential fails closed
- **WHEN** the password cannot be resolved from the vault for a database source
- **THEN** the connection factory throws a typed connection exception and never opens an unauthenticated connection
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Dbal\DbalConnectionFactoryTest::testUnresolvableCredentialFailsClosed

### Requirement: Introspect SQL structure into JSON Schema
The system SHALL introspect a connected database via the DBAL schema manager and produce a `Register` (whose `source` is the source id) plus one `Schema` per table and per view. Each produced schema SHALL carry an `x-openregister-object-source` annotation of the form `{provider: 'dbal-source', config: {sourceId, table, idColumn}}`. Column types SHALL map to JSON-Schema `type`/`format` per the change's type-mapping table; `NOT NULL` columns that are neither the primary key nor database-defaulted SHALL become `required`; column length SHALL map to `maxLength`. Re-introspection SHALL update existing schemas matched by table name rather than duplicating them.

#### Scenario: Introspecting a table produces a schema with typed properties
- **WHEN** an administrator introspects a database source containing an `applicants(id PK, full_name TEXT NOT NULL, email VARCHAR(255) NOT NULL, kvk_number VARCHAR NULL)` table
- **THEN** a schema `applicants` is created with `full_name` and `email` in `required`, `kvk_number` optional, `email` typed `string` with `maxLength` 255, `idColumn` set to `id`, and the `x-openregister-object-source` annotation naming provider `dbal-source`
- @e2e exclude {an introspection result with no screen of its own; asserted by phpunit:Service\Dbal\DatabaseIntrospectionServiceTest::testApplicantsSchemaShape (applicants: required exactly full_name and email, kvk_number optional, email a string with maxLength 255, idColumn id, x-openregister-object-source provider dbal-source on table applicants)}

#### Scenario: Views are exposed as schemas
- **WHEN** the source contains a view `active_permits`
- **THEN** introspection creates a schema `active_permits` served by the same provider
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DatabaseIntrospectionServiceTest (view exposure) against the SQLite permits fixture

#### Scenario: Re-introspection updates rather than duplicates
- **WHEN** an administrator introspects the same source twice
- **THEN** the second run updates the existing schemas in place and does not create duplicate schemas
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DatabaseIntrospectionServiceTest idempotency assertions

### Requirement: Scheduled re-introspection detects schema drift
The system SHALL run a background job on a configurable interval that re-introspects every `type: database` source, applies structural changes to the affected schemas as diffs via the existing schema-diff path, and logs detected drift (added, dropped, or retyped columns; new or removed tables). A failure for one source SHALL NOT prevent the job from processing the remaining sources. A manual introspect action SHALL remain available for on-demand refresh. The job's run method SHALL perform this work directly (no stub body).

#### Scenario: Background job picks up an added column
- **WHEN** a column is added to an external table and the scheduled introspection job runs
- **THEN** the corresponding schema gains the new property via a schema diff and the drift is logged
- @e2e exclude background-job timing cannot be driven deterministically through the UI; covered by an integration test invoking the job class directly against the SQLite fixture

#### Scenario: One failing source does not block the rest
- **WHEN** the job runs while one of several database sources is unreachable
- **THEN** the unreachable source is logged as failed and the remaining sources are still re-introspected
- @e2e exclude covered by tests/Unit/BackgroundJob/DbalIntrospectionJobTest.php::testOneFailingSourceDoesNotBlockTheRest (phpunit)

### Requirement: Map foreign keys to canonical relations
The system SHALL map each single-column foreign key to a relation property on the owning schema using the canonical relation dialect: `type: string`, a `$ref` to the related virtual schema, and `objectConfiguration.handling: 'related-object'`. A `format` SHALL be emitted only when the underlying column's type mapping yields one (external primary keys are commonly plain integers/strings with no JSON-Schema format; relation resolution keys on `$ref` + `handling`, not `format`). The inverse side SHALL be added on the target schema with `inversedBy`, named `<table>_via_<column>` and flagged `x-openregister-inverse: true`, so a detail page's Data card and the form leave it out while the Related widget and list columns still see it (openregister#2181; not `visible: false`, which hides it everywhere). Multi-column foreign keys SHALL NOT be mapped to `$ref` in v1.

#### Scenario: A foreign key becomes a resolvable relation
- **WHEN** introspection encounters `permits.applicant_id` referencing `applicants.id`
- **THEN** the `permits` schema gains an `applicant_id` property with a `$ref` to the `applicants` schema and `objectConfiguration.handling: related-object`, and `applicants` gains an inverse property `permits_via_applicant_id` with `inversedBy` and `x-openregister-inverse: true`
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DatabaseIntrospectionServiceTest relation-dialect assertions

#### Scenario: Related object expands via _extend
- **WHEN** a client reads a `permits` object with `_extend=applicant_id`
- **THEN** the referenced `applicants` object is resolved and embedded, using the existing relation-resolution machinery unchanged
- @e2e exclude no external database exists in the Playwright e2e stack; relation expansion reuses the existing `_extend` machinery, covered by its existing tests plus the provider find-by-id tests

### Requirement: Serve external rows as live objects with opt-in writes
The system SHALL serve objects of a `dbal-source` schema live through the existing object-source dispatch, translating OpenRegister queries (filters, search, sort, limit, offset) into a parameterised DBAL query builder. The provider SHALL apply `limit`/`offset` in SQL, expose a real `count()` via `SELECT COUNT(*)` with the same predicate, quote all identifiers via the platform, and restrict queried tables to the introspected allowlist. Writes to a `dbal-source` schema SHALL be rejected by default. When the backing `type: database` Source has `writable` enabled AND the schema's `x-openregister-object-source.readOnly` is `false`, create, update and delete SHALL be delegated to the writable provider and pushed to the external database. The writable state SHALL be re-resolved from the Source at write time so disabling the flag re-locks writes immediately; resolution failures SHALL fail closed (rejected). Views SHALL never be writable.

#### Scenario: List objects from an external table
- **WHEN** a client requests objects of the `permits` schema with a filter on `status` and a page limit
- **THEN** the provider returns the matching rows as objects, having applied the filter as a bound parameter and the limit/offset in SQL
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DbalObjectSourceProviderTest filter/limit SQL assertions against the SQLite permits fixture

#### Scenario: Fetch a single object by id
- **WHEN** a client requests a `permits` object by its `id`
- **THEN** the provider issues `WHERE <idColumn> = :id` with a bound parameter and returns the object, or null when absent
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DbalObjectSourceProviderTest find-by-id and absent-returns-null tests

#### Scenario: Filter values are bound, not interpolated
- **WHEN** a client supplies a filter value containing SQL metacharacters (e.g. `' OR 1=1 --`)
- **THEN** the value is passed as a bound parameter and matched literally, returning no injected rows
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DbalObjectSourceProviderTest injection-literal-match test

#### Scenario: Writes are rejected on a read-only source (default)
- **WHEN** a client attempts to create, update, or delete an object on a `dbal-source` schema whose source is not writable
- **THEN** the request is rejected exactly as in v1 because the schema is served by a read-only object source
- @e2e exclude no external database exists in the Playwright e2e stack; covered by SourcesControllerTest/SaveObject dispatch unit tests and live-verified on an isolated instance

#### Scenario: Disabling the writable flag re-locks writes immediately
- **WHEN** an administrator turns `writable` off on a database source and a client immediately attempts an update on one of its schemas
- **THEN** the write is rejected without contacting the external database, even though the schema annotations still carry `readOnly: false` until the next introspection
- @e2e exclude no external database exists in the Playwright e2e stack; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\DbalWritableRelockTest::testAnUpdateAfterTheFlagIsTurnedOffIsRefusedWithoutConnecting and OCA\OpenRegister\Tests\Unit\Service\ObjectSource\DbalWritableRelockTest::testTheSameUpdateOnAWritableSourceAsksForAConnection

### Requirement: Create external rows through the standard objects API
On a writable `dbal-source` schema, `POST /api/objects/{register}/{schema}` SHALL validate the payload against the introspected JSON Schema, reject properties that are not introspected scalar columns with a 400, and execute a parameterized INSERT containing only the supplied allowlisted columns (absent columns take external defaults). A generated single-column primary key SHALL be returned (PostgreSQL `RETURNING`, `lastInsertId` elsewhere) and the response SHALL reflect the row as re-read from the external database. Tables without a primary key SHALL accept inserts (append-only).

#### Scenario: Create a permit row in the external database
- **WHEN** a client POSTs `{"applicant_id":"1","permit_type_id":"1","status":"submitted"}` to a writable `permits` schema
- **THEN** a new row exists in the external `permits` table, the response carries the database-generated id and DB-applied defaults (e.g. `submitted_at`), and a subsequent GET by that id returns the row
- @e2e exclude no external database exists in the Playwright e2e stack; covered by writable-fixture integration tests and live-verified (API + UI) on an isolated instance

#### Scenario: Unknown property is rejected
- **WHEN** a client POSTs a payload containing a property that is not an introspected column of the table
- **THEN** the request fails with a 400 naming the offending property and no statement reaches the external database
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ObjectSource\DbalObjectSourceProviderTest::testUnknownPropertyRejected

### Requirement: Update and delete external rows through the standard objects API
On a writable `dbal-source` schema, `PUT/PATCH` and `DELETE` on `/api/objects/{register}/{schema}/{id}` SHALL execute a parameterized UPDATE/DELETE whose predicate is the single-column primary key, or the composite primary key reconstructed from the joined object id (part-count mismatch → 400). Zero affected rows SHALL surface as the same 404 an absent native object produces. Tables without a primary key SHALL reject update and delete. Deletes of external rows are hard deletes (the external system has no OpenRegister soft-delete).

#### Scenario: Update a permit's status in the external database
- **WHEN** a client updates object `2` of a writable `permits` schema setting `status` to `revoked`
- **THEN** the external row with id 2 has `status = 'revoked'` and the response reflects the updated row
- @e2e exclude no external database exists in the Playwright e2e stack; covered by writable-fixture integration tests and live-verified on an isolated instance

#### Scenario: Delete an absent external row yields 404
- **WHEN** a client deletes id `9999` on a writable `dbal-source` schema
- **THEN** the response is the same 404 an absent native object produces and no row is removed
- @e2e exclude {a not-found answer with no screen of its own; asserted by phpunit:Service\Object\DeleteObjectSourceDelegateGoldenTest::testAMissingRowIsNotFound (an absent external row throws the same DoesNotExistException as phpunit:Service\ObjectServiceDeleteOnObjectSourceTest::testAnAbsentNativeObjectIsStillNotFound, which the objects controller answers 404, and no audit row is written)}

### Requirement: External constraint violations map to sanitized 4xx responses
Constraint violations raised by the external database during a write SHALL map to: unique (23505) and foreign-key (23503) violations → 409; not-null (23502), check (23514) and data/type errors (22xxx) → 422. Connection failures SHALL keep the v1 semantics (503 unreachable / 502 upstream). Client-visible messages SHALL name only the constraint class and never contain SQL fragments, DSNs, or credentials; the underlying database exception SHALL be logged server-side.

#### Scenario: Foreign-key violation surfaces as 409
- **WHEN** a client creates a permit whose `applicant_id` references a non-existent applicant and the external database enforces the foreign key
- **THEN** the response is a 409 with a sanitized foreign-key message, and the server log carries the underlying database error
- @e2e exclude no external database exists in the Playwright e2e stack; covered by writable-fixture integration tests and live-verified on an isolated instance

### Requirement: Write authorization precedes external contact and writes are audited
Schema-level `create`/`update`/`delete` authorization SHALL be enforced BEFORE the external database is consulted, with the same denial semantics as native schemas (no enumeration oracle). Successful external writes SHALL be recorded in the audit trail (or, where the audit mechanism cannot represent them, in a structured secret-free server log with a tracked follow-up).

#### Scenario: Denied create never reaches the external database
- **WHEN** a user without create permission POSTs to a writable `dbal-source` schema
- **THEN** the request is denied exactly like a native schema denial and no connection or statement is issued to the external database
- @e2e exclude a denied write is refused before any source is reached, with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectServiceDeleteOnObjectSourceTest::testADeniedCreateNeverReachesTheObjectSource (seen red with the permission check skipped)

### Requirement: Correct pagination metadata for object-source schemas
The object-source pagination dispatch SHALL pass the query's limit and offset through to the provider, SHALL consult the provider's `count()` for the true total, and SHALL compute `page`, `pages`, `next`, and `prev` from total, limit, and offset. When a provider signals no count support (its `count()` throws or returns a value inconsistent with the returned window), the dispatch SHALL fall back to the current in-memory behaviour (total = returned result count, single page) so the existing providers remain backward compatible.

#### Scenario: Paging through a large external table
- **WHEN** a client requests page 2 with a limit of 50 from a `dbal-source` schema backed by a table of 120 rows
- **THEN** the response contains 50 objects, `total` 120, `pages` 3, `page` 2, and working `next`/`prev` links
- @e2e exclude no external database exists in the Playwright e2e stack; covered by PaginateObjectSourceTest page-2/limit-50/120-rows regression test and DbalObjectSourceProviderTest count-with-paged-findAll test

#### Scenario: Provider without count support falls back
- **WHEN** a schema is served by a provider whose `count()` cannot report a real total
- **THEN** pagination metadata falls back to the pre-existing in-memory behaviour without an error
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ObjectSource\PaginateObjectSourceTest::testInconsistentCountFallsBack

### Requirement: Read access parity and no enumeration oracle
The provider SHALL apply the same read authorization as native schemas for the acting user. When an object is absent or access is denied, `find` SHALL return null indistinguishably, and `findAll` SHALL omit denied objects, so no enumeration oracle is exposed.

#### Scenario: Denied and absent are indistinguishable
- **WHEN** a user without read access requests an existing `dbal-source` object and, separately, requests a non-existent id
- **THEN** both requests return null with no difference that reveals the object's existence
- @e2e exclude covered by tests/Unit/Service/Object/GetObjectSourcedReadParityTest.php::testDeniedAndAbsentAreIndistinguishable (phpunit)

### Requirement: Resilient failure semantics
When the external database is unreachable or returns an error during a read, the system SHALL surface 503 (unreachable) or 502 (upstream error) semantics and SHALL NOT return a bare 500. When the required DBAL driver extension is absent, the provider's `isEnabled()` SHALL return false and a bound schema SHALL degrade to an empty result with a logged warning.

#### Scenario: External database down during a read
- **WHEN** the external database becomes unreachable while a client lists a `dbal-source` schema
- **THEN** the system responds with a 503-class error and a logged warning, not a 500
- @e2e exclude an unreachable external database cannot be staged in the Playwright e2e stack; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\DbalObjectSourceProviderEdgeTest::testAnUnreachableDatabaseDuringAReadIsA503WithALoggedWarning; also asserted at the middleware by phpunit:Middleware\ObjectSourceErrorMiddlewareTest::testAReadOnAnUnreachableDatabaseAnswers503AndLogsAWarning (the provider's 503 becomes a 503 response and one logged warning)

#### Scenario: Driver extension missing degrades gracefully
- **WHEN** the `pdo_pgsql` extension is not installed and a schema bound to a pgsql source is read
- **THEN** the provider reports itself disabled and the read returns an empty list with a logged warning
- @e2e exclude a missing PHP extension cannot be staged in the Playwright e2e stack; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\DbalObjectSourceProviderEdgeTest::testAMissingDriverDisablesTheProviderAndAReadListsNothingWithAWarning

### Requirement: Composite and missing primary keys
The system SHALL handle tables without a single-column primary key. For a composite primary key, the object id SHALL be a deterministic ordered join of the key columns and the schema's object-source config SHALL record `idColumns`. For a table with no primary key, the schema SHALL be read-list-only with `idColumn` null: `findAll`/`count` work but `find(id)` returns null.

#### Scenario: Composite primary key yields a deterministic id
- **WHEN** introspecting a table whose primary key is `(tenant_id, code)`
- **THEN** each object's id is the ordered join of the two column values and `find` reconstructs the predicate from the parts
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DbalObjectSourceProviderTest composite-id round-trip test

#### Scenario: Table with no primary key is list-only
- **WHEN** introspecting a table with no primary key
- **THEN** the schema is created with `idColumn` null, `findAll` and `count` succeed, and `find(id)` returns null
- @e2e exclude no external database exists in the Playwright e2e stack; covered by DbalObjectSourceProviderTest list-only-schema test and DatabaseIntrospectionServiceTest no-PK assertions

### Requirement: A query-backed schema accepts only a read-only statement and reads read-only

A `dbal-source` schema MAY name a `query` instead of a `table`. OpenRegister
SHALL accept it only when it is one statement starting with `SELECT` or `WITH`,
with no data-changing or session-changing keyword outside string literals and
no unbound placeholder, and SHALL refuse it otherwise, naming the rule. Every
read of such a schema SHALL run in a read-only transaction with a statement
timeout and the provider's row cap.

#### Scenario: a maker's join becomes a table

- **GIVEN** an administrator with a DBAL source on the municipality's permit database
- **WHEN** a `dbal-source` schema is saved with `query: "SELECT p.id, p.status, a.naam FROM permit p JOIN applicant a ON a.id = p.applicant_id"`
- **THEN** the schema is saved, and its objects list through `GET /api/objects/{register}/{schema}` with paging
- @e2e exclude {a database source with no screen of its own; asserted by phpunit:Db\Schema\ObjectSourceQueryGuardOnSaveTest::testTheMakersJoinIsSaved (the join is saved as the schema's source) and Service\ObjectSource\DbalObjectSourceProviderQueryBackedTest::testTheMakersJoinListsItsRowsWithPaging (on a real sqlite database the join lists 5 rows two at a time, with the joined column)}

#### Scenario: a statement that writes is refused

- **GIVEN** the same administrator
- **WHEN** a schema is saved with `query: "WITH x AS (UPDATE permit SET status = 'x' RETURNING *) SELECT * FROM x"`
- **THEN** the save is refused with a message naming `UPDATE`
- @e2e exclude no external database exists in the Playwright e2e stack, and the refusal is the schema save's configuration check; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\Schema\ObjectSourceQueryGuardOnSaveTest::testAnUpdateInsideACteRefusesTheSaveNamingUpdate

### Requirement: An administrator can preview a query before saving it

`POST /api/sources/{id}/query-preview` with a `query` SHALL, for an
administrator of the source's organisation, check the statement as a schema
save does and return at most 50 rows and the columns with their mapped types,
read under the same read-only transaction and timeout. It SHALL answer 403 to a
non-administrator and 404 for a source of another organisation.

#### Scenario: a maker sees the first rows

- **GIVEN** the administrator from the first scenario
- **WHEN** buildiq calls `POST /index.php/apps/openregister/api/sources/{id}/query-preview` with the join
- **THEN** the answer lists the columns `id`, `status` and `naam` with their types and at most 50 rows
- @e2e exclude covered by tests/Unit/Service/Dbal/QueryPreviewServiceTest.php::testAJoinPreviewsFiftyRowsWithTypedColumns (phpunit; a join preview answers its columns with types and at most 50 rows)
