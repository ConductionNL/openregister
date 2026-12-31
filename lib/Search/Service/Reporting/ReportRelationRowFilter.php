<?php

/**
 * OpenRegister ReportRelationRowFilter
 *
 * Filters and dates a section's objects by a field of a related object.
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
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;

/**
 * Splits a section's filter and date field into what the database applies and what is read through a relation.
 *
 * A filter key or a `dateField` written as `<relation>.<field>` cannot be a database filter on the
 * source objects, because the value lives on the related object. Those keys are taken out of the
 * database filter; the rows are read, the relation paths filled (ReportRelationPaths, once per
 * section, with the reader's rights), and `keeps()` then leaves out every row whose related value
 * does not match. A row whose relation is empty, points to a missing object or to one the reader
 * may not see has no related value, so it is left out.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */
final class ReportRelationRowFilter {

	/**
	 * The comparison operators a relation-path filter accepts, as the database filter writes them.
	 */
	private const OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'in'];

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>                $filter   The source filter without its relation-path keys.
	 * @param array<string, array<string, mixed>> $paths    The relation-path filters, as operator => value.
	 * @param string|null                         $datePath The relation-path date field, or null when the date is a plain field.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function __construct(
		public readonly array $filter,
		public readonly array $paths,
		public readonly ?string $datePath,
	) {
	}//end __construct()

	/**
	 * Split a source filter and date field.
	 *
	 * @param array<string, mixed> $filter    The section's source filter.
	 * @param string               $dateField The section's date field.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When a relation-path filter uses an operator other than eq, ne, gt, gte, lt, lte or in.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the field name.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function split(array $filter, string $dateField): self {
		$paths = [];
		foreach ($filter as $key => $condition) {
			if (is_string($key) === false || ReportRelationPaths::split(field: $key) === null) {
				continue;
			}

			$paths[$key] = self::operators(path: $key, condition: $condition);
			unset($filter[$key]);
		}

		$datePath = null;
		if (ReportRelationPaths::split(field: $dateField) !== null) {
			$datePath = $dateField;
		}

		return new self(filter: $filter, paths: $paths, datePath: $datePath);
	}//end split()

	/**
	 * Whether rows must be read and filled before they can be counted: a relation-path filter or date is set.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function readsRelations(): bool {
		return $this->paths !== [] || $this->datePath !== null;
	}//end readsRelations()

	/**
	 * The relation paths the rows need filled for this filter.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function readPaths(): array {
		$paths = array_keys($this->paths);
		if ($this->datePath !== null && in_array($this->datePath, $paths, true) === false) {
			$paths[] = $this->datePath;
		}

		return $paths;
	}//end readPaths()

	/**
	 * The database filter for a period: narrowed on the date field when that is a plain field.
	 *
	 * @param ReportPeriod $period    The period the report covers.
	 * @param string       $dateField The section's date field.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function databaseFilter(ReportPeriod $period, string $dateField): array {
		if ($this->datePath !== null) {
			return $this->filter;
		}

		return $period->narrow(filter: $this->filter, field: $dateField);
	}//end databaseFilter()

	/**
	 * Whether a filled row meets every relation-path filter and, for a relation-path date, falls in the period.
	 *
	 * @param array<string, mixed> $row    The row, with its relation paths filled.
	 * @param ReportPeriod         $period The period the report covers.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function keeps(array $row, ReportPeriod $period): bool {
		foreach ($this->paths as $path => $operators) {
			if (self::meets(value: ($row[$path] ?? null), operators: $operators) === false) {
				return false;
			}
		}

		if ($this->datePath === null) {
			return true;
		}

		return self::inPeriod(value: ($row[$this->datePath] ?? null), bounds: $period->narrow(filter: [], field: 'date')['date']);
	}//end keeps()

	/**
	 * Keep the rows that meet the filter, in their order.
	 *
	 * @param list<array<string, mixed>> $rows   The filled rows.
	 * @param ReportPeriod               $period The period the report covers.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function kept(array $rows, ReportPeriod $period): array {
		return array_values(array_filter($rows, fn (array $row): bool => $this->keeps(row: $row, period: $period)));
	}//end kept()

	/**
	 * Whether a row meets a plain filter as a calculated metric's condition writes it: `[field => value]` or
	 * `[field => ['ne' => value]]`, with the operators a relation-path filter accepts.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param array<string, mixed> $filter The condition's filter.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException When an operator is not supported.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function meetsFilter(array $row, array $filter): bool {
		foreach ($filter as $field => $condition) {
			$field = (string)$field;
			$value = ($row[$field] ?? ReportRowFields::valueOf(row: $row, field: $field));
			if (self::meets(value: $value, operators: self::operators(path: $field, condition: $condition)) === false) {
				return false;
			}
		}

		return true;
	}//end meetsFilter()

	/**
	 * A filter condition as operator => value: a scalar is `eq`, a list is `in`.
	 *
	 * @param string $path      The relation path, for the refusal.
	 * @param mixed  $condition The condition as the template writes it.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When an operator is not supported.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function operators(string $path, mixed $condition): array {
		if (is_array($condition) === false) {
			return ['eq' => $condition];
		}

		if (array_is_list($condition) === true) {
			return ['in' => $condition];
		}

		foreach (array_keys($condition) as $operator) {
			if (in_array($operator, self::OPERATORS, true) === false) {
				throw new InvalidArgumentException('The filter on relation path "'.$path.'" supports eq, ne, gt, gte, lt, lte and in, not "'.$operator.'"');
			}
		}

		return $condition;
	}//end operators()

	/**
	 * Whether a related value meets every operator; an empty related value meets none.
	 *
	 * @param mixed                $value     The related value.
	 * @param array<string, mixed> $operators The operators and their values.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function meets(mixed $value, array $operators): bool {
		if ($value === null || is_scalar($value) === false) {
			return false;
		}

		foreach ($operators as $operator => $expected) {
			if (self::compares(value: $value, condition: [(string)$operator => $expected]) === false) {
				return false;
			}
		}

		return true;
	}//end meets()

	/**
	 * One comparison of a related value; values compare as text, numbers as numbers.
	 *
	 * @param int|float|string|bool $value     The related value.
	 * @param array<string, mixed>  $condition One operator and the value to compare with, as `[operator => expected]`.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function compares(int|float|string|bool $value, array $condition): bool {
		$operator = (string)array_key_first($condition);
		$expected = reset($condition);
		if ($operator === 'in') {
			$list = array_map(static fn (mixed $item): string => self::text(value: $item), (array)$expected);
			return in_array(self::text(value: $value), $list, true);
		}

		return self::orderMatches(operator: $operator, order: self::order(left: $value, right: $expected));
	}//end compares()

	/**
	 * Whether an order (below, at or above zero) satisfies a comparison operator.
	 *
	 * @param string $operator The operator: eq, ne, gt, gte, lt or lte.
	 * @param int    $order    Below, at or above zero.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function orderMatches(string $operator, int $order): bool {
		return match ($operator) {
			'eq' => $order === 0,
			'ne' => $order !== 0,
			'gt' => $order > 0,
			'gte' => $order >= 0,
			'lt' => $order < 0,
			default => $order <= 0,
		};
	}//end orderMatches()

	/**
	 * The order of two values: numerically when both are numbers, else as text.
	 *
	 * @param mixed $left  The related value.
	 * @param mixed $right The value it is compared with.
	 *
	 * @return int Below, at or above zero.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function order(mixed $left, mixed $right): int {
		if (is_numeric($left) === true && is_numeric($right) === true) {
			return ((float)$left <=> (float)$right);
		}

		return strcmp(self::text(value: $left), self::text(value: $right));
	}//end order()

	/**
	 * A value as the text a filter compares: booleans as `true` and `false`.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function text(mixed $value): string {
		return match (true) {
			$value === true => 'true',
			$value === false => 'false',
			is_scalar($value) => (string)$value,
			default => '',
		};
	}//end text()

	/**
	 * Whether a related date falls within the period's bounds (from inclusive, end exclusive).
	 *
	 * @param mixed                        $value  The related date.
	 * @param array{gte: string, lt: string} $bounds The period's bounds.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function inPeriod(mixed $value, array $bounds): bool {
		$moment = self::moment(value: $value);
		if ($moment === null) {
			return false;
		}

		return $moment >= self::moment(value: $bounds['gte']) && $moment < self::moment(value: $bounds['lt']);
	}//end inPeriod()

	/**
	 * A date or moment as a point in time, or null when it is not one.
	 *
	 * @param mixed $value The date or moment.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Exception) {
			return null;
		}
	}//end moment()
}//end class
