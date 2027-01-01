<?php

/**
 * The columns a plan's scan selects for one caller.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use OCA\OpenRegister\Db\Schema;

/**
 * The select list of a scan: every metadata column, and each property column the caller may read.
 *
 * A plan projects, joins and filters above its scans, so a column the scan selects can reach the
 * result. A property column the caller may not read is therefore selected as NULL under its own
 * name, which keeps every plan above the scan valid while the value never leaves the database.
 *
 * FAILS CLOSED. The question asked is whether the caller may read the property at all, not on
 * some row, so a conditional read rule withholds the column. A column that names no property of
 * the schema is withheld too: nobody checked who may read it.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanColumns {

	use MagicColumnNameTrait;

	/**
	 * A column name the select list can quote without escaping.
	 */
	private const COLUMN = '/^[A-Za-z0-9_]{1,63}$/';

	/**
	 * Build the column check for one caller.
	 *
	 * @param Closure(string): array<int, string> $tableColumns The column names of a magic table, without prefix.
	 * @param Closure(Schema, string): bool       $mayRead      Whether the caller may read a property at all.
	 */
	public function __construct(
		private readonly Closure $tableColumns,
		private readonly Closure $mayRead,
	) {
	}//end __construct()

	/**
	 * The schema properties the caller may read that have a column in the table,
	 * keyed by property name with the column as value. Metadata columns are not
	 * properties, so an unpivot never turns them into predicates (REQ-SEA-004).
	 *
	 * @param ScanSubject $subject The schema and table scanned.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
	 */
	public function visibleProperties(ScanSubject $subject): array {
		$present  = array_flip(($this->tableColumns)($subject->table->name));
		$readable = $this->readableColumns(schema: $subject->schema);
		$visible  = [];
		foreach (array_keys($subject->schema->getProperties()) as $property) {
			$column = $this->sanitizeColumnName(name: $property);
			if (isset($present[$column]) === true && preg_match(self::COLUMN, $column) === 1 && $readable[$column] === true) {
				$visible[(string) $property] = $column;
			}
		}

		return $visible;
	}//end visibleProperties()

	/**
	 * The scan's select list, or null when the table has no column it can name.
	 *
	 * @param ScanSubject $subject The schema and table scanned.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function selectList(ScanSubject $subject): ?string {
		$readable = $this->readableColumns(schema: $subject->schema);
		$selected = [];
		foreach (($this->tableColumns)($subject->table->name) as $column) {
			if (preg_match(self::COLUMN, $column) !== 1) {
				continue;
			}

			$quoted     = $subject->table->quoted(column: $column);
			$selected[] = self::select(quoted: $quoted, shown: self::shows(column: $column, readable: $readable));
		}

		if ($selected === []) {
			return null;
		}

		return implode(', ', $selected);
	}//end selectList()

	/**
	 * One column of the select list: the column itself, or NULL under its name.
	 *
	 * @param string $quoted The quoted column name.
	 * @param bool   $shown  Whether its value may be shown.
	 *
	 * @return string
	 */
	private static function select(string $quoted, bool $shown): string {
		if ($shown === true) {
			return $quoted;
		}

		return 'NULL AS '.$quoted;
	}//end select()

	/**
	 * Whether a column's value may be shown: a property column only when readable, a metadata column always.
	 *
	 * @param string              $column   The column name.
	 * @param array<string, bool> $readable Whether each property column is readable, keyed by column.
	 *
	 * @return bool
	 */
	private static function shows(string $column, array $readable): bool {
		if (array_key_exists($column, $readable) === true) {
			return $readable[$column];
		}

		return str_starts_with($column, '_') === true;
	}//end shows()

	/**
	 * Whether the caller may read each property of the schema, keyed by the column that holds it;
	 * a column two properties map to is readable only when both are.
	 *
	 * @param Schema $schema The scanned schema.
	 *
	 * @return array<string, bool>
	 */
	private function readableColumns(Schema $schema): array {
		$readable = [];
		foreach (array_keys($schema->getProperties()) as $property) {
			$column            = $this->sanitizeColumnName(name: $property);
			$readable[$column] = ($readable[$column] ?? true) === true && ($this->mayRead)($schema, (string) $property) === true;
		}

		return $readable;
	}//end readableColumns()
}//end class
