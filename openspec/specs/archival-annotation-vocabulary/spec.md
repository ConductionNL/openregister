---
status: in-progress
---

# archival-annotation-vocabulary Specification

## Purpose
Gives schemas a retention and archival vocabulary via the `x-openregister-archival` annotation, enforcing data-retention policy on object rows. Schemas declare a default retention plus condition-based rules; an hourly cron sweeps and deletes expired rows, object reads surface a computed `_retention` block, and user-driven deletes on archival schemas are blocked with HTTP 403. Validates retention declarations at save time and recognises the annotation through the import path so it round-trips without being dropped.

## Requirements

### Requirement: ANNOTATION_VOCABULARY recognises x-openregister-archival and x-openregister-seed

The `Schema::ANNOTATION_VOCABULARY` constant in `lib/Db/Schema.php` SHALL include the keys `x-openregister-archival` and `x-openregister-seed`. Schemas declaring either annotation at top-level or under `configuration` MUST round-trip through the import path without being silently dropped by `validateConfigurationArray()`, and the SchemaMapper's "Dropped unknown x-openregister-* key(s)" warning MUST NOT fire for these keys.

#### Scenario: Importing the openconnector descriptor preserves archival annotations
- **WHEN** the openconnector schema descriptor (declaring `x-openregister-archival.retention.default = "P30D"` on `call_log`) is imported via `occ app:enable openconnector`
- **THEN** `Schema::getConfiguration()['x-openregister-archival']` SHALL return the full retention block exactly as declared
- **AND** no "Dropped unknown x-openregister-* key(s)" warning SHALL be emitted for `x-openregister-archival` or `x-openregister-seed`
- **AND** subsequent `GET /api/schemas/<slug>` SHALL include the annotation in the response
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by SchemaArchivalVocabularyTest::testArchivalAnnotationSurvivesConfigurationRoundTrip and SchemaArchivalVocabularyTest::testArchivalAndProcessingNotRecordedAsDroppedKeys}

#### Scenario: Re-importing an unrelated schema still drops actual typos
- **GIVEN** a schema declares `x-openregister-lifecycl` (typo, missing final 'e')
- **WHEN** the schema is imported
- **THEN** the typo SHALL still be dropped by `validateConfigurationArray()` AND surfaced via the SchemaMapper warning, exactly as before this change
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by SchemaArchivalVocabularyTest::testUnknownAnnotationKeyStillDropped and SchemaMapperDroppedConfigurationWarningsTest::testAnUnknownAnnotationKeyIsAWarning}

### Requirement: ArchivalAnnotationValidator rejects malformed retention declarations

The platform SHALL ship an `OCA\OpenRegister\Service\Archival\ArchivalAnnotationValidator` class that validates `x-openregister-archival` at schema-save time, returning a list of structured errors. `SchemaMapper::insert()` and `SchemaMapper::update()` SHALL invoke this validator alongside the existing lifecycle and aggregations validators; any non-empty error list MUST cause the save to fail with a single aggregated `\Exception` whose message starts `x-openregister-archival: ` (mirrors the lifecycle validator's behaviour).

#### Scenario: Missing retention.default is rejected
- **GIVEN** a schema declares `x-openregister-archival = { retention: {} }`
- **WHEN** the schema is saved
- **THEN** `SchemaMapper::insert()` SHALL throw an `\Exception` whose message contains `archival-retention-default-missing`
- **AND** the schema row SHALL NOT be persisted
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testMissingRetentionDefaultIsRejected and ArchivalDeclarationRefusalsTest::testAnArchivalBlockWithoutRetentionRefusesTheSave}

#### Scenario: Non-ISO-8601 retention.default is rejected
- **GIVEN** a schema declares `x-openregister-archival.retention.default = "30 days"`
- **WHEN** the schema is saved
- **THEN** `SchemaMapper::insert()` SHALL throw an `\Exception` whose message contains `archival-retention-default-malformed`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testMalformedRetentionDefaultIsRejected}

#### Scenario: Rule with non-string condition is rejected
- **GIVEN** a schema declares `x-openregister-archival.retention.rules = [{ condition: 42, retention: "P7D" }]`
- **WHEN** the schema is saved
- **THEN** `SchemaMapper::insert()` SHALL throw an `\Exception` whose message contains `archival-rule-condition-not-string`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testRuleConditionNotStringIsRejected}

#### Scenario: Rule with malformed retention is rejected
- **GIVEN** a schema declares `x-openregister-archival.retention.rules = [{ condition: "statusCode < 400", retention: "1h" }]`
- **WHEN** the schema is saved
- **THEN** `SchemaMapper::insert()` SHALL throw an `\Exception` whose message contains `archival-rule-retention-malformed`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testRuleRetentionMalformedIsRejected}

#### Scenario: Unknown key under retention is rejected
- **GIVEN** a schema declares `x-openregister-archival.retention = { default: "P30D", strategy: "oldest-first" }`
- **WHEN** the schema is saved
- **THEN** `SchemaMapper::insert()` SHALL throw an `\Exception` whose message contains `archival-retention-unknown-key` and mentions `strategy`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testUnknownKeyUnderRetentionIsRejected}

