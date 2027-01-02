<?php

/**
 * OpenRegister SearchTrailFilterConditions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;

/**
 * Turns one search-trail list filter into its WHERE condition: a list is any-of,
 * `IS NULL` / `IS NOT NULL` test for null, a comma-separated string is an IN
 * list, anything else is an equality. Moved out of SearchTrailMapper, which
 * decides which columns may be filtered.
 *
 * @spec openspec/specs/search-trail-recording/spec.md
 */
final class SearchTrailFilterConditions {

	/**
	 * Apply one column filter.
	 *
	 * An array matches any of its values. A string holding commas matches any
	 * of its trimmed parts. The markers `IS NULL` and `IS NOT NULL` add their
	 * null check and nothing else.
	 *
	 * @param SearchTrailFilterRun $run   The query and the column.
	 * @param mixed                $value The filter value.
	 *
	 * @return void
	 */
	public function apply(SearchTrailFilterRun $run, mixed $value): void {
		if (is_array($value) === true) {
			$this->applyArrayFilter(run: $run, value: $value);
			return;
		}

		if ($value === 'IS NOT NULL' || $value === 'IS NULL') {
			$run->qb->andWhere($this->nullCondition(run: $run, marker: $value));
			return;
		}

		$run->qb->andWhere($this->valueCondition(run: $run, value: $value));
	}//end apply()

	/**
	 * An array filter: a moment bound when it carries `beforeNow` or `before`, otherwise any of its values.
	 *
	 * @param SearchTrailFilterRun $run   The query and the column.
	 * @param array<mixed>         $value The filter value.
	 *
	 * @return void
	 */
	private function applyArrayFilter(SearchTrailFilterRun $run, array $value): void {
		$bound = $this->momentBound(run: $run, value: $value);
		if ($bound !== null) {
			$run->qb->andWhere($run->qb->expr()->lt($run->field, $bound));
			return;
		}

		$this->applyAnyOfFilter(run: $run, values: $value);
	}//end applyArrayFilter()

	/**
	 * The moment an array filter bounds its column by, or null when it is a list of values.
	 *
	 * `beforeNow` reads the database clock, the same clock clearLogs() compares `expires` with,
	 * so the render moment and the stored expiry are read in one time zone. `before` is a
	 * 'Y-m-d H:i:s' moment given by the caller.
	 *
	 * @param SearchTrailFilterRun $run   The query and the column.
	 * @param array<mixed>         $value The filter value.
	 *
	 * @return IQueryFunction|IParameter|null
	 */
	private function momentBound(SearchTrailFilterRun $run, array $value): IQueryFunction|IParameter|null {
		if (($value['beforeNow'] ?? false) === true) {
			return $run->qb->createFunction('CURRENT_TIMESTAMP');
		}

		if (isset($value['before']) === true) {
			return $run->qb->createNamedParameter((string)$value['before']);
		}

		return null;
	}//end momentBound()

	/**
	 * Equality on a value, or membership of its trimmed parts when it is a string holding commas.
	 *
	 * @param SearchTrailFilterRun $run   The query and the column.
	 * @param mixed                $value The filter value.
	 *
	 * @return string
	 */
	private function valueCondition(SearchTrailFilterRun $run, mixed $value): string {
		$qb = $run->qb;
		if (is_string($value) === true && strpos($value, ',') !== false) {
			$values = array_map('trim', explode(',', $value));
			return $qb->expr()->in($run->field, $qb->createNamedParameter($values, IQueryBuilder::PARAM_STR_ARRAY));
		}

		return $qb->expr()->eq($run->field, $qb->createNamedParameter($value));
	}//end valueCondition()

	/**
	 * Match any of the values (each may be a null marker); no values adds nothing.
	 *
	 * @param SearchTrailFilterRun $run    The query and the column.
	 * @param array                $values The values, like ['IS NULL', ''].
	 *
	 * @return void
	 */
	private function applyAnyOfFilter(SearchTrailFilterRun $run, array $values): void {
		$qb = $run->qb;
		$conditions = [];
		foreach ($values as $val) {
			if ($val === 'IS NULL' || $val === 'IS NOT NULL') {
				$conditions[] = $this->nullCondition(run: $run, marker: $val);
				continue;
			}

			$conditions[] = $qb->expr()->eq($run->field, $qb->createNamedParameter($val));
		}

		if (empty($conditions) === false) {
			$qb->andWhere($qb->expr()->orX(...$conditions));
		}
	}//end applyAnyOfFilter()

	/**
	 * The null check a marker stands for.
	 *
	 * @param SearchTrailFilterRun $run    The query and the column.
	 * @param string               $marker `IS NULL` or `IS NOT NULL`.
	 *
	 * @return string
	 */
	private function nullCondition(SearchTrailFilterRun $run, string $marker): string {
		if ($marker === 'IS NULL') {
			return $run->qb->expr()->isNull($run->field);
		}

		return $run->qb->expr()->isNotNull($run->field);
	}//end nullCondition()
}//end class
