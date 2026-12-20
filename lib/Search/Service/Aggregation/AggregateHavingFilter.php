<?php

/**
 * AggregateHavingFilter
 *
 * Keeps the report rows every parsed `having` condition holds for.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Aggregation;

/**
 * The `having` filter of an aggregate report: a null or non-numeric figure holds for none.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */
final class AggregateHavingFilter {

	/**
	 * Per `having` operator, the outcomes of `figure <=> operand` it holds for.
	 *
	 * @var array<string, list<int>>
	 */
	private const HOLDING_ORDERS = [
		'eq' => [0],
		'ne' => [-1, 1],
		'gt' => [1],
		'gte' => [0, 1],
		'lt' => [-1],
		'lte' => [-1, 0],
	];

	/**
	 * The rows every `having` condition holds for, in order.
	 *
	 * @param array<int, array<string, mixed>>    $rows   The rows.
	 * @param array<string, array<string, float>> $having The parsed conditions.
	 *
	 * @return array<int, array<string, mixed>> The kept rows, in order.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public function keep(array $rows, array $having): array {
		if ($having === []) {
			return $rows;
		}

		$kept = [];
		foreach ($rows as $row) {
			if ($this->holds(row: $row, having: $having) === true) {
				$kept[] = $row;
			}
		}

		return $kept;
	}//end keep()

	/**
	 * Whether every condition holds for one row.
	 *
	 * @param array<string, mixed>                $row    The row.
	 * @param array<string, array<string, float>> $having The conditions.
	 *
	 * @return bool
	 */
	private function holds(array $row, array $having): bool {
		foreach ($having as $column => $conditions) {
			$figure = ($row[$column] ?? null);
			if (is_numeric($figure) === false) {
				return false;
			}

			if ($this->figureHolds(figure: (float)$figure, conditions: $conditions) === false) {
				return false;
			}
		}

		return true;
	}//end holds()

	/**
	 * Whether every operator/operand condition holds for one figure.
	 *
	 * @param float                $figure     The row's figure.
	 * @param array<string, float> $conditions Operator => operand.
	 *
	 * @return bool
	 */
	private function figureHolds(float $figure, array $conditions): bool {
		foreach ($conditions as $operator => $operand) {
			$orders = (self::HOLDING_ORDERS[$operator] ?? self::HOLDING_ORDERS['lte']);
			if (in_array(($figure <=> $operand), $orders, true) === false) {
				return false;
			}
		}

		return true;
	}//end figureHolds()
}//end class
