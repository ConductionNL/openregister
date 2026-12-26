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
	 * The scan's select list, or null when the table has no column it can name.
	 *
	 * @param ScanSubject $subject The schema and table scanned.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function selectList(ScanSubject $subject): ?string {
		$properties = $this->propertiesByColumn(schema: $subject->schema);
		$selected   = [];
		foreach (($this->tableColumns)($subject->table->name) as $column) {
			if (preg_match(self::COLUMN, $column) !== 1) {
				continue;
			}

			$selected[] = $this->select(column: $column, property: $properties[$column] ?? null, subject: $subject);
		}

		if ($selected === []) {
			return null;
		}

		return implode(', ', $selected);
	}//end selectList()

	/**
	 * One column of the select list: the column itself, or NULL under its name.
	 *
	 * @param string      $column   The column name.
	 * @param string|null $property The property it holds, null when it holds none.
	 * @param ScanSubject $subject  The schema and table scanned.
	 *
	 * @return string
	 */
	private function select(string $column, ?string $property, ScanSubject $subject): string {
		$quoted = $subject->table->quoted(column: $column);
		if (str_starts_with($column, '_') === true) {
			return $quoted;
		}

		if ($property !== null && ($this->mayRead)($subject->schema, $property) === true) {
			return $quoted;
		}

		return 'NULL AS '.$quoted;
	}//end select()

	/**
	 * The schema's property names, keyed by the column that holds each.
	 *
	 * @param Schema $schema The scanned schema.
	 *
	 * @return array<string, string>
	 */
	private function propertiesByColumn(Schema $schema): array {
		$byColumn = [];
		foreach (array_keys($schema->getProperties() ?? []) as $property) {
			$byColumn[$this->sanitizeColumnName(name: $property)] = (string) $property;
		}

		return $byColumn;
	}//end propertiesByColumn()
}//end class
