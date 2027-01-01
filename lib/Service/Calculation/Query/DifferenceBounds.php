<?php

/**
 * OpenRegister DifferenceBounds
 *
 * Moves a whole-unit date difference compared with a number onto a range of the stored date.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Query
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

namespace OCA\OpenRegister\Service\Calculation\Query;

/**
 * `units(to - from) op k` as a condition on the stored date, matching the
 * evaluator's rounding: dateDiff truncates toward zero, diffDays rounds down.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class DifferenceBounds
{
	private const FLIPPED = ['<' => '>', '<=' => '>=', '>' => '<', '>=' => '<='];

	/**
	 * The condition on the stored date for a difference compared with a number.
	 *
	 * @param DateDifference  $difference The difference.
	 * @param ValueComparison $comparison The operator and the number.
	 *
	 * @return TemporalPredicate
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function condition(DateDifference $difference, ValueComparison $comparison): TemporalPredicate
	{
		$value = $comparison->value;

		return match ($comparison->operator) {
			'=' => $this->exactly(difference: $difference, value: $value),
			'>' => $this->condition(difference: $difference, comparison: new ValueComparison(operator: '>=', value: $value + 1)),
			'<' => $this->condition(difference: $difference, comparison: new ValueComparison(operator: '<=', value: $value - 1)),
			'>=' => $this->onStoredDate(difference: $difference, bound: $this->lowerBound(difference: $difference, value: $value)),
			default => $this->onStoredDate(difference: $difference, bound: $this->upperBound(difference: $difference, value: $value)),
		};
	}//end condition()

	/**
	 * Both bounds of a difference equal to a number.
	 *
	 * @param DateDifference $difference The difference.
	 * @param int            $value      The number.
	 *
	 * @return TemporalPredicate
	 */
	private function exactly(DateDifference $difference, int $value): TemporalPredicate
	{
		return new TemporalPredicate(
			kind: 'all',
			parts: [
				'children' => [
					$this->condition(difference: $difference, comparison: new ValueComparison(operator: '>=', value: $value)),
					$this->condition(difference: $difference, comparison: new ValueComparison(operator: '<=', value: $value)),
				],
			]
		);
	}//end exactly()

	/**
	 * The condition on the difference in seconds for "units >= value".
	 *
	 * @param DateDifference $difference The difference.
	 * @param int            $value      The number.
	 *
	 * @return array{string, int} Operator and seconds.
	 */
	private function lowerBound(DateDifference $difference, int $value): array
	{
		$seconds = $difference->unit->seconds;
		if ($difference->unit->truncates === true && $value <= 0) {
			return ['>', ($value - 1) * $seconds];
		}

		return ['>=', $value * $seconds];
	}//end lowerBound()

	/**
	 * The condition on the difference in seconds for "units <= value".
	 *
	 * @param DateDifference $difference The difference.
	 * @param int            $value      The number.
	 *
	 * @return array{string, int} Operator and seconds.
	 */
	private function upperBound(DateDifference $difference, int $value): array
	{
		$seconds = $difference->unit->seconds;
		if ($difference->unit->truncates === true && $value < 0) {
			return ['<=', $value * $seconds];
		}

		return ['<', ($value + 1) * $seconds];
	}//end upperBound()

	/**
	 * Move a condition on the difference in seconds onto the stored date.
	 *
	 * @param DateDifference     $difference The difference.
	 * @param array{string, int} $bound      Operator and seconds.
	 *
	 * @return TemporalPredicate
	 */
	private function onStoredDate(DateDifference $difference, array $bound): TemporalPredicate
	{
		[$operator, $seconds] = $this->storedSide(difference: $difference, bound: $bound);
		$moment = $difference->anchor->modify(sprintf('%+d seconds', $seconds));

		return new TemporalPredicate(
			kind: 'compare',
			parts: ['properties' => $difference->properties, 'operator' => $operator, 'value' => $moment]
		);
	}//end onStoredDate()

	/**
	 * A bound on to - from as a bound on the stored side: reversed when the stored date is from.
	 *
	 * @param DateDifference     $difference The difference.
	 * @param array{string, int} $bound      Operator and seconds on to - from.
	 *
	 * @return array{string, int} Operator and seconds from the anchor.
	 */
	private function storedSide(DateDifference $difference, array $bound): array
	{
		if ($difference->columnIsFrom === true) {
			return [self::FLIPPED[$bound[0]], -$bound[1]];
		}

		return $bound;
	}//end storedSide()
}//end class