#### Scenario: Unknown key at the top level is reported, not rejected
- **GIVEN** a schema declares `x-openregister-archival = { retention: { default: "P7Y" }, aggregatieniveau: "Dossier" }`
- **WHEN** the schema is saved
- **THEN** the save SHALL succeed
- **AND** `SchemaMapper` SHALL log one warning naming the schema and every ignored key
- **AND** the import of a register declaring that schema SHALL link it, not drop it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Archival\ArchivalAnnotationValidatorTest::testUnknownTopLevelKeyIsReportedAsAWarningNotAnError

#### Scenario: A key the archive reader reads is not unknown
- **GIVEN** a schema declares `x-openregister-archival = { retention: { default: "P7Y" }, category: "1.1", categoryProperty: "selectielijstCategorie", action: "bewaren" }`
- **WHEN** the schema is saved
- **THEN** no `archival-unknown-key` finding SHALL be made, because `ArchivalDeclarationReader` and `ClassificationOverride` read all three keys
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Archival\ArchivalAnnotationValidatorTest::testKeysTheArchiveReaderReadsAreNotUnknown

#### Scenario: Well-formed annotation passes
- **GIVEN** a schema declares `x-openregister-archival.retention = { default: "P30D", rules: [{ condition: "statusCode < 400", retention: "PT1H", reason: "successful integrations" }] }`
- **WHEN** the schema is saved
- **THEN** the save SHALL succeed
- **AND** the annotation SHALL round-trip exactly in subsequent reads
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testWellFormedAnnotationPasses}

### Requirement: DELETE on an archival schema returns 403 SCHEMA_ARCHIVAL_IMMUTABLE

When a schema declares `x-openregister-archival`, `ObjectService::deleteObject()` SHALL reject user-driven delete attempts with `OCA\OpenRegister\Exception\ArchivalImmutableException`. The exception's HTTP code SHALL be `403` and its structured body SHALL be `{ error: "SCHEMA_ARCHIVAL_IMMUTABLE", message, schema, operation: "delete", hint }`. The only exempt caller SHALL be the `OCA\OpenRegister\BackgroundJob\ArchivalRetentionTask` background job, which passes a private `_retentionSweep: true` flag.

#### Scenario: Admin DELETE on an archival schema is rejected
- **GIVEN** the `openconnector/call_log` schema declares `x-openregister-archival`
- **AND** an admin authenticates and a `call_log` row exists with UUID `<uuid>`
- **WHEN** `DELETE /api/objects/openconnector/call_log/<uuid>` is called
- **THEN** the response SHALL be HTTP 403
- **AND** the body SHALL be `{ error: "SCHEMA_ARCHIVAL_IMMUTABLE", schema: "call_log", operation: "delete", ... }`
- **AND** the underlying row SHALL still exist in the magic table
- @e2e exclude {an API refusal with no screen of its own; the 403 and its structured body (`error` SCHEMA_ARCHIVAL_IMMUTABLE, `schema`, `operation` delete, `hint`) are asserted by phpunit:Controller\ObjectsControllerArchivalRefusalTest::testARefusedArchivalDeleteAnswersItsStructuredBody, and that the row is left in place by phpunit:Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden (cases 'archival schema' and 'restrict then archival then ok': the archival row is refused and not deleted)}

#### Scenario: The retention job's deletes via the sweep flag pass through
- **GIVEN** a `call_log` row whose `_created` is older than the matched rule's retention
- **WHEN** `ArchivalRetentionTask` calls `ObjectService::deleteObject($uuid, _retentionSweep: true)`
- **THEN** the immutability gate SHALL be bypassed
- **AND** the row SHALL be deleted via the standard `DeleteObject` handler with an audit-trail entry
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ObjectServiceDeleteObjectGoldenTest::testScenariosMatchTheGolden}

### Requirement: Purging an archival record is refused on the same terms as deleting one

`DELETE /api/deleted/{uuid}` and `DELETE /api/deleted` permanently destroy rows rather than tombstoning them, so they SHALL apply the archival gate that `ObjectService::deleteObject()` applies. When the object's schema declares `x-openregister-archival`, the single-object route SHALL respond `403` with body `{ error: "SCHEMA_ARCHIVAL_IMMUTABLE", message, schema, operation: "purge", hint }`, and the bulk route SHALL count the object as `failed` rather than destroying it. Both routes SHALL fail closed: an object whose schema cannot be resolved SHALL be refused, because an unreadable annotation is indistinguishable from a retained record.

The gate SHALL read `Schema::hasArchivalAnnotation()`, which is the single definition of the rule for both delete routes.

