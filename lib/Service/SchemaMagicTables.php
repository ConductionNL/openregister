<?php

/**
 * SchemaMagicTables — the magic tables of a schema being torn down.
 *
 * Finds every magic table that exists for a schema (also one whose register no
 * longer references it, or no longer exists), counts the rows a cascade would
 * remove from one, and drops tables best effort. Split out of
 * SchemaDeletionService, which keeps the audited deletion and the transactions.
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
 *
 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The magic tables of a schema: find, count, drop.
 *
 * @package OCA\OpenRegister\Service
 */
final class SchemaMagicTables {

	/**
	 * Constructor.
	 *
	 * @param SchemaDeletionStores $stores The object tables, reader and register mapper.
	 * @param LoggerInterface      $logger Logger.
	 */
	public function __construct(
		private readonly SchemaDeletionStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The rows a cascade would delete from one magic table; one when that cannot be known.
	 *
	 * @param array  $entry  The table entry (registerId, register, tableName).
	 * @param Schema $schema The schema.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function rowsCascadeWouldDelete(array $entry, Schema $schema): int {
		if ($entry['register'] === null) {
			// A table outliving its register: the delete drops it without
			// reading it, so it removes an unknown number of rows. Counting
			// it as at least one keeps the guard on the side of the data.
			return 1;
		}

		try {
			$query = ['_rbac' => false, '_multitenancy' => false, '_includeDeleted' => true];
			return $this->stores->reader->countIn(table: new RegisterSchema(register: $entry['register'], schema: $schema), query: $query);
		} catch (Throwable $e) {
			// An unreadable table cannot be counted. Treat it as non-empty so
			// the guard errs towards keeping data.
			return 1;
		}
	}//end rowsCascadeWouldDelete()

	/**
	 * Resolve every magic table that belongs to this schema.
	 *
	 * Tables are discovered from the tables that actually exist (the same source the
	 * controller's object count uses), not from the registers that merely reference
	 * the schema — so a table whose register has since dropped the reference is still
	 * reclaimed. When the register entity itself is gone the table is still returned,
	 * with a null register, so phase 2 can drop it.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, array{registerId: int, register: Register|null, tableName: string}> The tables.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function forSchema(Schema $schema): array {
		$schemaId = (int)$schema->getId();
		$tables = [];

		foreach ($this->stores->tables->getAllRegisterSchemaPairs() as $pair) {
			if ((int)$pair['schemaId'] !== $schemaId) {
				continue;
			}

			$registerId = (int)$pair['registerId'];
			$register = $this->registerOfTable(registerId: $registerId, schemaId: $schemaId);
			$tableName = ObjectTablesInterface::TABLE_PREFIX . $registerId . '_' . $schemaId;
			$tables[] = ['registerId' => $registerId, 'register' => $register, 'tableName' => $tableName];
		}

		return $tables;
	}//end forSchema()

	/**
	 * The register a magic table belongs to, or null (logged) when it no longer resolves.
	 *
	 * @param int $registerId The register id from the table pair.
	 * @param int $schemaId   The schema id.
	 *
	 * @return Register|null
	 */
	private function registerOfTable(int $registerId, int $schemaId): ?Register {
		try {
			return $this->stores->registerMapper->find(id: $registerId);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SchemaDeletionService] Magic table has no register entity',
				context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => $registerId, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end registerOfTable()

	/**
	 * Drop magic tables, best effort.
	 *
	 * @param array<int, string> $tableNames The tables to drop.
	 * @param int $schemaId The schema being torn down (for logging).
	 *
	 * @return bool True when every table was dropped.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function drop(array $tableNames, int $schemaId): bool {
		$allDropped = true;
		foreach ($tableNames as $tableName) {
			if ($this->dropTable(tableName: $tableName, schemaId: $schemaId) === false) {
				$allDropped = false;
			}
		}

		return $allDropped;
	}//end drop()

	/**
	 * Drop one magic table; a failure is logged and reported, never thrown.
	 *
	 * @param string $tableName The table.
	 * @param int    $schemaId  The schema id.
	 *
	 * @return bool Whether it was dropped.
	 */
	private function dropTable(string $tableName, int $schemaId): bool {
		try {
			$this->stores->tables->dropTable(tableName: $tableName);
			return true;
		} catch (Throwable $e) {
			// The objects and the schema are already gone and committed. Failing the
			// request now would report failure for work that succeeded, and there is
			// nothing to roll back to — DDL is not rollbackable on MySQL/MariaDB.
			// The leftover table is empty and reclaimable later.
			$this->logger->warning(
				message: '[SchemaDeletionService] Could not drop magic table after schema deletion',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'tableName' => $tableName, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end dropTable()
}//end class
