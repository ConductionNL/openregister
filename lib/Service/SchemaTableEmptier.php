<?php

/**
 * OpenRegister Schema Table Emptier
 *
 * Empties one register/schema table for a schema-wide delete: every row is
 * snapshotted to the (hash-chained) audit trail before the table is emptied.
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

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCP\IDBConnection;
use Throwable;

/**
 * Audits and empties the tables of a schema-wide delete, inside the caller's transaction.
 *
 * Split out of {@see SchemaDeletionService}: the service decides what to delete and
 * holds the transaction, this class reads, audits and removes the rows of one pair.
 *
 * @package OCA\OpenRegister\Service
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-schema-wide-object-deletion-is-available-as-a-bulk-operation
 */
class SchemaTableEmptier {

	/**
	 * SchemaTableEmptier constructor.
	 *
	 * @param IDBConnection        $db     Database connection, for the row lock and the caller's transaction.
	 * @param SchemaDeletionStores $stores The object, register, schema and audit trail mappers.
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly SchemaDeletionStores $stores,
	) {
	}//end __construct()

	/**
	 * The guard of a schema teardown.
	 *
	 * @return SchemaTeardownGuard
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	public function guard(): SchemaTeardownGuard {
		$rows = new WholeTableRows(
			reader: $this->stores->reader,
			tables: $this->stores->tables,
			access: $this->stores->access,
			lock: new WholeTableRowLock(tables: $this->stores->tables, db: $this->db)
		);
		return new SchemaTeardownGuard(rows: $rows, db: $this->db, audit: $this->stores->auditTrailMapper);
	}//end guard()

	/**
	 * Refuse on any kept row first, then delete every schema's rows of the register.
	 *
	 * @param TableDeletionRun $run     The register, the hard-delete flag and the trigger.
	 * @param array<Schema>    $schemas The schemas whose objects are deleted.
	 *
	 * @return array{deleted_count: int, deleted_uuids: string[]}
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-schema-wide-object-deletion-is-available-as-a-bulk-operation
	 */
	public function emptyPairs(TableDeletionRun $run, array $schemas): array {
		foreach ($schemas as $schema) {
			$this->guard()->rows->assertNoneKept(register: $run->register, schema: $schema);
		}

		$removed = ['deleted_count' => 0, 'deleted_uuids' => []];
		foreach ($schemas as $schema) {
			$result = $this->emptyPair(run: $run, schema: $schema);
			$removed['deleted_count'] += $result['deleted_count'];
			$removed['deleted_uuids'] = array_merge($removed['deleted_uuids'], $result['deleted_uuids']);
		}

		return $removed;
	}//end emptyPairs()

	/**
	 * Audit and delete every object of one register/schema magic table.
	 *
	 * @param TableDeletionRun $run    The register, the hard-delete flag and the trigger.
	 * @param Schema           $schema The schema whose table is emptied.
	 *
	 * @return array{deleted_count: int, deleted_uuids: array<int, string>} The deletion result.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The hard/soft toggle mirrors the mapper primitive it wraps.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-schema-wide-object-deletion-is-available-as-a-bulk-operation
	 */
	public function emptyPair(TableDeletionRun $run, Schema $schema): array {
		$register = $run->register;

		if ($this->stores->tables->tableExistsForRegisterSchema(register: $register, schema: $schema) === false) {
			return ['deleted_count' => 0, 'deleted_uuids' => []];
		}

		// Snapshot BEFORE deleting: the mapper primitive returns only a count, so the
		// pre-deletion state has to be captured here or it is unrecoverable.
		$deletedUuids = $this->auditObjectsBeforeDeletion(run: $run, schema: $schema);
		$deletedCount = $this->emptyTable(table: new RegisterSchema(register: $register, schema: $schema), hardDelete: $run->hardDelete);

		return ['deleted_count' => $deletedCount, 'deleted_uuids' => $deletedUuids];
	}//end emptyPair()

	/**
	 * Empty one table the way the run asks: remove its rows, or mark them deleted.
	 *
	 * @param RegisterSchema $table      The register and schema whose table to empty.
	 * @param bool           $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return int The number of objects deleted.
	 */
	private function emptyTable(RegisterSchema $table, bool $hardDelete): int {
		if ($hardDelete === true) {
			return $this->stores->tables->hardDeleteAllIn(table: $table);
		}

		return $this->stores->tables->softDeleteAllIn(table: $table);
	}//end emptyTable()

	/**
	 * Write one hash-chained audit entry per object, capturing its full pre-delete state.
	 *
	 * Resolves the schema-derived audit context once for the whole operation rather
	 * than once per object. Written through AuditTrailMapper so ADR-003's SHA-256
	 * hash-chaining is applied at insert time, and inside the caller's transaction so
	 * a rollback discards it.
	 *
	 * @param TableDeletionRun $run    The register, the hard-delete flag and the trigger.
	 * @param Schema           $schema The schema whose rows are audited.
	 *
	 * @return array<int, string> The UUIDs of the audited objects.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Recorded as audit context, not a behaviour switch.
	 */
	private function auditObjectsBeforeDeletion(TableDeletionRun $run, Schema $schema): array {
		$baseContext = $this->cascadeAuditContext(run: $run, schema: $schema);

		$uuids = [];
		foreach ($this->guard()->rows->all(register: $run->register, schema: $schema) as $object) {
			$context = (['snapshot' => $object->jsonSerialize()] + $baseContext);
			$this->stores->auditTrailMapper->writeObjectEvent(
				entry: new ObjectAuditEntry(object: $object, action: SchemaDeletionService::ACTION_CASCADE_DELETE, context: $context)
			);
			if ($object->getUuid() !== null) {
				$uuids[] = (string)$object->getUuid();
			}
		}

		return $uuids;
	}//end auditObjectsBeforeDeletion()

	/**
	 * The audit context every row of one register-schema delete shares.
	 *
	 * @param TableDeletionRun $run    The register, the hard-delete flag and the trigger.
	 * @param Schema           $schema The schema that triggered the delete.
	 *
	 * @return array<string, mixed>
	 */
	private function cascadeAuditContext(TableDeletionRun $run, Schema $schema): array {
		// Schema-derived values: resolved ONCE for the whole operation (ADR-009).
		return [
			'triggeredBy' => $run->triggeredBy,
			'hardDelete' => $run->hardDelete,
			'cascadeContext' => [
				'triggerSchema' => $schema->getSlug(),
				'triggerSchemaId' => (int)$schema->getId(),
				'registerId' => (int)$run->register->getId(),
			],
		];
	}//end cascadeAuditContext()
}//end class