#### Scenario: Purging a live archival record is refused
- **GIVEN** the `dossiq/case` schema declares `x-openregister-archival`
- **AND** an admin authenticates and a live `case` row exists with UUID `<uuid>`
- **WHEN** `DELETE /api/deleted/<uuid>` is called
- **THEN** the response SHALL be HTTP 403 with `error: "SCHEMA_ARCHIVAL_IMMUTABLE"`
- **AND** the underlying row SHALL still exist in the magic table
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by DeletedControllerPurgeGuardTest::testPurgeRefusesALiveArchivalObject}

#### Scenario: Purging a soft-deleted archival record is refused
- **GIVEN** a soft-deleted `case` row on the same archival schema
- **WHEN** `DELETE /api/deleted/<uuid>` is called
- **THEN** the response SHALL be HTTP 403 with `operation: "purge"`
- **AND** the row SHALL still exist
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by DeletedControllerPurgeGuardTest::testPurgeRefusesATrashedArchivalObject}

#### Scenario: Emptying the trash still works for an ordinary record
- **GIVEN** a soft-deleted row on a schema that does NOT declare `x-openregister-archival`
- **WHEN** `DELETE /api/deleted/<uuid>` is called
- **THEN** the response SHALL be HTTP 200 and the row SHALL be destroyed
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by DeletedControllerPurgeGuardTest::testPurgeAllowsATrashedNonArchivalObject}

### Requirement: A live object cannot be purged through the trash endpoints

`DELETE /api/deleted/{uuid}` empties the TRASH. It SHALL refuse any object that is not soft-deleted, with HTTP 400 and `{ error: "Object is not deleted" }`. The soft-delete test SHALL be `ObjectEntity::isSoftDeleted()`; comparing `getDeleted()` with `null` SHALL NOT be used, because `ObjectEntity::$deleted` defaults to `[]` and the row hydrator skips NULL columns, so a live object answers `[]` and such a comparison never refuses anything.

#### Scenario: Purging a live object is refused
- **GIVEN** a live row on any schema
- **WHEN** `DELETE /api/deleted/<uuid>` is called
- **THEN** the response SHALL be HTTP 400 with `error: "Object is not deleted"`
- **AND** the row SHALL still exist
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by DeletedControllerPurgeGuardTest::testPurgeRefusesALiveObject}

#### Scenario: Bulk purge skips live rows
- **GIVEN** a request naming one live row and one soft-deleted non-archival row
- **WHEN** `DELETE /api/deleted` is called
- **THEN** exactly one row SHALL be destroyed and the live row SHALL be counted as `failed`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by DeletedControllerPurgeGuardTest::testPurgeMultipleRefusesLiveAndArchivalRows}

### Requirement: Schema-wide object deletion is refused on an archival schema

`SchemaDeletionService` is the single implementation of "delete every object of a schema", reached by `POST /api/bulk/{register}/{schema}/delete-objects`, its legacy twin `/delete-schema`, `DELETE /api/schemas/{id}?deleteObjects=true` and `occ openregister:schemas:prune-retired`. It SHALL apply the archival gate that `ObjectService::deleteObject()` applies, reading `Schema::hasArchivalAnnotation()` rather than the annotation itself.

`deleteObjectsBySchema()` SHALL refuse an archival schema unconditionally and SHALL expose no override parameter: both of its callers are HTTP routes, and an override they could pass through would put archival destruction back on the network. `cascadeDeleteSchema()` SHALL refuse unless the caller passes a `SchemaTeardownOverride` with `archivalSchema` set, which only `occ openregister:schemas:prune-retired --force-archival` passes — the same bargain `occ openregister:objects:purge --force` strikes, on the same reasoning that shell access is an authorization boundary an HTTP caller cannot cross.

`--force-archival` SHALL be a distinct flag from `--force`. `--force` means "this schema still owns objects"; an operator pruning a retired test schema passes it without having said anything about retained records, so it MUST NOT authorise their destruction.

The refusal SHALL surface as HTTP 403 with the `{ error: "SCHEMA_ARCHIVAL_IMMUTABLE", message, schema, operation, hint }` body, on both the bulk routes and the schema cascade — not as a 500, which would read as an endpoint bug rather than as the platform protecting a retained record.

The audit trail SHALL NOT be treated as a substitute for the record. `SchemaDeletionService` writes a hash-chained audit entry per object before removing it, but an entry recording that a record was destroyed does not discharge an obligation to retain it.

#### Scenario: Bulk delete-objects on an archival schema destroys nothing
- **GIVEN** the `dossiq/retained-case` schema declares `x-openregister-archival` and its magic table holds 3 rows
- **WHEN** `POST /api/bulk/{register}/retained-case/delete-objects` is called with `{"hardDelete": true}`
- **THEN** the response SHALL be HTTP 403 with `error: "SCHEMA_ARCHIVAL_IMMUTABLE"` and `operation: "delete"`
- **AND** all 3 rows SHALL still exist in the magic table
- **AND** no `schema.cascade_delete` audit entry SHALL be written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SchemaDeletionArchivalGateTest::testBulkSchemaDeleteRefusesAnArchivalSchema

