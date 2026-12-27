<?php

/**
 * OpenRegister Schema Cascade Run
 *
 * Runs the two phases of a schema-teardown cascade and the whole-table delete
 * transaction for {@see SchemaDeletionService}, and counts and reclaims a schema's
 * magic tables.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The transactions behind {@see SchemaDeletionService}.
 *
 * Phase 1 of a cascade audits and deletes every object and the schema in one
 * transaction; phase 2 drops the magic tables after the commit, best effort, because
 * `DROP TABLE` is DDL and commits implicitly on MySQL/MariaDB. The service keeps the
 * archival refusal and the entry points; this class holds the database work.
 *
 * @package OCA\OpenRegister\Service
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-schema-wide-object-deletion-is-available-as-a-bulk-operation
 */
class SchemaCascadeRun {

	/**
	 * Finds, counts and drops the schema's magic tables.
	 *
	 * @var SchemaMagicTables
	 */
	private readonly SchemaMagicTables $magicTables;

	/**
	 * Database connection, for transaction control.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * The object, register, schema and audit trail mappers.
	 *
	 * @var SchemaDeletionStores
	 */
	private readonly SchemaDeletionStores $stores;

	/**
	 * SchemaCascadeRun constructor.
	 *
	 * @param SchemaTableEmptier $emptier Audits and empties one register/schema table; carries the connection and the stores.
	 * @param LoggerInterface    $logger  Logger.
	 */
	public function __construct(
		private readonly SchemaTableEmptier $emptier,
		private readonly LoggerInterface $logger,
	) {
		$this->db          = $emptier->db;
		$this->stores      = $emptier->stores;
		$this->magicTables = new SchemaMagicTables(stores: $emptier->stores, logger: $logger);
	}//end __construct()

	/**
	 * Run both phases of a cascade: phase 1 in one transaction, phase 2 (drop the tables) after it.
	 *
	 * @param Schema                 $schema   The schema to tear down.
	 * @param SchemaTeardownOverride $override What an operator lifted from the CLI.
	 *
	 * @return array{deletedCount: int, deletedUuids: array<int, string>, tableDropped: bool} The cascade result.
	 *
	 * @throws Throwable If a kept row refuses, or phase 1 fails (nothing is deleted).
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function run(Schema $schema, SchemaTeardownOverride $override): array {
		$tables = $this->magicTables->forSchema(schema: $schema);

		// ---- Phase 1: one transaction. ----
		$removed = $this->cascadeInOneTransaction(cascade: new SchemaCascade(schema: $schema, override: $override, tables: $tables));

		// ---- Phase 2: post-commit, best effort. ----
		$tableDropped = $this->magicTables->drop(tableNames: array_column($tables, 'tableName'), schemaId: (int)$schema->getId());

		return ($removed + ['tableDropped' => $tableDropped]);
	}//end run()

	/**
	 * Phase 1 of a cascade: guard or record kept rows, delete the rows and the schema, commit.
	 *
	 * @param SchemaCascade $cascade The schema, the override and its magic tables.
	 *
	 * @return array{deletedCount: int, deletedUuids: string[]}
	 *
	 * @throws Throwable After rolling back, when any step fails.
	 */
	private function cascadeInOneTransaction(SchemaCascade $cascade): array {
		$this->db->beginTransaction();
		try {
			$this->recordKeptRowsLifted(schema: $cascade->schema, override: $cascade->override);
			$removed = $this->deleteObjectsOfTables(schema: $cascade->schema, tables: $cascade->tables);
			// The rows are gone, so the mapper guard naturally counts 0 — no force needed.
			$this->stores->schemaMapper->delete(entity: $cascade->schema);
			$this->db->commit();
			return $removed;
		} catch (Throwable $e) {
			$this->db->rollBack();
			$failed = ['schemaId' => (int)$cascade->schema->getId(), 'error' => $e->getMessage()];
			$this->logger->error(message: '[SchemaDeletionService] Cascade delete rolled back', context: ['file' => __FILE__, 'line' => __LINE__] + $failed);
			throw $e;
		}
	}//end cascadeInOneTransaction()

