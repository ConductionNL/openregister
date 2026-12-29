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
		$onObject = array_filter($columns, static fn (array $column): bool => ($column['object'] ?? false) === true);
		$this->objectColumns = array_values(array_map(static fn (array $column): string => (string) $column['field'], $onObject));
		if ($items === null) {
			if ($this->objectColumns !== []) {
				throw new InvalidArgumentException('A rows section reads an object column only with `items`');
			}

			$this->items = null;
			return;
		}

		if (is_string($items) === false || $items === '') {
			throw new InvalidArgumentException('`items` of a rows section names a list field');
		}

		if (array_filter($columns, static fn (array $column): bool => $column['classifier'] !== null) !== []) {
			throw new InvalidArgumentException('A rows section with `items` takes field columns, not rules');
		}

		$this->items = $items;
	}//end __construct()

	/**
	 * Whether the section lists items rather than objects.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function isActive(): bool {
		return $this->items !== null;
	}//end isActive()

	/**
	 * The fields to read from the objects: the list and the object columns.
	 *
	 * The item columns and the sort belong to the items, which the read guard
	 * cannot check as properties of the schema.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
	 */
	public function objectFields(): array {
		return array_values(array_unique(array_merge([(string) $this->items], $this->objectColumns)));
	}//end objectFields()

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
			$list = ReportRowFields::valueOf(row: $object, field: $this->items);
			if (is_array($list) === false) {
				continue;
			}

			foreach (array_values($list) as $item) {
				if (is_array($item) === true) {
					$rows[] = array_merge($item, [self::OBJECT_KEY => $object]);
				}
			}
		}

		return $rows;
	}//end expand()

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
