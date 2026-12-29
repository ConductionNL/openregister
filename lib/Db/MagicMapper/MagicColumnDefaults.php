<?php

/**
 * MagicColumnDefaults: keep the DEFAULT of a magic table's property columns in step with its schema.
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
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-property-columns-default-follows-its-schema-req-mtc-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Set, change or drop the DEFAULT of every property column whose live default
 * differs from the `default` its schema property declares now.
 *
 * A table only received its defaults when it was created or a column was
 * added, so a property that later lost or changed its `default` kept the old
 * one and every new row still got it. Metadata columns (`_` prefix) keep the
 * defaults OpenRegister gives them; a non-scalar default is left alone.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-property-columns-default-follows-its-schema-req-mtc-004
 */
final class MagicColumnDefaults {
	/**
	 * Live types that cannot carry a literal DEFAULT on MySQL/MariaDB.
	 *
	 * @var list<string>
	 */
	private const MYSQL_NO_DEFAULT = ['text', 'tinytext', 'mediumtext', 'longtext', 'json', 'blob', 'longblob', 'mediumblob'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The connection, for quoting a string default.
	 * @param MagicDdlRunner  $ddl    Runs the statements.
	 * @param LoggerInterface $logger Receives the outcome.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-property-columns-default-follows-its-schema-req-mtc-004
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly MagicDdlRunner $ddl,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Bring every shared property column's default in line with its schema.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names whose default changed.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-property-columns-default-follows-its-schema-req-mtc-004
	 */
	public function apply(TableStructureSync $sync): array {
		$changed = [];
		foreach ($sync->columns->shared() as $column) {
			if ($this->alignColumn(sync: $sync, column: $column) === true) {
				$changed[] = $column[0];
			}
		}

		return $changed;
	}//end apply()

	/**
	 * Change one column's default when this step manages it and it differs from the schema.
	 *
	 * @param TableStructureSync $sync   The table sync.
	 * @param array              $column Pair of column name and schema definition.
	 *
	 * @return bool Whether the default changed.
	 */
	private function alignColumn(TableStructureSync $sync, array $column): bool {
		[$columnName, $columnDef] = $column;
		if ($this->concerns(sync: $sync, column: $column) === false) {
			return false;
		}

		$wanted = ($columnDef['default'] ?? null);
		if ($this->matches(wanted: $wanted, live: $this->liveDefault(raw: $sync->columns->current[$columnName]['default'] ?? null)) === true) {
			return false;
		}

		return $this->change(sync: $sync, column: $column);
	}//end alignColumn()

	/**
	 * Whether a column is one this step manages.
	 *
	 * @param TableStructureSync $sync   The table sync.
	 * @param array              $column Pair of column name and schema definition.
	 *
	 * @return bool True for a property column with a scalar (or no) default.
	 */
	private function concerns(TableStructureSync $sync, array $column): bool {
		[$columnName, $columnDef] = $column;
		if ($this->isPropertyColumn(columnName: $columnName, columnDef: $columnDef) === false) {
			return false;
		}

		$wanted = ($columnDef['default'] ?? null);
		if ($wanted !== null && is_scalar($wanted) === false) {
			return false;
		}

		$liveType = strtolower((string)($sync->columns->current[$columnName]['type'] ?? ''));

		return $sync->isPostgres === true || in_array($liveType, self::MYSQL_NO_DEFAULT, true) === false;
	}//end concerns()

	/**
	 * Whether a column holds a schema property: not a `_` metadata column, not an autoincrement key.
	 *
	 * @param string $columnName The physical column name.
	 * @param array  $columnDef  The required definition.
	 *
	 * @return bool
	 */
	private function isPropertyColumn(string $columnName, array $columnDef): bool {
		return str_starts_with($columnName, '_') === false && ($columnDef['autoincrement'] ?? false) !== true;
	}//end isPropertyColumn()

	/**
	 * The live default as a plain value: null for none, else the unquoted,
	 * uncast text information_schema reports.
	 *
	 * PostgreSQL reports `'open'::character varying`, `false` or `0`; MySQL
	 * reports `open` or `0`; MariaDB reports `'open'`, `0` and `NULL` for none.
	 *
	 * @param mixed $raw The column_default value.
	 *
	 * @return string|null The value, or null when the column has no default.
	 */
	private function liveDefault(mixed $raw): ?string {
		if ($raw === null) {
			return null;
		}

		$text = trim((string)$raw);
		if ($this->isNoDefault(text: $text) === true) {
			return null;
		}

		$text = $this->withoutCast(text: $text);
		if (preg_match("/^'(.*)'$/s", $text, $match) === 1) {
			return str_replace("''", "'", $match[1]);
		}

		return $text;
	}//end liveDefault()

	/**
	 * Whether a reported default means "no default": empty, `NULL` or a cast `NULL::...`.
	 *
	 * @param string $text The trimmed column_default text.
	 *
	 * @return bool
	 */
	private function isNoDefault(string $text): bool {
		return $text === '' || strtoupper($text) === 'NULL' || preg_match('/^NULL::/i', $text) === 1;
	}//end isNoDefault()

	/**
	 * A reported default without its PostgreSQL type cast and without one pair of wrapping parentheses.
	 *
	 * @param string $text The trimmed column_default text.
	 *
	 * @return string
	 */
	private function withoutCast(string $text): string {
		$text = (string)preg_replace('/::[a-z_ ."]+(\([0-9, ]+\))?(\[\])?$/i', '', $text);
		if (preg_match("/^\((.*)\)$/s", $text, $match) === 1) {
			return $match[1];
		}

		return $text;
	}//end withoutCast()

	/**
	 * Whether the live default already is the wanted one.
	 *
	 * @param mixed       $wanted The schema's default, scalar or null.
	 * @param string|null $live   The live default, see liveDefault().
	 *
	 * @return bool True when no statement is needed.
	 */
	private function matches(mixed $wanted, string|null $live): bool {
		if ($wanted === null || $live === null) {
			// Both null, or one is set and the other is not.
			return $wanted === $live;
		}

		if (is_bool($wanted) === true) {
			return $this->boolDefaultIs(wanted: $wanted, live: $live);
		}

		if ($this->isNumberPair(wanted: $wanted, live: $live) === true) {
			return (float)$live === (float)$wanted;
		}

		return $live === (string)$wanted;
	}//end matches()

	/**
	 * Whether a live default spells the wanted boolean (`true`/`t`/`1`/`b'1'` or their false forms).
	 *
	 * @param bool   $wanted The schema's boolean default.
	 * @param string $live   The live default.
	 *
	 * @return bool
	 */
	private function boolDefaultIs(bool $wanted, string $live): bool {
		$truth = ['true' => true, 't' => true, '1' => true, "b'1'" => true, 'false' => false, 'f' => false, '0' => false, "b'0'" => false];

		return ($truth[strtolower($live)] ?? null) === $wanted;
	}//end boolDefaultIs()

	/**
	 * Whether a numeric schema default meets a numeric live default, so they compare as numbers.
	 *
	 * @param mixed  $wanted The schema's default.
	 * @param string $live   The live default.
	 *
	 * @return bool
	 */
	private function isNumberPair(mixed $wanted, string $live): bool {
		return (is_int($wanted) === true || is_float($wanted) === true) && is_numeric($live) === true;
	}//end isNumberPair()

	/**
	 * Set or drop one column's default.
	 *
	 * @param TableStructureSync $sync   The table sync.
	 * @param array              $column Pair of column name and schema definition; its default is set, or dropped when null.
	 *
	 * @return bool Whether the statement succeeded.
	 */
	private function change(TableStructureSync $sync, array $column): bool {
		[$columnName, $columnDef] = $column;
		$wanted = ($columnDef['default'] ?? null);
		$action = $this->defaultClause(wanted: $wanted);

		$this->logger->debug(
			message: '[MagicMapper] Changing column default to follow its schema',
			context: ['tableName' => $sync->tableName, 'columnName' => $columnName, 'default' => $wanted]
		);

		return $this->ddl->attempt(
			sql: 'ALTER TABLE ' . $sync->tableNameQuoted . ' ALTER COLUMN ' . $sync->columnSql()->quote(name: $columnName) . ' ' . $action,
			failure: new MagicDdlFailure(message: '[MagicMapper] Failed to change column default', context: ['columnName' => $columnName])
		);
	}//end change()

	/**
	 * The ALTER COLUMN clause that gives a column the schema's default: SET DEFAULT with the literal, or DROP DEFAULT for null.
	 *
	 * @param mixed $wanted The schema's default, or null for none.
	 *
	 * @return string The clause.
	 */
	private function defaultClause(mixed $wanted): string {
		if ($wanted === null) {
			return 'DROP DEFAULT';
		}

		return 'SET DEFAULT ' . (new MagicColumnAdder(db: $this->db, logger: $this->logger))->defaultLiteral(default: $wanted);
	}//end defaultClause()
}//end class
