<?php

/**
 * OpenRegister ReportRowList
 *
 * The columns, sort and limit of a `rows` section, and the table it gives.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A `rows` section lists objects as table rows.
 *
 * `columns` holds a field name, `{field, title}`, or `{title, rules, otherwise}`
 * for the label a classifier gives the object. `sort` is `{field, direction}`,
 * `limit` cuts the list (default 1000); a cut list ends with a row naming the
 * limit and the number of objects, so every writer shows it.
 *
 * With `items` naming a list field, the section has one row per item of that
 * list inside each object instead of one per object (see `ReportRowItems`).
 * A column `{field, last, otherwise}` shows a field of the last entry of the
 * list in `field` (see `ReportLastItem`).
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportRowList {

	/**
	 * The limit when the section names none.
	 */
	public const DEFAULT_LIMIT = 1000;

	/**
	 * The columns, each with a title and either a field or a classifier.
	 *
	 * @var array<int, array{title: string, field: string|null, classifier: ReportClassifier|null, object?: bool, last?: ReportLastItem}>
	 */
	private array $columns = [];

	/**
	 * The items option: one row per item of a list, or one per object when it names none.
	 *
	 * @var ReportRowItems
	 */
	private ReportRowItems $itemRows;

	/**
	 * The sort field, or null for the reader's order.
	 *
	 * @var string|null
	 */
	private ?string $sortField = null;

	/**
	 * Whether the sort is descending.
	 *
	 * @var boolean
	 */
	private bool $descending = false;

	/**
	 * The most rows listed.
	 *
	 * @var integer
	 */
	public readonly int $limit;

	/**
	 * Read a `rows` section.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @throws InvalidArgumentException When a column, the sort or the limit is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(array $section) {
		$columns = ($section['columns'] ?? null);
		if (is_array($columns) === false || $columns === []) {
			throw new InvalidArgumentException('A rows section needs `columns`');
		}

		foreach (array_values($columns) as $index => $column) {
			$this->columns[] = self::column(column: $column, index: $index);
		}

		$this->itemRows = new ReportRowItems(items: ($section['items'] ?? null), columns: $this->columns);
		$this->readSort(sort: ($section['sort'] ?? null));
		$this->limit = self::limitOf(limit: ($section['limit'] ?? self::DEFAULT_LIMIT));
	}//end __construct()

	/**
	 * The row limit, checked.
	 *
	 * @param mixed $limit The configured limit.
	 *
	 * @return integer
	 *
	 * @throws InvalidArgumentException When it lies outside 1 and the row cap.
	 */
	private static function limitOf(mixed $limit): int {
		$limit = (int) $limit;
		if ($limit < 1 || $limit > ReportRowReader::ROW_CAP) {
			throw new InvalidArgumentException(sprintf('The limit of a rows section lies between 1 and %d', ReportRowReader::ROW_CAP));
		}

		return $limit;
	}//end limitOf()

	/**
	 * One column, checked.
	 *
	 * @param mixed   $column The column.
	 * @param integer $index  Its position, for the refusal.
	 *
	 * @return array{title: string, field: string|null, classifier: ReportClassifier|null, object?: bool, last?: ReportLastItem}
	 *
	 * @throws InvalidArgumentException When it names no field and no rules.
	 */
	private static function column(mixed $column, int $index): array {
		$fieldColumn = self::fieldColumn(column: $column);
		if ($fieldColumn !== null) {
			return $fieldColumn;
		}

		if (is_array($column) === true && is_array($column['rules'] ?? null) === true) {
			return ['title' => (string)($column['title'] ?? 'Label'), 'field' => null, 'classifier' => new ReportClassifier(section: $column)];
		}

		throw new InvalidArgumentException(sprintf('Column %d of a rows section needs a `field` or `rules`', ($index + 1)));
	}//end column()

	/**
	 * A column that shows a field: a field name, `{field, title}`, or `{object, title}` for a field of the object an item sits in.
	 *
	 * With `last` it shows a field of the last entry of the list in that field.
	 *
	 * @param mixed $column The column.
	 *
	 * @return array{title: string, field: string, classifier: null, object: bool, last: ReportLastItem}|null Null when it names no field.
	 *
	 * @throws InvalidArgumentException When its `last` or `otherwise` is malformed.
	 */
	private static function fieldColumn(mixed $column): ?array {
		$field = $column;
		$title = $column;
		if (is_array($column) === true) {
			$field = ($column['field'] ?? $column['object'] ?? null);
			$title = ($column['title'] ?? $field);
		}

		if (is_string($field) === false || $field === '') {
			return null;
		}

		return self::withColumnOptions(column: $column, shown: ['title' => (string) $title, 'field' => $field, 'classifier' => null]);
	}//end fieldColumn()

	/**
	 * A field column with the options its configuration names: `object` and `last`.
	 *
	 * @param mixed                                           $column The configured column.
	 * @param array{title: string, field: string, classifier: null} $shown  The title and field it shows.
	 *
	 * @return array{title: string, field: string, classifier: null, object: bool, last: ReportLastItem}
	 *
	 * @throws InvalidArgumentException When its `last` or `otherwise` is malformed.
	 */
	private static function withColumnOptions(mixed $column, array $shown): array {
		return $shown + ['object' => self::namesObjectField(column: $column), 'last' => new ReportLastItem(column: $column)];
	}//end withColumnOptions()

	/**
	 * Whether a column is `{object, title}`: a field of the object an item sits in.
	 *
	 * @param mixed $column The column.
	 *
	 * @return bool
	 */
	private static function namesObjectField(mixed $column): bool {
		return is_array($column) === true && isset($column['object']) === true;
	}//end namesObjectField()

	/**
	 * Read `sort`: a field name, or `{field, direction}` with `asc` or `desc`.
	 *
	 * @param mixed $sort The sort.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the direction is neither asc nor desc.
	 */
	private function readSort(mixed $sort): void {
		if (is_string($sort) === true && $sort !== '') {
			$this->sortField = $sort;
			return;
		}

		if (is_array($sort) === false || is_string($sort['field'] ?? null) === false) {
			return;
		}

		$this->sortField = $sort['field'];
		$this->descending = self::isDescending(direction: ($sort['direction'] ?? 'asc'));
	}//end readSort()

	/**
	 * Whether a sort direction is `desc`.
	 *
	 * @param mixed $direction `asc` or `desc`, in any case.
	 *
	 * @return boolean
	 *
	 * @throws InvalidArgumentException When the direction is neither asc nor desc.
	 */
	private static function isDescending(mixed $direction): bool {
		$direction = strtolower((string) $direction);
		if (in_array($direction, ['asc', 'desc'], true) === false) {
			throw new InvalidArgumentException('The sort direction is asc or desc');
		}

		return $direction === 'desc';
	}//end isDescending()

	/**
	 * The fields the list reads, for the read guard.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function fields(): array {
		$fields = [];
		foreach ($this->columns as $column) {
			$more = [$column['field']];
			if ($column['classifier'] !== null) {
				$more = $column['classifier']->fields();
			}

			$fields = array_merge($fields, $more);
		}

		if ($this->sortField !== null) {
			$fields[] = $this->sortField;
		}

		return $this->itemRows->readFields(fields: array_values(array_unique(array_filter($fields, 'is_string'))));
	}//end fields()

	/**
	 * The objects as a table, sorted and cut at the limit.
	 *
	 * @param iterable<array<string, mixed>> $rows  The objects.
	 * @param DateTimeImmutable              $today The render date, for a classifier column.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function table(iterable $rows, DateTimeImmutable $today): array {
		$objects = $this->sorted(objects: $this->itemRows->expand(objects: iterator_to_array($rows, false)));
		$total = count($objects);
		$listed = [];
		foreach (array_slice($objects, 0, $this->limit) as $object) {
			$listed[] = $this->cells(object: $object, today: $today);
		}

		if ($total > $this->limit) {
			$listed[] = [sprintf('Showing the first %d of %d %s (limit %d).', $this->limit, $total, $this->itemRows->noun(), $this->limit)];
		}

		return ['columns' => array_column($this->columns, 'title'), 'rows' => $listed];
	}//end table()

	/**
	 * The objects in sort order; empty values last, whichever the direction.
	 *
	 * @param array<int, array<string, mixed>> $objects The objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function sorted(array $objects): array {
		if ($this->sortField === null) {
			return $objects;
		}

		$field = $this->sortField;
		$sign = $this->sign();
		usort(
			$objects,
			static fn (array $left, array $right): int => self::compareRows(
				values: [ReportRowFields::valueOf(row: $left, field: $field), ReportRowFields::valueOf(row: $right, field: $field)],
				sign: $sign
			)
		);

		return $objects;
	}//end sorted()

	/**
	 * The sort sign: 1 ascending, -1 descending.
	 *
	 * @return integer
	 */
	private function sign(): int {
		if ($this->descending === true) {
			return -1;
		}

		return 1;
	}//end sign()

	/**
	 * The sort order of two objects' values; an empty value sorts last.
	 *
	 * @param array{0: mixed, 1: mixed} $values The two values.
	 * @param integer                   $sign   1 ascending, -1 descending.
	 *
	 * @return integer
	 */
	private static function compareRows(array $values, int $sign): int {
		[$first, $second] = $values;
		if (is_scalar($first) === false || is_scalar($second) === false) {
			return ((int) is_scalar($second) - (int) is_scalar($first));
		}

		return ($sign * ($first <=> $second));
	}//end compareRows()

	/**
	 * The cells of one object: field values as text or numbers, classifier labels.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param DateTimeImmutable    $today  The render date.
	 *
	 * @return array<int, mixed>
	 */
	private function cells(array $object, DateTimeImmutable $today): array {
		$cells = [];
		foreach ($this->columns as $column) {
			if ($column['classifier'] !== null) {
				$cells[] = $column['classifier']->labelOf(row: $object, today: $today);
				continue;
			}

			$value = $this->itemRows->valueOf(row: $object, column: $column);
			if (isset($column['last']) === true) {
				$value = $column['last']->valueOf(list: $value);
			}

			$cells[] = self::cell(value: $value);
		}

		return $cells;
	}//end cells()

	/**
	 * One cell: a number or text stays, a list is joined, anything else is empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|float|string|null
	 */
	private static function cell(mixed $value): int|float|string|null {
		if (is_bool($value) === true) {
			return self::yesNo(value: $value);
		}

		if (is_scalar($value) === true) {
			return $value;
		}

		if (is_array($value) === true) {
			return self::joined(values: $value);
		}

		return null;
	}//end cell()

	/**
	 * A boolean as `yes` or `no`.
	 *
	 * @param boolean $value The value.
	 *
	 * @return string
	 */
	private static function yesNo(bool $value): string {
		if ($value === true) {
			return 'yes';
		}

		return 'no';
	}//end yesNo()

	/**
	 * A list of scalars joined with commas; null when it holds anything else.
	 *
	 * @param array<mixed> $values The list.
	 *
	 * @return string|null
	 */
	private static function joined(array $values): ?string {
		if (array_filter($values, 'is_scalar') !== $values) {
			return null;
		}

		return implode(', ', array_map('strval', $values));
	}//end joined()
}//end class