#### Scenario: A soft schema-wide delete is refused too
- **WHEN** the same call is made with `{"hardDelete": false}`
- **THEN** the response SHALL be HTTP 403 and no row SHALL be tombstoned
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\SchemaDeletionArchivalGateTest::testBulkSoftDeleteIsRefusedAsWell

#### Scenario: The HTTP schema cascade on an archival schema is refused
- **WHEN** `DELETE /api/schemas/{id}?deleteObjects=true` names the archival schema
- **THEN** the response SHALL be HTTP 403 with `error: "SCHEMA_ARCHIVAL_IMMUTABLE"`
- **AND** no transaction SHALL be opened, no row removed, no magic table dropped, and the schema entity SHALL still exist
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by SchemasDestroySafetyTest::testCascadeOnAnArchivalSchemaIsRefusedWith403 and SchemaDeletionArchivalGateTest::testCascadeRefusesAnArchivalSchema}

#### Scenario: The prune CLI refuses without the archival flag
- **WHEN** `occ openregister:schemas:prune-retired --app dossiq --slug retained-case --apply --force` names the archival schema
- **THEN** the command SHALL skip it, SHALL name `x-openregister-archival` and `--force-archival`, and SHALL destroy nothing
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PruneRetiredSchemasArchivalTest::testForceAloneDoesNotPruneAnArchivalSchema}

#### Scenario: The prune CLI proceeds with the archival flag and says so
- **WHEN** the same command is re-run with `--force-archival`
- **THEN** the cascade SHALL run and the output SHALL mark the schema as holding ARCHIVAL RECORDS
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PruneRetiredSchemasArchivalTest::testForceArchivalPrunesAndNamesTheRecords}

#### Scenario: An ordinary schema is unaffected
- **GIVEN** a schema that does NOT declare `x-openregister-archival`
- **WHEN** any of these paths deletes its objects
- **THEN** the deletion SHALL succeed exactly as before, reporting the count and the UUIDs
- @e2e exclude {a delete path with no screen of its own; asserted by phpunit:Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden (the cases on a schema without the annotation delete and report the count and uuids, and in 'restrict then archival then ok' the ordinary row is deleted next to a refused archival one)}

### Requirement: A failed bulk upsert never resolves itself by dropping the table

`MagicMapper::bulkUpsert()` recovers from a missing magic table by creating it and retrying. The recovery SHALL create only a table that is actually absent, verified against the live connection. It MUST NOT reach `ensureTableForRegisterSchema(force: true)` while the table exists, because that drops the table before recreating it and destroys every row with no audit entry.

The message test that selects this recovery is wider than a missing table: PostgreSQL phrases a missing COLUMN (42703) as `column "x" of relation "y" does not exist`, which matches the same substring as a missing relation (42P01). A failure that is not a missing table SHALL be re-thrown.

#### Scenario: An error naming an existing table is surfaced, not resolved destructively
- **GIVEN** a populated magic table for a register/schema pair
- **WHEN** `bulkUpsert()` fails with an error whose message contains `does not exist` while that table exists
- **THEN** the original exception SHALL propagate
- **AND** the table SHALL NOT be dropped and its rows SHALL remain
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by MagicMapperBulkUpsertRecoveryGoldenTest::testAnExistingTableIsNeverRecreated}

### Requirement: An administrative CLI purge is the only path that can destroy an archival record

The platform SHALL ship `occ openregister:objects:purge <uuid>...`. It SHALL be dry-run by default and write only with `--apply`. Without `--force` it SHALL refuse an archival record and SHALL refuse a live (not soft-deleted) object. With `--force` it SHALL destroy either, and SHALL name the record as archival in its output.

This is deliberately a CLI surface: `occ` requires shell access to the server, which is an authorization boundary an HTTP caller cannot cross, and it is the sanctioned path for removing a record created in error or a test fixture on an archival schema.

#### Scenario: Archival record refused without force
- **WHEN** `occ openregister:objects:purge <uuid> --apply` names a row on an archival schema
- **THEN** the command SHALL exit non-zero, SHALL name `x-openregister-archival`, and SHALL destroy nothing
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PurgeObjectCommandTest::testRefusesAnArchivalRecordWithoutForce}

#### Scenario: Force purges an archival record
- **WHEN** `occ openregister:objects:purge <uuid> --apply --force` names the same row
- **THEN** the command SHALL exit zero, SHALL report the row as an ARCHIVAL RECORD, and the row SHALL be destroyed
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PurgeObjectCommandTest::testForcePurgesAnArchivalRecord}

### Requirement: RetentionConditionEvaluator parses the minimal condition DSL

The platform SHALL ship `OCA\OpenRegister\Service\Archival\RetentionConditionEvaluator` exposing `evaluate(string $condition, array $row): bool`. The grammar SHALL be exactly `<field> <op> <literal>` with operators `<`, `<=`, `==`, `!=`, `>=`, `>` and literals: integer, float, single- or double-quoted string, `true`, `false`, `null`. A field absent from `$row` SHALL evaluate to `false` (no rule match). A malformed condition SHALL throw `\InvalidArgumentException` and SHALL NOT crash the cron — callers are responsible for catching and logging.

