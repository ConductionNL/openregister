<?php

/**
 * OpenRegister ReportRowItems
 *
 * The rows of a `rows` section that lists the items of a list inside each object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * The `items` option of a `rows` section: one row per item of a list field.
 *
 * Without the option every method passes the objects through, so a section
 * asks it the same questions either way. A row is the item's own fields plus
 * the object it came from under `OBJECT_KEY`, so a column can read either:
 * `{object, title}` names a field of the object. The items of one object stay
 * together, in the list's order, and the objects keep the order they were read in.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
 */
final class ReportRowItems {

	/**
	 * The key under which a row carries the object its item came from.
	 */
	public const OBJECT_KEY = '@object';

	/**
	 * The field holding the list, or null for one row per object.
	 *
	 * @var string|null
	 */
	private readonly ?string $items;

	/**
	 * The fields of the objects that the columns on the object name.
	 *
	 * @var array<int, string>
	 */
	private readonly array $objectColumns;

	/**
	 * Read the option and check it against the section's columns.
	 *
	 * @param mixed                                                                                  $items   The configured list field, or null.
	 * @param array<int, array{title: string, field: string|null, classifier: ReportClassifier|null, object?: bool}> $columns The columns.
	 *
	 * @throws InvalidArgumentException When `items` is not a field name, a column is a rules column, or an object column has no `items`.
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(mixed $items, array $columns) {
		$this->objectColumns = self::objectFieldsOf(columns: $columns);
		$this->items = self::checkedItems(items: $items, columns: $columns);
	}//end __construct()

	/**
	 * The fields the columns on the object name.
	 *
	 * @param array<int, array{title: string, field: string|null, classifier: ReportClassifier|null, object?: bool}> $columns The columns.
	 *
	 * @return array<int, string>
	 */
	private static function objectFieldsOf(array $columns): array {
		$onObject = array_filter($columns, static fn (array $column): bool => ($column['object'] ?? false) === true);

		return array_values(array_map(static fn (array $column): string => (string) $column['field'], $onObject));
	}//end objectFieldsOf()

	/**
	 * The `items` option, checked against the columns.
	 *
	 * @param mixed             $items   The configured list field, or null.
	 * @param array<int, array> $columns The columns.
	 *
	 * @return string|null The list field, or null for one row per object.
	 *
	 * @throws InvalidArgumentException When it is not a field name, a column is a rules column, or an object column has no `items`.
	 */
	private static function checkedItems(mixed $items, array $columns): ?string {
		if ($items === null) {
			self::assertNoObjectColumns(columns: $columns);
			return null;
		}

		self::assertListField(items: $items);
		self::assertFieldColumns(columns: $columns);

		return $items;
	}//end checkedItems()

	/**
	 * Refuse an object column when the section lists no items.
	 *
	 * @param array<int, array> $columns The columns.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a column reads the object.
	 */
	private static function assertNoObjectColumns(array $columns): void {
		if (self::objectFieldsOf(columns: $columns) !== []) {
			throw new InvalidArgumentException('A rows section reads an object column only with `items`');
		}
	}//end assertNoObjectColumns()

	/**
	 * Refuse an `items` that is not a list field name.
	 *
	 * @param mixed $items The configured value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not a non-empty string.
	 */
	private static function assertListField(mixed $items): void {
		if (is_string($items) === false || $items === '') {
			throw new InvalidArgumentException('`items` of a rows section names a list field');
		}
	}//end assertListField()

	/**
	 * Refuse a rules column when the section lists items.
	 *
	 * @param array<int, array> $columns The columns.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a column is a classifier.
	 */
	private static function assertFieldColumns(array $columns): void {
		if (array_filter($columns, static fn (array $column): bool => $column['classifier'] !== null) !== []) {
			throw new InvalidArgumentException('A rows section with `items` takes field columns, not rules');
		}
	}//end assertFieldColumns()

	/**
	 * The fields to read from the objects: the columns' own fields, or with `items` the list and the object columns.
	 *
	 * The item columns and the sort belong to the items, which the read guard
	 * cannot check as properties of the schema.
	 *
	 * @param array<int, string> $fields The fields the columns and the sort name.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function readFields(array $fields): array {
		if ($this->items === null) {
			return $fields;
		}

		return array_values(array_unique(array_merge([$this->items], $this->objectColumns)));
	}//end readFields()

	/**
	 * What the rows are, for the note on a cut list.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function noun(): string {
		if ($this->items === null) {
			return 'objects';
		}

		return 'items';
	}//end noun()

	/**
	 * One row per item of the list in each object; the objects themselves without the option.
	 *
	 * An object whose list is missing, empty or not a list gives no rows, and an
	 * entry of the list that is not itself a record (a bare number, say) is skipped.
	 *
	 * @param array<int, array<string, mixed>> $objects The objects.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function expand(array $objects): array {
		if ($this->items === null) {
			return $objects;
		}

		$rows = [];
		foreach ($objects as $object) {
			$rows = array_merge($rows, $this->rowsOf(object: $object));
		}

		return $rows;
	}//end expand()

	/**
	 * The rows of one object: its items, each carrying the object.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rowsOf(array $object): array {
		$list = ReportRowFields::valueOf(row: $object, field: (string) $this->items);
		if (is_array($list) === false) {
			return [];
		}

		$records = array_filter(array_values($list), 'is_array');

		return array_map(static fn (array $item): array => array_merge($item, [self::OBJECT_KEY => $object]), array_values($records));
	}//end rowsOf()

	/**
	 * The value a column shows on one row: its field of the row, or of the object the item sits in.
	 *
	 * @param array<string, mixed>                                                                     $row    The row.
	 * @param array{title: string, field: string|null, classifier: ReportClassifier|null, object?: bool} $column The column.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function valueOf(array $row, array $column): mixed {
		if (($column['object'] ?? false) === true) {
			return ReportRowFields::valueOf(row: ($row[self::OBJECT_KEY] ?? []), field: (string) $column['field']);
		}

		return ReportRowFields::valueOf(row: $row, field: (string) $column['field']);
	}//end valueOf()
}//end class
