<?php

/**
 * MagicTableColumns - which magic tables carry which columns, read once per request
 *
 * Split out of HierarchyDescender: one information_schema query lists every
 * magic table with its columns; a table is matched by its own name, whatever
 * the instance prefix.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\CatalogueScope;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers whether a magic table carries a column.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MagicTableColumns {
	/**
	 * Column names per table, for the lifetime of one request.
	 *
	 * @var array<string, string[]>
	 */
	private array $columns = [];

	/**
	 * Every table on the instance with its columns, for the lifetime of one
	 * request, or null before it has been read.
	 *
	 * @var array<string, string[]>|null
	 */
	private ?array $tables = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The database.
	 * @param LoggerInterface $logger Logs a catalogue that could not be read.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Forget the columns read per table; the catalogue itself is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function forget(): void {
		$this->columns = [];
	}//end forget()

	/**
	 * Whether a table carries a column.
	 *
	 * @param string $table The table, without the instance prefix.
	 * @param string $column The column.
	 *
	 * @return bool True when the column is there.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function tableHasColumn(string $table, string $column): bool {
		if (array_key_exists($table, $this->columns) === false) {
			$this->columns[$table] = [];
			foreach ($this->everyTable() as $name => $columns) {
				// 🔴 NOT `IDBConnection::getPrefix()`. OCP exposes no such
				// method: calling it is a runtime Error, and because the catch
				// in everyTable() takes every Throwable, this whole lookup
				// answered "the table carries no columns" on every call. A
				// hierarchy grant then silently stopped descending, with a
				// warning in the log and nothing on screen. The prefix is
				// discovered from the schema instead, by matching the table's
				// own name.
				if ($name !== $table && str_ends_with($name, '_' . $table) === false) {
					continue;
				}

				$this->columns[$table] = $columns;
				break;
			}
		}

		return in_array(strtolower($column), $this->columns[$table], true);
	}//end tableHasColumn()

	/**
	 * Every magic table on the instance, with its column names, read ONCE.
	 *
	 * One catalogue query per request: the alternative, `createSchema()`,
	 * introspects every table of the database one by one (3.9 s on an
	 * instance with 334 magic tables, on every cold request). Only magic
	 * tables are ever asked about, so only their columns are read.
	 *
	 * @return array<string, string[]> Table name => lower-cased column names.
	 */
	private function everyTable(): array {
		if ($this->tables !== null) {
			return $this->tables;
		}

		try {
			$this->tables = $this->readTables();
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[HierarchyDescender] Could not read the instance\'s tables; nothing is inherited this request',
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e->getMessage()]
			);
			$this->tables = [];
		}

		return $this->tables;
	}//end everyTable()

	/**
	 * Every magic table of this database with its lower-cased column names, from information_schema.
	 *
	 * @return array<string, string[]> Table name => lower-cased column names.
	 *
	 * @throws Throwable When the catalogue cannot be read.
	 */
	private function readTables(): array {
		$sql = 'SELECT table_name, column_name FROM information_schema.columns WHERE table_name LIKE ? AND '
			. (new CatalogueScope(db: $this->db))->condition();
		$rows = $this->db->prepare($sql)->execute(['%' . MagicMapperInterface::TABLE_PREFIX . '%'])->fetchAll();

		$tables = [];
		foreach ($rows as $row) {
			$table = (string)($row['table_name'] ?? $row['TABLE_NAME'] ?? '');
			$column = (string)($row['column_name'] ?? $row['COLUMN_NAME'] ?? '');
			if ($table !== '' && $column !== '') {
				$tables[$table][] = strtolower($column);
			}
		}

		return $tables;
	}//end readTables()
}//end class
