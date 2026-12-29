<?php

/**
 * OpenRegister ReportValueAggregate
 *
 * COUNT, SUM, AVG, MIN and MAX over per-object values the aggregation runner cannot read.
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
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * An aggregate over values read per object.
 *
 * The aggregation runner sums and averages columns in the database. A field that
 * names a key inside a metadata column, such as `@self.quality.score`, is not a
 * column, so its aggregate is taken here over the values the row reader gives.
 * An object without a numeric value is not counted, as the runner skips a null.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class ReportValueAggregate {
	/**
	 * The aggregates taken per object.
	 *
	 * @var array<int, string>
	 */
	public const METRICS = ['count', 'sum', 'avg', 'min', 'max'];

	/**
	 * Whether a call of an aggregate on a field is answered per object.
	 *
	 * @param string      $metric The aggregate.
	 * @param string|null $field  The field it reads.
	 *
	 * @return bool True for a field `@self.<column>.<key>`.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function appliesTo(string $metric, ?string $field): bool {
		if ($field === null || in_array($metric, self::METRICS, true) === false) {
			return false;
		}

		return str_starts_with($field, '@self.') === true && str_contains(substr($field, 6), '.') === true;
	}//end appliesTo()

	/**
	 * The aggregate of the values.
	 *
	 * @param string            $metric The aggregate: count, sum, avg, min or max.
	 * @param array<int, float> $values The values, one per object that has one.
	 *
	 * @return float|null Null for an average, minimum or maximum of no values.
	 *
	 * @throws InvalidArgumentException For another aggregate.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function of(string $metric, array $values): ?float {
		if ($metric === 'count' || $metric === 'sum') {
			return $this->total(metric: $metric, values: $values);
		}

		if (in_array($metric, ['avg', 'min', 'max'], true) === false) {
			throw new InvalidArgumentException(strtoupper($metric).' cannot be taken per object');
		}

		if ($values === []) {
			return null;
		}

		return match ($metric) {
			'avg' => (array_sum($values) / (float)count($values)),
			'min' => (float)min($values),
			default => (float)max($values),
		};
	}//end of()

	/**
	 * The count or the sum, zero for no values.
	 *
	 * @param string            $metric count or sum.
	 * @param array<int, float> $values The values.
	 *
	 * @return float
	 */
	private function total(string $metric, array $values): float {
		if ($metric === 'count') {
			return (float)count($values);
		}

		return (float)array_sum($values);
	}//end total()
}//end class
