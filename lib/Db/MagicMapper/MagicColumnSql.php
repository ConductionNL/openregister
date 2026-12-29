<?php

/**
 * MagicColumnSql: identifier quoting and the SQL type of a column definition.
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
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use InvalidArgumentException;

/**
 * Write a column definition's type and name as SQL for one platform.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicColumnSql {
	/**
	 * The SQL type of each column type that needs no sizing or platform choice.
	 */
	private const FIXED_TYPES = [
		'bigint' => 'BIGINT',
		'integer' => 'INTEGER',
		'smallint' => 'SMALLINT',
		'text' => 'TEXT',
		'boolean' => 'BOOLEAN',
		// Order-preserving storage for object-typed properties: PostgreSQL JSONB
		// hashes keys, its JSON type keeps document order (#1720). MySQL's JSON
		// sorts object keys, so there it is checked text (see orderedJsonAsText).
		'json_ordered' => 'JSON',
	];

	/**
	 * The column types that hold JSON.
	 */
	private const JSON_TYPES = ['json', 'json_ordered'];

	/**
	 * The largest VARCHAR length written, MySQL's row limit in bytes.
	 */
	private const MAX_VARCHAR_LENGTH = 65535;

	/**
	 * The largest DECIMAL precision written, PostgreSQL's limit.
	 */
	private const MAX_DECIMAL_PRECISION = 1000;

	/**
	 * How a JSON column is stored on MariaDB.
	 *
	 * MariaDB has no JSON type: `JSON` is `LONGTEXT` in this collation with a
	 * json_valid check. Declaring that ourselves on `MEDIUMTEXT` keeps the
	 * validation and the JSON behaviour, and keeps the column out of the query
	 * Doctrine runs for every `longtext` column whenever Nextcloud reads the
	 * database schema: one scan of every table's constraints per column, which
	 * made any migration on an instance with many magic tables take minutes (#10612).
	 */
	private const MARIADB_JSON = 'MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin';

	/**
	 * Build the writer for one platform.
	 *
	 * @param bool $isPostgres        Whether the platform is PostgreSQL.
	 * @param bool $jsonAsText        Whether JSON is stored as checked text, as on MariaDB.
	 * @param bool $orderedJsonAsText Whether order-preserving JSON is stored as checked text, as on MySQL.
	 * @param bool $isSqlite          Whether the platform is SQLite (JSON columns are declared TEXT there, #4259).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Optional so the many callers that only quote identifiers need not name it
	 *
	 * @spec openspec/changes/archive/2026-11-30-put-preserve-key-order/tasks.md
	 */
	public function __construct(
		private readonly bool $isPostgres,
		private readonly bool $jsonAsText=false,
		private readonly bool $orderedJsonAsText=false,
		private readonly bool $isSqlite=false,
	) {
	}//end __construct()

	/**
	 * Whether the platform's native JSON type reorders object keys: MySQL, not MariaDB.
	 *
	 * MySQL normalises a JSON document on write and sorts the keys of every
	 * object in it, so an object-typed property read back in a different key
	 * order than it was saved. MariaDB's JSON is text, PostgreSQL's JSON is
	 * stored verbatim, SQLite has no JSON type.
	 *
	 * @param AbstractPlatform $platform The database platform.
	 *
	 * @return bool True when order-preserving JSON must be stored as checked text.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public static function reordersJsonKeys(AbstractPlatform $platform): bool {
		return $platform instanceof AbstractMySQLPlatform && ($platform instanceof MariaDBPlatform) === false;
	}//end reordersJsonKeys()

	/**
	 * Quote an identifier, doubling embedded quote characters so it cannot break out.
	 *
	 * @param string $name The unquoted identifier.
	 *
	 * @return string The quoted identifier.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function quote(string $name): string {
		if ($this->isPostgres === true) {
			return '"' . str_replace('"', '""', $name) . '"';
		}

		return '`' . str_replace('`', '``', $name) . '`';
	}//end quote()

	/**
	 * The SQL type of a column; an unknown type is TEXT.
	 *
	 * @param string $type   The column type.
	 * @param array  $column The column definition.
	 *
	 * @return string The SQL type.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function type(string $type, array $column): string {
		if ($this->storesAsText(type: $type) === true) {
			return self::MARIADB_JSON;
		}

		// SQLite: Doctrine's schema introspection knows no declared `JSON` type, so one such
		// column breaks every later migration of every app on the instance (#4259).
		if ($this->isSqlite === true && in_array($type, self::JSON_TYPES, true) === true) {
			return 'TEXT';
		}

		return match ($type) {
			'string' => 'VARCHAR(' . self::size(value: $column['length'] ?? 255, bounds: [1, self::MAX_VARCHAR_LENGTH]) . ')',
			'decimal' => $this->decimal(column: $column),
			'datetime' => $this->platformType(postgres: 'TIMESTAMP', other: 'DATETIME'),
			'json' => $this->platformType(postgres: 'JSONB', other: 'JSON'),
			default => self::FIXED_TYPES[$type] ?? 'TEXT',
		};
	}//end type()

	/**
	 * The DECIMAL type of a column, its precision and scale checked as integers.
	 *
	 * @param array $column The column definition.
	 *
	 * @return string The SQL type.
	 *
	 * @throws InvalidArgumentException When the precision or scale is no integer in range.
	 */
	private function decimal(array $column): string {
		$precision = self::size(value: $column['precision'] ?? 10, bounds: [1, self::MAX_DECIMAL_PRECISION]);
		$scale = self::size(value: $column['scale'] ?? 2, bounds: [0, $precision]);

		return 'DECIMAL(' . $precision . ',' . $scale . ')';
	}//end decimal()

	/**
	 * A column size as an integer within bounds.
	 *
	 * The size becomes part of the statement text, so anything that is not a
	 * whole number in range is refused rather than written into the DDL.
	 *
	 * @param mixed           $value  The size: an integer, or a string of digits.
	 * @param array{int, int} $bounds The smallest and the largest size accepted.
	 *
	 * @return int The size.
	 *
	 * @throws InvalidArgumentException When the value is no integer in range.
	 */
	private static function size(mixed $value, array $bounds): int {
		[$min, $max] = $bounds;
		$value = self::wholeNumber(value: $value);
		if (is_int($value) === false || $value < $min || $value > $max) {
			throw new InvalidArgumentException(
				sprintf('A column size must be a whole number from %d to %d, got %s', $min, $max, get_debug_type($value))
			);
		}

		return $value;
	}//end size()

	/**
	 * A digit string of at most ten digits read as an integer; any other value as given.
	 *
	 * @param mixed $value The size as given.
	 *
	 * @return mixed The integer, or the value unchanged.
	 */
	private static function wholeNumber(mixed $value): mixed {
		if (is_string($value) === true && preg_match('/^[0-9]{1,10}$/', $value) === 1) {
			return (int)$value;
		}

		return $value;
	}//end wholeNumber()

	/**
	 * The check that closes a column definition, with its leading space; empty when the type needs none.
	 *
	 * It goes LAST: MariaDB refuses a column check ahead of NOT NULL or DEFAULT.
	 * A MODIFY restates the whole column, so it needs the check as well.
	 *
	 * @param string $type The column type.
	 * @param string $name The unquoted column name.
	 *
	 * @return string The check, or an empty string.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function check(string $type, string $name): string {
		if ($this->storesAsText(type: $type) === false) {
			return '';
		}

		return ' CHECK (json_valid(' . $this->quote(name: $name) . '))';
	}//end check()

	/**
	 * Whether a column type is stored as text that must hold JSON on this platform.
	 *
	 * @param string $type The column type.
	 *
	 * @return bool True for every JSON type on MariaDB, and for order-preserving JSON on MySQL.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function storesAsText(string $type): bool {
		if ($this->jsonAsText === true && in_array($type, self::JSON_TYPES, true) === true) {
			return true;
		}

		return $this->orderedJsonAsText === true && $type === 'json_ordered';
	}//end storesAsText()

	/**
	 * Pick the type name of the current platform.
	 *
	 * @param string $postgres The name on PostgreSQL.
	 * @param string $other    The name elsewhere.
	 *
	 * @return string The name.
	 */
	private function platformType(string $postgres, string $other): string {
		if ($this->isPostgres === true) {
			return $postgres;
		}

		return $other;
	}//end platformType()
}//end class
