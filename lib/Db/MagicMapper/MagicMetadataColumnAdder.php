<?php

/**
 * MagicMetadataColumnAdder: adds missing metadata columns to a magic table, one ALTER per column.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * Runs the ALTER statements for MagicMetadataColumnHealer, tolerating a concurrent add of the same column.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
 */
final class MagicMetadataColumnAdder {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql        $sql         The connection the ALTER statements run on and the logger.
	 * @param MagicMapperInterface $magicMapper Column introspection and DDL rendering.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicMapperInterface $magicMapper,
	) {
	}//end __construct()

	/**
	 * Add each missing column on its own, so one that fails does not stop the rest.
	 *
	 * @param string               $tableName Bare magic table name.
	 * @param array<string, array> $missing   Missing column definitions keyed by column name.
	 *
	 * @return array{added: list<string>, failed: array<string, string>, altered: bool} Column names added, failures
	 *                                                                                 with their reason, and whether an ALTER ran.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function addAll(string $tableName, array $missing): array {
		$outcome = ['added' => [], 'failed' => [], 'altered' => false];
		foreach ($missing as $name => $definition) {
			$reason = $this->addColumn(tableName: $tableName, name: (string)$name, definition: $definition);
			if ($reason === true) {
				$outcome['altered'] = true;
				$reason = null;
			}

			if ($reason === null) {
				$outcome['added'][] = (string)$name;
				continue;
			}

			$outcome['failed'][(string)$name] = $reason;
		}

		return $outcome;
	}//end addAll()

	/**
	 * Whether a DDL statement may run now without committing someone's transaction.
	 *
	 * PostgreSQL runs DDL transactionally, so it is always safe there.
	 *
	 * @return bool True when the ALTER may run in this request.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function mayAlterNow(): bool {
		try {
			if ($this->sql->db->inTransaction() === false) {
				return true;
			}

			$platform = $this->sql->db->getDatabasePlatform();
			return $platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform;
		} catch (\Throwable $e) {
			return true;
		}
	}//end mayAlterNow()

	/**
	 * Add one column, tolerating a concurrent add of the same column.
	 *
	 * @param string $tableName  Bare magic table name.
	 * @param string $name       Column name.
	 * @param array  $definition Column definition from getMetadataColumns().
	 *
	 * @return string|true|null True when this ALTER added it, null when another request did, else the reason it is absent.
	 */
	private function addColumn(string $tableName, string $name, array $definition): string|true|null {
		if ($this->isPrimaryKey(definition: $definition) === true) {
			return 'a primary key column cannot be added to an existing table';
		}

		try {
			$this->sql->db->executeStatement($this->magicMapper->buildAddColumnSql(tableName: $tableName, definition: $definition));
			return true;
		} catch (\Throwable $e) {
			// Another request may have added it between our read and our
			// ALTER. Ask the database rather than parse a driver message.
			if ($this->hasColumnNow(tableName: $tableName, name: $name) === true) {
				return null;
			}

			return $e->getMessage();
		}//end try
	}//end addColumn()

	/**
	 * Whether a column definition is the primary key (or auto-increments).
	 *
	 * @param array $definition Column definition from getMetadataColumns().
	 *
	 * @return bool True for a primary key column.
	 */
	private function isPrimaryKey(array $definition): bool {
		return ($definition['primary'] ?? false) === true || ($definition['autoincrement'] ?? false) === true;
	}//end isPrimaryKey()

	/**
	 * Whether a table has a column right now, false when its columns cannot be read.
	 *
	 * @param string $tableName Bare magic table name.
	 * @param string $name      Column name.
	 *
	 * @return bool True when the column is present.
	 */
	private function hasColumnNow(string $tableName, string $name): bool {
		try {
			$current = $this->magicMapper->getExistingTableColumns(tableName: $tableName);
			return isset($current[$name]) === true;
		} catch (\Throwable $_reread) {
			return false;
		}
	}//end hasColumnNow()
}//end class
