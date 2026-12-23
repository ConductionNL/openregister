<?php

/**
 * OpenRegister Schema Deletion Service
 *
 * Owns schema-wide object deletion and the schema-teardown cascade:
 * every object of a schema is snapshotted to the (hash-chained) audit trail
 * before its row is removed, and — for the cascade — the schema's now-empty
 * magic table is dropped and the schema entity deleted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Class SchemaDeletionService
 *
 * Single implementation of "delete every object of a schema", shared by the bulk
 * endpoints (`POST /api/bulk/{register}/{schema}/delete-objects`) and the schema
 * cascade (`DELETE /api/schemas/{id}?deleteObjects=true`).
 *
 * The cascade is deliberately split into two phases (see design D2):
 *
 *   Phase 1 (one transaction) — audit every object, hard-delete the rows, delete
 *   the schema entity, commit. Any failure rolls the whole thing back, so a
 *   committed audit entry always implies a genuinely deleted object.
 *
 *   Phase 2 (after the commit, best effort) — drop the magic tables. `DROP TABLE`
 *   is DDL and causes an implicit commit on MySQL/MariaDB, so it can neither
 *   participate in phase 1's transaction nor be rolled back. A drop failure
 *   therefore leaves an EMPTY orphan table, which is reported honestly as
 *   `tableDropped: false` — it never fails a request whose data work succeeded.
 *
 * ARCHIVAL IMMUTABILITY: a schema declaring `x-openregister-archival` holds records
 * its operator is legally required to retain, so neither entry point will destroy its
 * objects. `deleteObjectsBySchema()` refuses outright; `cascadeDeleteSchema()` refuses
 * unless an operator authorises the destruction explicitly from the CLI. See
 * {@see self::rejectIfArchivalImmutable()} for why the audit trail is not a substitute
 * for the record.
 *
 * KEPT ROWS: a frozen, archived or locked row refuses every whole-table delete. Every
 * entry point checks inside its transaction, with the rows held by a row lock until it
 * ends, and refuses before any row is touched. Only the cascade can be forced, from the
 * CLI, and a forced teardown leaves its own audit entry.
 *
 * KNOWN LIMIT: the cascade is synchronous, and its audit writes are inherently
 * sequential (hash-chained, ADR-003). A schema with far more than ~10k objects will
 * make the request slow and may hit the PHP time limit. Because phase 1 is
 * transactional, such a timeout rolls back cleanly — the failure is slow, not dirty.
 * Moving very large cascades to a background job is deferred, not designed away.
 *
 * @package OCA\OpenRegister\Service
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-schema-wide-object-deletion-is-available-as-a-bulk-operation
 */
class SchemaDeletionService implements SchemaTeardownInterface {

	/**
	 * Audit action recorded for every object removed by a schema-wide delete.
	 *
	 * @var string
	 */
	public const ACTION_CASCADE_DELETE = 'schema.cascade_delete';

	/**
	 * Trigger context for objects removed because their schema is being deleted.
	 *
	 * @var string
	 */
	public const TRIGGER_SCHEMA_DELETION = 'schema_deletion';

	/**
	 * Trigger context for objects removed via the bulk delete-objects endpoints.
	 *
	 * @var string
	 */
	public const TRIGGER_BULK_DELETE = 'bulk_schema_delete';

	/**
	 * Trigger context for objects removed via the bulk delete-register endpoint.
	 *
	 * @var string
	 */
	public const TRIGGER_BULK_REGISTER_DELETE = 'bulk_register_delete';

