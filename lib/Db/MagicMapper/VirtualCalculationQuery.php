<?php

/**
 * OpenRegister VirtualCalculationQuery
 *
 * Puts a list request's filters and sorts on calculations that are not stored onto a magic-table query.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Calculation\Query\UntranslatableCalculationException;
use OCA\OpenRegister\Service\Calculation\Query\VirtualCalculationFilters;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * A property whose calculation says `materialise: false` has no column, so a
 * filter or sort on it is rewritten as a condition or sort on the stored dates
 * the calculation reads. The current time is read once, on first use, so every
 * filter, sort and count of one request compares with the same moment.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
final class VirtualCalculationQuery
{
	use MagicColumnNameTrait;

	/**
	 * The request's current time, once read.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $now = null;

	/**
	 * Add the condition a filter on a virtual calculation asks for.
	 *
	 * @param ObjectFilterRun                $fields The filter pass: its query and the schema's properties.
	 * @param array{0: int|string, 1: mixed} $filter The filtered property and the filter value.
	 *
	 * @return bool Whether the property is a virtual calculation (and the condition was added).
	 *
	 * @throws UntranslatableCalculationException When the calculation or the value has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function filter(ObjectFilterRun $fields, array $filter): bool
	{
		[$field, $value] = $filter;
		$qb              = $fields->table->qb;
		$predicate       = $this->filtersOf(properties: $fields->properties)->predicate(name: (string) $field, value: $value);
		if ($predicate === null) {
			return false;
		}

		$qb->andWhere($this->sqlOn(qb: $qb)->condition(predicate: $predicate));
		return true;
	}//end filter()

	/**
	 * Add the sort an order on a virtual calculation asks for.
	 *
	 * @param array<string, mixed>|null $properties The schema's properties.
	 * @param FieldOrder                $term       The ordered field, its direction and its query.
	 *
	 * @return bool Whether the field is a virtual calculation (and the sort was added).
	 *
	 * @throws UntranslatableCalculationException When the calculation has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function order(?array $properties, FieldOrder $term): bool
	{
		$order = $this->filtersOf(properties: $properties)->order(name: $term->field, direction: $term->direction);
		if ($order === null) {
			return false;
		}

		$this->sqlOn(qb: $term->qb)->orderBy(order: $order);
		return true;
	}//end order()

	/**
	 * The filter reader for one schema's properties, at the request's time.
	 *
	 * @param array<string, mixed>|null $properties The schema's properties.
	 *
	 * @return VirtualCalculationFilters
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	private function filtersOf(?array $properties): VirtualCalculationFilters
	{
		$this->now ??= new DateTimeImmutable('now');
		return new VirtualCalculationFilters(properties: ($properties ?? []), now: $this->now);
	}//end filtersOf()

	/**
	 * The SQL writer for one query, naming a property's column on the main table.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return TemporalPredicateSql
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	private function sqlOn(IQueryBuilder $qb): TemporalPredicateSql
	{
		return new TemporalPredicateSql(
			qb: $qb,
			column: fn (string $property): string => 't.'.$this->sanitizeColumnName(name: $property)
		);
	}//end sqlOn()
}//end class