#### Scenario: Numeric comparison
- **WHEN** `evaluate("statusCode < 400", ["statusCode" => 200])`
- **THEN** result SHALL be `true`

- **WHEN** `evaluate("statusCode >= 400", ["statusCode" => 200])`
- **THEN** result SHALL be `false`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionConditionEvaluatorTest::testNumericLessThanTrue and RetentionConditionEvaluatorTest::testGreaterOrEqual}

#### Scenario: String equality
- **WHEN** `evaluate("status == 'success'", ["status" => "success"])`
- **THEN** result SHALL be `true`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionConditionEvaluatorTest::testEqualityStringSingleQuoted}

#### Scenario: Missing field
- **WHEN** `evaluate("statusCode < 400", ["foo" => "bar"])`
- **THEN** result SHALL be `false` (no exception)
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionConditionEvaluatorTest::testMissingFieldReturnsFalse}

#### Scenario: Malformed condition
- **WHEN** `evaluate("statusCode 400", ["statusCode" => 200])`
- **THEN** the call SHALL throw `\InvalidArgumentException`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionConditionEvaluatorTest::testMalformedConditionThrows}

### Requirement: RetentionEvaluator computes effectiveRetention, matchedRule, expiresAt

`OCA\OpenRegister\Service\Archival\RetentionEvaluator::evaluate(array $annotation, array $row, \DateTimeInterface $createdAt): array` SHALL return `{ effectiveRetention: string, matchedRule: int|null, expiresAt: string }`. Rules are evaluated in declared order; first match wins. If no rule matches, `effectiveRetention` falls back to `retention.default` and `matchedRule` is `null`. `expiresAt` SHALL be `createdAt + DateInterval(effectiveRetention)` formatted as ISO-8601 (`\DateTimeInterface::ATOM`).

#### Scenario: First matching rule wins
- **GIVEN** annotation `retention.rules = [{ condition: "statusCode < 400", retention: "PT1H" }, { condition: "statusCode >= 400", retention: "P30D" }]`
- **AND** row `{ statusCode: 200 }` created at 2026-01-01T00:00:00+00:00
- **WHEN** `evaluate(...)` is called
- **THEN** result SHALL be `{ effectiveRetention: "PT1H", matchedRule: 0, expiresAt: "2026-01-01T01:00:00+00:00" }`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionEvaluatorTest::testFirstMatchingRuleWins}

#### Scenario: Falls back to default when no rule matches
- **GIVEN** annotation `retention = { default: "P30D", rules: [{ condition: "statusCode < 400", retention: "PT1H" }] }`
- **AND** row `{ statusCode: 500 }` created at 2026-01-01T00:00:00+00:00
- **WHEN** `evaluate(...)` is called
- **THEN** result SHALL be `{ effectiveRetention: "P30D", matchedRule: null, expiresAt: "2026-01-31T00:00:00+00:00" }`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionEvaluatorTest::testFallsBackToDefaultWhenNoRuleMatches}

### Requirement: ArchivalRetentionTask sweeps expired rows hourly

The platform SHALL register `OCA\OpenRegister\BackgroundJob\ArchivalRetentionTask` as a `<job>` element under `<background-jobs>` in `appinfo/info.xml`. The task SHALL run on a 1-hour interval, marked `TIME_INSENSITIVE`, single-instance. Per execution it SHALL: (a) enumerate every schema whose `configuration['x-openregister-archival']` is set; (b) for each, resolve the magic table via `MagicTableHandler::getTableNameForRegisterSchema()`; (c) iterate rows with native SQL, run `RetentionEvaluator::evaluate()` per row, delete rows whose `expiresAt < now()` via `ObjectService::deleteObject(..., _retentionSweep: true)`; (d) emit one structured log entry per schema: `{schemaSlug, scanned, expired, deleted}`.

#### Scenario: Backdated row past retention is deleted
- **GIVEN** the `openconnector/call_log` schema declares `x-openregister-archival.retention.default = "P30D"`
- **AND** a row exists with `_created = now() - 35 days` and no rule that matches it
- **WHEN** `ArchivalRetentionTask::run()` executes
- **THEN** the row SHALL be deleted from the magic table
- **AND** the cron log SHALL contain `{ schemaSlug: "call_log", scanned: N, expired: 1, deleted: 1 }`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalRetentionTaskTest::testRunDeletesExpiredAndKeepsLiveRow}

#### Scenario: Row within retention is kept
- **GIVEN** a `call_log` row with `_created = now() - 10 minutes` matched by a rule with `retention: "PT1H"`
- **WHEN** `ArchivalRetentionTask::run()` executes
- **THEN** the row SHALL still exist
- **AND** the cron log's `deleted` count SHALL NOT include this row
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalRetentionTaskTest::testRunKeepsAllLiveRows and ArchivalRetentionTaskTest::testRunDeletesExpiredAndKeepsLiveRow}

