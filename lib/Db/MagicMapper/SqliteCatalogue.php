<?php

/**
 * SqliteCatalogue — the catalogue reads of a magic table on SQLite.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCP\IDBConnection;

/**
 * Which tables exist and which columns they hold, read from SQLite's own catalogue.
 *
 * SQLite has no `information_schema`: a query on it fails with "no such
 * table", so every catalogue read of a magic table failed and with it every
 * object write. SQLite lists its tables in `sqlite_master` and a table's
 * columns in `pragma_table_info()`. A column is answered in the shape an
 * `information_schema.columns` row has, so a caller reads both the same way.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
final class SqliteCatalogue {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The connection.
	 */
	public function __construct(private readonly IDBConnection $db) {
	}//end __construct()

	/**
	 * Whether the connection is SQLite; false when it cannot name its platform.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public static function appliesTo(IDBConnection $db): bool {
		try {
			return $db->getDatabasePlatform() instanceof SqlitePlatform;
		} catch (\Throwable) {
			return false;
		}
	}//end appliesTo()

	/**
	 * Whether a table exists.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function tableExists(string $fullTableName): bool {
		$stmt = $this->db->prepare("SELECT 1 AS found FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");

		return $stmt->execute([$fullTableName])->fetchAll() !== [];
	}//end tableExists()

	/**
	 * The tables whose name matches a LIKE pattern, as rows with `table_name`.
	 *
	 * @param string $pattern The LIKE pattern, with the prefix.
	 *
	 * @return list<array{table_name: string}>
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function tablesLike(string $pattern): array {
		$stmt = $this->db->prepare("SELECT name AS table_name FROM sqlite_master WHERE type = 'table' AND name LIKE ? ORDER BY name");

		$tables = [];
		foreach ($stmt->execute([$pattern])->fetchAll() as $row) {
			// A driver may answer the column upper-cased, as callers of information_schema already allow.
			$name = ($row['table_name'] ?? $row['TABLE_NAME'] ?? null);
			if (is_string($name) === true && $name !== '') {
				$tables[] = ['table_name' => $name];
			}
		}

		return $tables;
	}//end tablesLike()

	/**
	 * The lower-cased column names of every table whose name matches a LIKE pattern.
	 *
	 * @param string $pattern The LIKE pattern, with the prefix.
	 *
	 * @return array<string, list<string>> Table name => lower-cased column names.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function columnNamesByTable(string $pattern): array {
		$tables = [];
		foreach ($this->tablesLike(pattern: $pattern) as $table) {
			foreach ($this->columns(fullTableName: $table['table_name']) as $column) {
				$tables[$table['table_name']][] = strtolower($column['column_name']);
			}
		}

		return $tables;
	}//end columnNamesByTable()

	/**
	 * A table's columns, in the shape of `information_schema.columns` rows; none when the table does not exist.
	 *
	 * `data_type` is the declared type without its size, lower-cased; the size
	 * goes to `character_maximum_length` for a string and to
	 * `numeric_precision` and `numeric_scale` for a decimal. `column_type` is
	 * the declared type as written.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return list<array{
	 *     column_name: string,
	 *     data_type: string,
	 *     column_type: string,
	 *     character_maximum_length: int|null,
	 *     numeric_precision: int|null,
	 *     numeric_scale: int|null,
	 *     is_nullable: string,
	 *     column_default: mixed
	 * }>
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function columns(string $fullTableName): array {
		$stmt = $this->db->prepare('SELECT name, type, "notnull" AS required, dflt_value FROM pragma_table_info(?) ORDER BY cid');

		$columns = [];
		foreach ($stmt->execute([$fullTableName])->fetchAll() as $row) {
			$columns[] = self::column(row: $row);
		}

		return $columns;
	}//end columns()

	/**
	 * One `pragma_table_info` row as an `information_schema.columns` row.
	 *
	 * @param array<string, mixed> $row The pragma row: name, type, required, dflt_value.
	 *
	 * @return array{
	 *     column_name: string,
	 *     data_type: string,
	 *     column_type: string,
	 *     character_maximum_length: int|null,
	 *     numeric_precision: int|null,
	 *     numeric_scale: int|null,
	 *     is_nullable: string,
	 *     column_default: mixed
	 * }
	 */
	private static function column(array $row): array {
		$declared = trim((string)($row['type'] ?? ''));
		$type     = strtolower(trim((string)preg_replace('/\(.*$/', '', $declared)));

		[$length, $precision, $scale] = self::sizes(type: $type, declared: $declared);

		return [
			'column_name' => (string)$row['name'],
			'data_type' => $type,
			'column_type' => strtolower($declared),
			'character_maximum_length' => $length,
			'numeric_precision' => $precision,
			'numeric_scale' => $scale,
			'is_nullable' => self::nullable(row: $row),
			'column_default' => ($row['dflt_value'] ?? null),
		];
	}//end column()

	/**
	 * Whether a column takes NULL, in information_schema's words.
	 *
	 * @param array<string, mixed> $row One PRAGMA table_info row.
	 *
	 * @return string 'NO' for a NOT NULL column, else 'YES'.
	 */
	private static function nullable(array $row): string {
		if ((int)($row['required'] ?? 0) === 1) {
			return 'NO';
		}

		return 'YES';
	}//end nullable()

	/**
	 * The length, or the precision and scale, a declared column type carries in parentheses.
	 *
	 * `decimal(10,2)` and `numeric(10,2)` give a precision and scale (scale 0 when left out);
	 * any other type with a size, such as `varchar(255)`, gives a length.
	 *
	 * @param string $type     The lowercased type without its sizes.
	 * @param string $declared The declared type as written.
	 *
	 * @return array{0: int|null, 1: int|null, 2: int|null} [length, precision, scale]
	 */
	private static function sizes(string $type, string $declared): array {
		$sizes = [];
		if (preg_match('/\(\s*(\d+)\s*(?:,\s*(\d+)\s*)?\)/', $declared, $sizes) !== 1) {
			return [null, null, null];
		}

		if (in_array($type, ['decimal', 'numeric'], true) === true) {
			return [null, (int)$sizes[1], (int)($sizes[2] ?? 0)];
		}

		return [(int)$sizes[1], null, null];
	}//end sizes()
}//end class