	/**
	 * SchemaDeletionService constructor.
	 *
	 * @param SchemaCascadeRun     $cascades The cascade and whole-table delete transactions.
	 * @param SchemaDeletionStores $stores   The object, register, schema and audit trail mappers.
	 * @param LoggerInterface      $logger   Logger.
	 */
	public function __construct(
		private readonly SchemaCascadeRun $cascades,
		private readonly SchemaDeletionStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Delete every object of a register/schema pair, without deleting the schema.
	 *
	 * Backs `POST /api/bulk/{register}/{schema}/delete-objects` (and its legacy
	 * twin `/delete-schema`). Each object is snapshotted to the audit trail before
	 * its row is touched, because `MagicMapper::deleteObjectsBySchema()` returns
	 * only a count and cannot tell us afterwards what it removed. The check, the audit
	 * and the delete share one transaction.
	 *
	 * ARCHIVAL SCHEMAS ARE REFUSED OUTRIGHT. Both callers are HTTP routes, and the
	 * spec's answer for an HTTP caller is the same at every door: an archival record
	 * leaves only through the retention cron or the `occ` purge. There is no override
	 * parameter here on purpose — an override this method accepted would be reachable
	 * over HTTP the moment a controller passed it through.
	 *
	 * @param RegisterSchemaRef    $table   The register id and the schema id.
	 * @param TableDeletionOptions $options Hard or soft, and the audit trigger (the bulk delete trigger when unset).
	 *
	 * @throws ArchivalImmutableException If the schema declares `x-openregister-archival`.
	 * @throws Throwable If the register or schema cannot be resolved, or deletion fails.
	 *
	 * @return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int} The deletion result.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function deleteObjectsBySchema(RegisterSchemaRef $table, TableDeletionOptions $options = new TableDeletionOptions()): array {
		$register = $this->stores->registerMapper->find(id: (int)$table->register);
		$run      = new TableDeletionRun(
			register: $register,
			hardDelete: $options->hardDelete,
			triggeredBy: ($options->triggeredBy ?? self::TRIGGER_BULK_DELETE)
		);

		return $this->deleteSchemaObjects(run: $run, schemaId: (int)$table->schema);
	}//end deleteObjectsBySchema()

	/**
	 * Delete all objects of one schema in the run's register, refusing an archival schema.
	 *
	 * @param TableDeletionRun $run      The register, the hard-delete flag and the trigger.
	 * @param int              $schemaId The schema whose objects are deleted.
	 *
	 * @return array{deleted_count: int, deleted_uuids: list<string>, schema_id: int}
	 *
	 * @throws ArchivalImmutableException When the schema carries an archival annotation.
	 * @throws Throwable When the transaction fails (rolled back).
	 */
	private function deleteSchemaObjects(TableDeletionRun $run, int $schemaId): array {
		$schema = $this->stores->schemaMapper->find(id: $schemaId);

		$this->rejectIfArchivalImmutable(schema: $schema, operation: 'delete');

		$result = $this->cascades->deleteInOneTransaction(run: $run, schemas: [$schema]);

		return ['deleted_count' => $result['deleted_count'], 'deleted_uuids' => $result['deleted_uuids'], 'schema_id' => $schemaId];
	}//end deleteSchemaObjects()

	/**
	 * Resolve the schemas a register lists, the way the retention sweep does.
	 *
	 * Mirrors `RetentionRowScanner::magicTableSources()`: the register's own
	 * `schemas` list is the authority for which (register, schema) pairs exist.
	 * A listed id that no schema answers to is skipped with a warning rather than
	 * thrown on, because it cannot have a magic table this service could reach.
	 *
	 * Public so the controller can gate every schema on its manage permission
	 * against exactly the set this service is about to empty.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, Schema> The resolvable schemas, in the register's order.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
	 */
	public function resolveSchemasOfRegister(Register $register): array {
		$schemas = [];
		foreach ($register->getSchemas() as $schemaId) {
			$schema = $this->listedSchema(register: $register, schemaId: $schemaId);
			if ($schema !== null) {
				$schemas[] = $schema;
			}
		}

		return $schemas;
	}//end resolveSchemasOfRegister()