	/**
	 * Refuse on a kept row unless the owner lifted that, and record a forced teardown.
	 *
	 * @param Schema                 $schema   The schema.
	 * @param SchemaTeardownOverride $override The owner's acknowledged lifts.
	 *
	 * @return void
	 */
	private function recordKeptRowsLifted(Schema $schema, SchemaTeardownOverride $override): void {
		$forcedRows = $this->keptRowsLifted(schema: $schema, override: $override);
		$this->emptier->guard()->recordForced(schema: $schema, keptRows: $forcedRows);
	}//end recordKeptRowsLifted()

	/**
	 * Audit and hard-delete the objects of every table with a register.
	 *
	 * @param Schema $schema The schema being torn down.
	 * @param array<int, array{registerId: int, register: Register|null, tableName: string}> $tables The tables.
	 *
	 * @return array{deletedCount: int, deletedUuids: array<int, string>} What was removed.
	 */
	private function deleteObjectsOfTables(Schema $schema, array $tables): array {
		$removed = ['deletedCount' => 0, 'deletedUuids' => []];

		foreach ($tables as $entry) {
			if ($entry['register'] === null) {
				// The magic table outlives its register (stale pair). There is no
				// Register entity to read rows through, so nothing can be audited
				// or deleted here — but the table is still dropped in phase 2.
				continue;
			}

			$run = new TableDeletionRun(register: $entry['register'], hardDelete: true, triggeredBy: SchemaDeletionService::TRIGGER_SCHEMA_DELETION);
			$result = $this->emptier->emptyPair(run: $run, schema: $schema);
			$removed['deletedCount'] += $result['deleted_count'];
			$removed['deletedUuids'] = array_merge($removed['deletedUuids'], $result['deleted_uuids']);
		}

		return $removed;
	}//end deleteObjectsOfTables()

	/**
	 * How many rows of the schema refuse a teardown unless it is forced.
	 *
	 * @param Schema $schema The schema to count for.
	 *
	 * @return int The number of frozen, archived, locked or unreadable rows.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	public function countKeptRows(Schema $schema): int {
		return $this->emptier->guard()->countKept(
			tables: $this->magicTables->forSchema(schema: $schema),
			schema: $schema
		);
	}//end countKeptRows()

	/**
	 * Refuse the teardown, or report how many kept rows the override lifts.
	 *
	 * @param Schema                 $schema   The schema to tear down.
	 * @param SchemaTeardownOverride $override What the operator lifted.
	 *
	 * @return int The kept rows that will be destroyed, 0 when none are lifted.
	 */
	private function keptRowsLifted(Schema $schema, SchemaTeardownOverride $override): int {
		if ($override->keptRows === true) {
			return $this->countKeptRows(schema: $schema);
		}

		$this->emptier->guard()->assertNoneKept(
			tables: $this->magicTables->forSchema(schema: $schema),
			schema: $schema
		);

		return 0;
	}//end keptRowsLifted()

