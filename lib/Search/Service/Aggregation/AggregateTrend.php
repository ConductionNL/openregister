<?php

/**
 * AggregateTrend — the change between two figures of a report.
 *
 * The difference and percentage change between two periods, and a time
 * series with each bucket's previous figure and its change. Pure: no
 * state, no reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Aggregation;

use OCA\OpenRegister\Support\NumericValue;

/**
 * Period-over-period and bucket-over-bucket change.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */
final class AggregateTrend {

	/**
	 * The change from an earlier figure to a later one: the difference, and
	 * the percentage of the earlier figure rounded to two decimals (null
	 * when the earlier figure is zero or either is missing).
	 *
	 * @param mixed $current  The later figure.
	 * @param mixed $previous The earlier figure.
	 *
	 * @return array{absolute: int|float|null, percentage: float|null}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public function change(mixed $current, mixed $previous): array {
		if (is_numeric($current) === false || is_numeric($previous) === false) {
			return ['absolute' => null, 'percentage' => null];
		}

		$earlier    = NumericValue::of(value: $previous);
		$absolute   = NumericValue::subtract(left: NumericValue::of(value: $current), right: $earlier);
		$percentage = null;
		if ((float) $earlier !== 0.0) {
			$percentage = round(((float) $absolute / (float) $earlier) * 100.0, 2);
		}

		return ['absolute' => $absolute, 'percentage' => $percentage];
	}//end change()

	/**
	 * A time series with each row's previous figure and its percentage
	 * change: `previousCount` and `change` for a count series. The first row
	 * has no previous bucket, so both are null.
	 *
	 * @param array<int, array<string, mixed>> $rows   The series rows, in time order.
	 * @param string                           $column The metric column.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public function withTrend(array $rows, string $column): array {
		$previousKey = 'previous' . ucfirst($column);
		$previous = null;
		foreach ($rows as $index => $row) {
			$current = ($row[$column] ?? null);
			$rows[$index][$previousKey] = $previous;
			$rows[$index]['change'] = null;
			if ($index > 0) {
				$rows[$index]['change'] = $this->change(current: $current, previous: $previous)['percentage'];
			}

			$previous = $current;
		}

		return $rows;
	}//end withTrend()
}//end class