	/**
	 * A schema a register lists, or null (logged) when it does not resolve.
	 *
	 * @param Register $register The register.
	 * @param mixed    $schemaId The listed schema id.
	 *
	 * @return Schema|null
	 */
	private function listedSchema(Register $register, mixed $schemaId): ?Schema {
		try {
			return $this->stores->schemaMapper->find(id: (int)$schemaId);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SchemaDeletionService] Register lists a schema that does not resolve; skipped',
				context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => (int)$register->getId(), 'schemaId' => (string)$schemaId]
					+ ['error' => $e->getMessage()]
			);
			return null;
		}
	}//end listedSchema()

	/**
	 * Delete every object of every schema a register lists, without deleting either.
	 *
	 * Backs `POST /api/bulk/{register}/delete-register`, which until now called a
	 * stub that threw on every request. It runs the same audited per-pair delete
	 * as {@see self::deleteObjectsBySchema()}, over the pairs
	 * {@see self::resolveSchemasOfRegister()} names.
	 *
	 * ARCHIVAL SCHEMAS REFUSE THE WHOLE REQUEST, AND THEY DO IT FIRST. Every schema
	 * is checked before any row is touched: checked inside the loop instead, a
	 * register listing a plain schema ahead of an archival one would be half emptied
	 * by the time the refusal came. There is no override, for the reason
	 * {@see self::deleteObjectsBySchema()} gives: this is an HTTP door.
	 *
	 * ONE TRANSACTION. The pairs are emptied together or not at all, like phase 1
	 * of {@see self::cascadeDeleteSchema()}.
	 *
	 * @param Register             $register The register whose objects are deleted.
	 * @param TableDeletionOptions $options  Hard or soft, and the audit trigger (the bulk register delete trigger when unset).
	 *
	 * @throws ArchivalImmutableException If any schema of the register is archival (nothing is deleted).
	 * @throws Throwable If a delete fails (everything is rolled back).
	 *
	 * @return array{deleted_count: int, deleted_uuids: array<int, string>, register_id: int} The deletion result.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
	 */
	#[\Override]
	public function deleteObjectsByRegister(Register $register, TableDeletionOptions $options = new TableDeletionOptions()): array {
		$triggeredBy = ($options->triggeredBy ?? self::TRIGGER_BULK_REGISTER_DELETE);

		return $this->deleteRegisterObjects(run: new TableDeletionRun(register: $register, hardDelete: $options->hardDelete, triggeredBy: $triggeredBy));
	}//end deleteObjectsByRegister()

	/**
	 * Delete all objects of every schema of the run's register, refusing archival schemas.
	 *
	 * @param TableDeletionRun $run The register, the hard-delete flag and the trigger.
	 *
	 * @return array{deleted_count: int, deleted_uuids: list<string>, register_id: int}
	 *
	 * @throws ArchivalImmutableException When any schema carries an archival annotation.
	 * @throws Throwable When the transaction fails (rolled back).
	 */
	private function deleteRegisterObjects(TableDeletionRun $run): array {
		$schemas = $this->resolveSchemasOfRegister(register: $run->register);

		foreach ($schemas as $schema) {
			$this->rejectIfArchivalImmutable(schema: $schema, operation: 'delete');
		}

		$result = $this->cascades->deleteInOneTransaction(run: $run, schemas: $schemas);

		return ['deleted_count' => $result['deleted_count'], 'deleted_uuids' => $result['deleted_uuids'], 'register_id' => (int)$run->register->getId()];
	}//end deleteRegisterObjects()

	/**
	 * Cascade-delete a schema: its objects, its magic tables, and the schema itself.
	 *
	 * Phase 1 (transactional): audit + hard-delete every object of every magic table
	 * belonging to this schema, then delete the schema entity, then commit. Any
	 * failure rolls the entire phase back and the exception propagates (HTTP 500).
	 *
	 * Phase 2 (post-commit, best effort): drop the now-empty magic tables. A failure
	 * here is logged at WARNING and reported as `tableDropped: false`; the request
	 * still succeeds, because the caller's intent is already satisfied and DDL is not
	 * rollbackable on MySQL/MariaDB.
	 *
	 * KEPT ROWS ARE REFUSED THE SAME WAY: a frozen, archived or locked row stops the
	 * teardown before any row is touched, and so does a non-empty table nothing can
	 * read. `occ openregister:schemas:prune-retired --force-kept-rows` lifts that. Any
	 * lift that removes something protected writes one
	 * {@see self::ACTION_FORCED_TEARDOWN} entry inside phase 1.
	 *
	 * ARCHIVAL SCHEMAS ARE REFUSED UNLESS THE CALLER OVERRIDES EXPLICITLY, and the
	 * override is an argument rather than a default because the two callers do not
	 * carry the same authority. `DELETE /api/schemas/{id}?deleteObjects=true` never
	 * passes it: an HTTP caller cannot destroy a legally retained record, exactly as
	 * at the other three doors. `occ openregister:schemas:prune-retired` passes it
	 * only when the operator typed `--force-archival`, which is the same bargain
	 * `occ openregister:objects:purge --force` already strikes — shell access is an
	 * authorization boundary an HTTP request cannot cross, and the operator has to
	 * name the archival records out loud rather than sweep them up inside a flag
	 * they passed for another reason.
	 *
	 * @param Schema $schema The schema to tear down.
	 * @param SchemaTeardownOverride $override What an operator lifted from the CLI; nothing by default.
	 *
	 * @throws ArchivalImmutableException If the schema is archival and no override was given.
	 * @throws Throwable If a kept row refuses, see {@see SchemaTeardownGuard::assertNoneKept()}, or phase 1 fails (nothing is deleted).
	 *
	 * @return array{deletedCount: int, deletedUuids: array<int, string>, tableDropped: bool} The cascade result.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	#[\Override]
	public function cascadeDeleteSchema(
		Schema $schema,
		SchemaTeardownOverride $override = new SchemaTeardownOverride(),
	): array {
		if ($override->archivalSchema === false) {
			$this->rejectIfArchivalImmutable(schema: $schema, operation: 'delete');
		}

		$schemaId = (int)$schema->getId();
		$result   = $this->cascades->run(schema: $schema, override: $override);
		$tableDropped = $result['tableDropped'];
		$removed  = ['deletedCount' => $result['deletedCount'], 'deletedUuids' => $result['deletedUuids']];

		$done = ['schemaId' => $schemaId, 'schemaSlug' => $schema->getSlug(), 'deletedCount' => $removed['deletedCount'], 'tableDropped' => $tableDropped];
		$this->logger->info(message: '[SchemaDeletionService] Cascade deleted schema', context: ['file' => __FILE__, 'line' => __LINE__] + $done);

		return ($removed + ['tableDropped' => $tableDropped]);
	}//end cascadeDeleteSchema()

	/**
	 * How many rows of the schema refuse a teardown unless it is forced.
	 *
	 * @param Schema $schema The schema to count for.
	 *
	 * @return int The number of frozen, archived, locked or unreadable rows.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	#[\Override]
	public function countKeptRows(Schema $schema): int {
		return $this->cascades->countKeptRows(schema: $schema);
	}//end countKeptRows()

	/**
	 * How many objects `cascadeDeleteSchema()` would destroy: every row of every magic
	 * table resolved for the schema, the same rows the delete enumerates.
	 *
	 * @param Schema $schema The schema to count for.
	 *
	 * @return int The number of objects a cascade delete would remove.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	#[\Override]
	public function countObjectsCascadeWouldDelete(Schema $schema): int {
		return $this->cascades->countObjectsCascadeWouldDelete(schema: $schema);
	}//end countObjectsCascadeWouldDelete()

	/**
	 * Drop the schema's magic tables, but only when they hold no rows at all. Never throws.
	 *
	 * @param Schema $schema The schema whose tables should be reclaimed.
	 *
	 * @return bool True when no magic table for this schema remains.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function dropEmptyTablesForSchema(Schema $schema): bool {
		return $this->cascades->dropEmptyTablesForSchema(schema: $schema);
	}//end dropEmptyTablesForSchema()

	/**
	 * Refuse to destroy the objects of a schema that holds legally retained records.
	 *
	 * THE ONE PLACE THIS SERVICE DECIDES A SCHEMA-WIDE DELETE IS NOT ALLOWED.
	 *
	 * The condition is not restated here: it is read from
	 * {@see Schema::hasArchivalAnnotation()}, the single definition of "is archival"
	 * that `ObjectService::deleteObject()`, `ObjectService::rejectIfArchivalImmutable()`,
	 * `DeletedController::destroy()` and `occ openregister:objects:purge` all ask. A
	 * fifth reading of the annotation is a fifth chance to disagree with the other four.
	 *
	 * The gate sits in this service rather than in its callers because this service is
	 * the single implementation of "delete every object of a schema": both bulk routes,
	 * the HTTP cascade and the prune CLI reach the destruction through here, so a future
	 * caller inherits the refusal instead of having to remember it.
	 *
	 * WHY REFUSE RATHER THAN PERMIT-WITH-AUDIT. This service audits every object into the
	 * hash-chained trail before dropping it, which is genuinely a design for deliberate
	 * destruction — but an audit entry records that a record was destroyed, it is not the
	 * record. A retention obligation is discharged by still holding the row, so the audit
	 * trail cannot stand in for it, and the fact that this path destroys carefully is not
	 * a reason to let it destroy here.
	 *
	 * @param Schema $schema The schema whose objects are about to be destroyed.
	 * @param string $operation The operation name reported in the structured error body.
	 *
	 * @throws ArchivalImmutableException When the schema declares `x-openregister-archival`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	private function rejectIfArchivalImmutable(Schema $schema, string $operation): void {
		if ($schema->hasArchivalAnnotation() === false) {
			return;
		}

		$this->logger->warning(
			message: '[SchemaDeletionService] Refused a schema-wide delete on an archival schema',
			context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => (int)$schema->getId(), 'schemaSlug' => $schema->getSlug()]
				+ ['operation' => $operation]
		);

		throw new ArchivalImmutableException(
			schemaIdentifier: ($schema->getSlug() ?? (string)$schema->getId()),
			operation: $operation
		);
	}//end rejectIfArchivalImmutable()
}//end class