	/**
	 * How many objects `cascadeDeleteSchema()` would destroy.
	 *
	 * THE GUARD AND THE DELETE MUST LOOK AT THE SAME ROWS. They did not: the
	 * prune command counted through the registers that REFERENCE a schema and
	 * through `MagicSearchHandler`, which applies RBAC. Both narrow the set.
	 *
	 * Under `occ` there is no session, so the RBAC filter reads as Anonymous and
	 * rows nobody anonymous may see counted as zero. And a schema referenced by
	 * no register counted zero by construction — which is exactly the state a
	 * half-pruned schema is left in. Either way the operator read "0 objects,
	 * safe to delete" and the delete dropped the table.
	 *
	 * This counts what the delete enumerates: every magic table resolved for the
	 * schema, including ones whose register no longer references it.
	 *
	 * @param Schema $schema The schema to count for.
	 *
	 * @return int The number of objects a cascade delete would remove.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function countObjectsCascadeWouldDelete(Schema $schema): int {
		$total = 0;
		foreach ($this->magicTables->forSchema(schema: $schema) as $entry) {
			$total += $this->magicTables->rowsCascadeWouldDelete(entry: $entry, schema: $schema);
		}

		return $total;
	}//end countObjectsCascadeWouldDelete()

	/**
	 * Drop the schema's magic tables, but only when they hold no rows at all.
	 *
	 * Used by the plain (no-flag, zero-object) delete path so it stops leaving an
	 * orphan table behind. The emptiness check counts EVERY row, including
	 * soft-deleted ones — the controller's object count excludes soft-deleted rows,
	 * so a "0 object" schema may still have tombstones in its table. Dropping such a
	 * table would destroy those rows with no audit entry, so we keep the table
	 * instead and log it. The cascade disposition is the audited way to remove them.
	 *
	 * Never throws: a failed reclaim of an empty table must not fail the delete that
	 * already succeeded.
	 *
	 * @param Schema $schema The schema whose tables should be reclaimed.
	 *
	 * @return bool True when no magic table for this schema remains.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function dropEmptyTablesForSchema(Schema $schema): bool {
		$schemaId = (int)$schema->getId();

		try {
			$tables = $this->magicTables->forSchema(schema: $schema);
			$droppable = $this->emptyTableNames(tables: $tables, schemaId: $schemaId);
			$allDropped = $this->magicTables->drop(tableNames: $droppable, schemaId: $schemaId);

			return ($allDropped === true && count($droppable) === count($tables));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SchemaDeletionService] Could not reclaim magic tables of a deleted schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);

			return false;
		}
	}//end dropEmptyTablesForSchema()

	/**
	 * The names of the tables that hold no row at all; a non-empty one is kept and logged.
	 *
	 * @param array $tables   The schema's magic tables.
	 * @param int   $schemaId The schema id.
	 *
	 * @return string[]
	 */
	private function emptyTableNames(array $tables, int $schemaId): array {
		$droppable = [];
		foreach ($tables as $entry) {
			$rowCount = $this->emptier->guard()->countAllRows(tableName: $entry['tableName']);
			if ($rowCount > 0) {
				$kept = ['schemaId' => $schemaId, 'tableName' => $entry['tableName'], 'rowCount' => $rowCount];
				$message = '[SchemaDeletionService] Keeping non-empty magic table of a deleted schema';
				$this->logger->warning(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $kept);
				continue;
			}

			$droppable[] = $entry['tableName'];
		}

		return $droppable;
	}//end emptyTableNames()

	/**
	 * Check, audit and delete schemas of one register in one transaction.
	 *
	 * Any failure rolls the whole thing back: a committed audit entry always implies a
	 * deleted object, and a row that refuses the delete leaves every row in place.
	 *
	 * @param TableDeletionRun $run     The register, the hard-delete flag and the trigger.
	 * @param array<Schema>    $schemas The schemas whose objects are deleted.
	 *
	 * @return array{deleted_count: int, deleted_uuids: array<int, string>} The deletion result.
	 *
	 * @throws Throwable If a row refuses the delete, or the deletion fails.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-schema-wide-object-deletion-is-available-as-a-bulk-operation
	 */
	public function deleteInOneTransaction(TableDeletionRun $run, array $schemas): array {
		$this->db->beginTransaction();
		try {
			$removed = $this->emptier->emptyPairs(run: $run, schemas: $schemas);
			$this->db->commit();
			return $removed;
		} catch (Throwable $e) {
			$this->db->rollBack();
			$failed = ['registerId' => (int)$run->register->getId(), 'error' => $e->getMessage()];
			$message = '[SchemaDeletionService] Whole-table delete rolled back';
			$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $failed);
			throw $e;
		}
	}//end deleteInOneTransaction()
}//end class
