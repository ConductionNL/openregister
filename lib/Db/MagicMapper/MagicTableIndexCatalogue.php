<?php

/**
 * MagicTableIndexCatalogue: the indexes that exist on a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\IDBConnection;

/**
 * Read the index names of one table from the database catalogue.
 *
 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
 */
final class MagicTableIndexCatalogue {

	/**
	 * Build the catalogue reader.
	 *
	 * @param IDBConnection $db The connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The names of the indexes on a table, as the database knows them.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 * @param bool   $isPostgres    Whether the platform is PostgreSQL.
	 *
	 * @return array<int, string> The index names, each once.
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function names(string $fullTableName, bool $isPostgres): array {
		$sql = 'SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl';
		if ($isPostgres === true) {
			$sql = 'SELECT indexname FROM pg_indexes WHERE tablename = :tbl';
		} else if (SqliteCatalogue::appliesTo(db: $this->db) === true) {
			$sql = "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = :tbl";
		}

		$result = $this->db->executeQuery($sql, ['tbl' => $fullTableName]);
		$names  = [];
		foreach ($result->fetchAll() as $row) {
			$name = self::rowName(row: $row);
			if ($name !== '') {
				$names[] = $name;
			}
		}

		$result->closeCursor();

		return array_values(array_unique($names));
	}//end names()

	/**
	 * The index name a catalogue row holds, or '' when it holds none.
	 *
	 * @param mixed $row One row: the name, or an array whose first value is the name.
	 *
	 * @return string
	 */
	private static function rowName(mixed $row): string {
		$name = $row;
		if (is_array($row) === true) {
			$name = reset($row);
		}

		if (is_string($name) === false) {
			return '';
		}

		return $name;
	}//end rowName()
}//end class