### Requirement: GET on an archival schema row surfaces _retention block

When an object carries any archival obligation, the renderer SHALL attach a
`_retention` block to the JSON response holding the RESOLVED archival decision
that `ArchivalDecisionResolver` merges from the stored retention block, the
record's own ZGW archival properties, the schema's `x-openregister-archival`
evaluation, the TMLO block and any legal hold. The block SHALL be absent when
nothing established a decision.

The decision's keys are MDTO concepts under English names: `appraisal`,
`retentionPeriod`, `disposalDate`, `recordState`, `immutable`,
`disposalCategory`, `basis`, `source`, `sourceVersion`, `sourceConsultedAt` and
`legalHold`. A key SHALL be omitted rather than nulled when nothing established
it, because an absent key is silence and a null is an answer.

The schema annotation's own evaluation — `{ effectiveRetention, matchedRule,
expiresAt }` — is one of the five inputs, not the block itself. It SHALL be
passed through under `_retention.annotation` so a wrong disposal date can be
traced back to the rule that produced it.

The passed-through evaluation SHALL carry `defaulted`. It is `false` when a rule
fired, and `matchedRule` then names that rule's index. It is `true` when no rule
matched and `retention.default` applied, and `matchedRule` is then omitted.
"No rule matched" is an answer, so it SHALL NOT travel as a null: a GET omits
null values from every response unless `_empty=true` is passed.

The `_retention` block SHALL be identical on every verb that returns the
object. The create, update and patch responses and a later GET of the same
object SHALL carry the same block, key for key.

#### Scenario: Archival row read shows the resolved decision
- **GIVEN** a `call_log` row with `statusCode: 200` and `_created` 30 minutes ago
- **AND** the schema declares `retention.rules = [{ condition: "statusCode < 400", retention: "PT1H" }]` and `retention.default = "P30D"`
- **WHEN** `GET /api/objects/openconnector/call_log/<uuid>` returns the row
- **THEN** the JSON SHALL include `"_retention"` carrying `"retentionPeriod": "PT1H"`, `"disposalDate": "<created+1h>"` and `"basis": "schema_annotation"`
- **AND** `_retention.annotation` SHALL carry `{ "effectiveRetention": "PT1H", "matchedRule": 0, "defaulted": false, "expiresAt": "<created+1h, ATOM>" }`
- @e2e exclude resolver-internal, the decision a read and a create compute is not a screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ArchivalDecisionResolverTest::testAMatchedRuleKeepsItsIndexAndIsNotDefaulted

#### Scenario: No matching rule reads the same on create and on read
- **GIVEN** the same schema annotation
- **WHEN** a `call_log` row with `statusCode: 500` is created, so no rule matches
- **THEN** the create response's `_retention.annotation` SHALL carry `{ "effectiveRetention": "P30D", "defaulted": true, "expiresAt": "<created+30d, ATOM>" }`
- **AND** it SHALL NOT carry `matchedRule`
- **AND** no key anywhere in `_retention` SHALL hold `null`
- **AND** `GET /api/objects/openconnector/call_log/<uuid>` SHALL return a `_retention` block identical to the create response's
- @e2e exclude resolver-internal, the decision a read and a create compute is not a screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ArchivalDecisionResolverTest::testNoMatchedRuleIsReportedAsDefaultedAndNothingIsNulled and phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ArchivalDecisionResolverTest::testTheDecisionIsUnchangedByTheReadPathStrip

#### Scenario: Non-archival schema read does not show _retention
- **GIVEN** a `register/widget` schema with no `x-openregister-archival`
- **WHEN** a widget row is read
- **THEN** the JSON response SHALL NOT include a `_retention` key
- @e2e exclude {an object read's serialised shape, no screen of its own; asserted by phpunit:Db\ObjectEntityArchivalRetentionTest::testRetentionBlockAbsentWhenNotSet (an object with no archival retention serialises without `_retention`; the paired testRetentionBlockPresentWhenSet shows the key appears once one is set)}

### Requirement: A schema may declare the archival facts MDTO asks for

Beside `retention`, the `x-openregister-archival` annotation MAY declare
`aggregationLevel`, `useRestriction` and `temporalCoverage`. Before this,
nothing in openregister wrote any of the three, so an MDTO export could only
omit them, and an omission reads exactly like a record that genuinely has none
(archival-conformance finding A3).

`temporalCoverage` SHALL name date PROPERTIES on the record
(`startProperty`, and optionally `endProperty`), never literal dates. MDTO
defines dekkingInTijd as the period the record's CONTENT pertains to, which
differs per record, so a date on the schema would be the same wrong answer for
every row. This is the mechanic `sourceDateProperty` already uses for a
disposal date.

Resolution order, nearest first: the object's own `retention` block under the
abstract English key, then the `tmlo` block under TMLO's Dutch spelling, then
the schema annotation resolved for that row. `ArchivalDecisionResolver` SHALL
emit whichever source established the fact into `_retention`, and the MDTO
export SHALL carry it.

A fact no source establishes SHALL be ABSENT from `_retention` and from the
export: no placeholder, and identical on create and on read, which is the rule
`UnestablishedValues` applies to the rest of the block.

Validation at schema save SHALL REPORT an unknown key at the top level of
`x-openregister-archival` and SHALL NOT refuse the schema for one: the key
declares nothing, so ignoring it loses nothing, while refusing it costs the
whole schema and, at import, every object that needed it. This is the rule R07
already applies to an unknown `x-openregister-*` key one level up, which is
dropped with a warning rather than refused; a key inside the annotation SHALL
NOT be stricter than the key that contains it.

Unknown keys inside each BLOCK (`retention`, `useRestriction`,
`temporalCoverage`) SHALL still refuse the schema, as they already did: those
sit beside a fact the schema is actually declaring, where a typo changes the
meaning of a declaration rather than adding an inert one.

Validation SHALL also refuse a term outside the MDTO begrippenlijst the element
cites:
`Aggregatieniveaus` for `aggregationLevel` and `BeperkingGebruikTypeLijst` for
`useRestriction.type`. Both lists are formally OPEN, so this is stricter than
MDTO, and deliberately: the exported element names the list it took the term
from, so a term absent from that list would make the document claim a
provenance it does not have. Supporting a local term means letting a schema
name its own begrippenlijst, which is a change to the annotation's shape.

`MdtoTerms` SHALL be the one home for those lists, so the check that refuses a
term and the document that cites it cannot disagree.

#### Scenario: A schema declares the three facts
- **GIVEN** a schema whose `x-openregister-archival` declares `aggregationLevel: Dossier`, a `useRestriction` and a `temporalCoverage` naming `startProperty`
- **WHEN** a row of that schema is read
- **THEN** `_retention` SHALL carry `aggregationLevel`, `useRestriction` and `temporalCoverage`, the last resolved from the row's own properties
- @e2e exclude read and export payloads, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ObjectArchivalAnnotationLookupTest::testASchemaDeclaringTheThreeFactsCarriesThemResolvedFromTheRow

#### Scenario: The object overrides its schema
- **GIVEN** a row whose `retention` block carries `aggregationLevel: Archiefstuk` while its schema declares `Dossier`
- **THEN** `_retention` and the MDTO export SHALL carry `Archiefstuk`
- @e2e exclude read and export payloads, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ArchivalDecisionResolverTest::testTheObjectOverridesTheSchema and phpunit:OCA\OpenRegister\Tests\Unit\Service\Edepot\MdtoSourceReaderFactsDirectTest::testTheObjectsOwnLevelOverridesTheSchemas

#### Scenario: An undeclared fact is absent, not defaulted
- **GIVEN** a row whose schema declares none of the three and whose own blocks carry none
- **THEN** `_retention` SHALL NOT contain those keys at all, and the MDTO document SHALL NOT contain the elements
- @e2e exclude read and export payloads, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ObjectArchivalAnnotationLookupTest::testAnUndeclaredFactIsAbsentNotDefaulted and phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\ArchivalDecisionResolverTest::testAnUndeclaredFactIsAbsentFromTheDecision

#### Scenario: A term outside the cited begrippenlijst is refused
- **WHEN** a schema declares `aggregationLevel: Map`, or a `useRestriction.type` that is not a BeperkingGebruikTypeLijst term
- **THEN** the schema save SHALL fail, naming the allowed terms
- @e2e exclude covered by tests/Unit/Service/Archival/ArchivalAnnotationValidatorTest.php::testAggregationLevelOutsideTheListIsRejected and ::testUseRestrictionTypeOutsideTheListIsRejected (phpunit)

#### Scenario: An unknown annotation key is refused
- **WHEN** a schema declares a literal `start` inside `temporalCoverage` (or any unknown key inside a block)
- **THEN** the schema save SHALL fail, naming the allowed keys, so a typo cannot declare nothing in silence
- **AND** an unknown key at the top level of the annotation (such as `aggregatieniveau`) SHALL be reported as a warning naming the key and the allowed keys, not refused (see "Unknown key at the top level is reported, not rejected")
- @e2e exclude covered by tests/Unit/Service/Archival/ArchivalAnnotationValidatorTest.php::testAnUnknownAnnotationKeyIsNamedWithTheAllowedKeys and ::testTemporalCoverageWithALiteralDateIsRejected (phpunit)

### Requirement: The CLI purge MUST accept an import job instead of a list of UUIDs

`occ openregister:objects:purge --import-job <id>` SHALL resolve the objects whose `create`
audit row carries that job id and SHALL purge each with the command's existing rules: dry
run unless `--apply`, an archival record and a live object refused unless `--force`, an
archival record named as such in the output. UUID arguments and `--import-job` MAY be
combined; the command SHALL refuse to run when given neither. In job mode an object that no
longer exists SHALL be reported as already gone and SHALL NOT count as a failure, so the
command can be re-run after a partial purge.

@e2e exclude CLI command with no UI surface. Asserted in tests/Unit/Command/PurgeObjectCommandTest.php (testImportJobPurgesTheObjectsTheJobCreated, testImportJobKeepsTheArchivalRefusal, testImportJobReportsAMissingObjectAsAlreadyGone, testRefusesToRunWithNeitherUuidsNorAnImportJob). Covered by PHPUnit.

#### Scenario: Purging a removed example set

- **GIVEN** an app import job whose objects were soft-deleted by the app's wizard
- **WHEN** `occ openregister:objects:purge --import-job <id> --apply` runs
- **THEN** every non-archival object the job created MUST be destroyed
- **AND** every archival one MUST be refused, naming `--force`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PurgeObjectCommandTest::testImportJobPurgesTheObjectsTheJobCreated and PurgeObjectCommandTest::testImportJobKeepsTheArchivalRefusal}

#### Scenario: Re-running after a partial purge

- **GIVEN** a job whose objects are partly destroyed already
- **WHEN** the command runs again with `--import-job <id> --apply`
- **THEN** the destroyed ones MUST be reported as already gone
- **AND** the exit code MUST be 0 when nothing else failed
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PurgeObjectCommandTest::testImportJobReportsAMissingObjectAsAlreadyGone}

#### Scenario: Nothing named

- **WHEN** the command runs with no UUID and no `--import-job`
- **THEN** it MUST exit 1 and destroy nothing
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by PurgeObjectCommandTest::testRefusesToRunWithNeitherUuidsNorAnImportJob}

### Requirement: A schema may name the property its destruction date comes from

`x-openregister-archival.retention` MAY carry `dateProperty`, the name of an object
property that holds the destruction date an app computed (for example dossiq's
`archiveActionDate`, derived from the case result and its brondatum). When it is
set, `RetentionEvaluator` SHALL use that property's date as `expiresAt` and SHALL
NOT add a duration to `_created`. A row whose named property is empty, absent or
not a calendar date SHALL NOT be due: `expiresAt` is null and the sweep skips the
row. `ArchivalAnnotationValidator` SHALL accept the key and refuse a value that is
not a non-empty string (`archival-retention-date-property-malformed`). A schema
without `dateProperty` SHALL behave exactly as before.

#### Scenario: The stored date is the expiry

- **GIVEN** a schema whose annotation has `retention: {default: "P10Y", dateProperty: "archiveActionDate"}`
- **WHEN** a row with `archiveActionDate: "2031-01-01"` is evaluated
- **THEN** `expiresAt` MUST be `2031-01-01T00:00:00+00:00`, whatever `_created` is
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionEvaluatorTest::testADatePropertyIsTheExpiry}

#### Scenario: An empty date is never due

- **GIVEN** the same schema
- **WHEN** a row whose `archiveActionDate` is empty, absent or a relative phrase is evaluated
- **THEN** `expiresAt` MUST be null
- **AND** the archival sweep MUST NOT delete the row
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionEvaluatorTest::testAnEmptyOrUnusableDatePropertyIsNotDue and ArchivalRowExpiryTest::testADatePropertyDecidesAndAnEmptyOneIsNeverDue}


### Requirement: A retention term can count from the end of a period (REQ-ARC-CF-001)

`x-openregister-archival.retention` MAY carry `countFrom`: `created` (the default, the row's `_created` as before), `monthEnd`, `quarterEnd` or `yearEnd`. With a period end, `RetentionEvaluator` SHALL add the duration to the first moment after the month, quarter or year the row was created in, so a Dutch selectielijst term (counted from 1 January following the year of afhandeling) is expressed as `{default: "P10Y", countFrom: "yearEnd"}` instead of destroying up to 364 days early (#3552 item 3). `dateProperty` still wins when set. `ArchivalAnnotationValidator` SHALL accept the key and refuse any other value (`archival-retention-count-from-unknown`). A schema without `countFrom` SHALL behave exactly as before.

#### Scenario: A ten-year term from the end of the year

- **GIVEN** a schema whose annotation has `retention: {default: "P10Y", countFrom: "yearEnd"}`
- **WHEN** a row created on 2026-05-14 is evaluated
- **THEN** `expiresAt` MUST be `2037-01-01T00:00:00+00:00`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by RetentionEvaluatorTest::testATermCanCountFromTheEndOfAPeriod}

#### Scenario: A misspelt period is refused

- **WHEN** a schema is saved with `countFrom: "yearend"`
- **THEN** the save is refused with `archival-retention-count-from-unknown`
- @e2e exclude {no screen: the annotation is validated and evaluated server-side on schema save, delete, purge, the retention job and occ commands; no page shows these validation codes, sweep results or CLI output; asserted by ArchivalAnnotationValidatorTest::testCountFromIsAcceptedWithAKnownValue}

