<?php

/**
 * OrderingOperator - the ordering operators gt, gte, lt and lte over two numbers
 *
 * One home for the comparison that `requiredWhen` (RequiredWhenDeclaration) and
 * `visibleWhen` (ConditionOperatorComparer) both apply once their sides are numbers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Applies an ordering operator to a pair of numbers.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class OrderingOperator {

	/**
	 * Whether an ordering operator holds between two numbers.
	 *
	 * @param string                    $operator The ordering operator: gt, gte or lt; anything else is lte.
	 * @param array{0: float, 1: float} $pair     The left side and the right side.
	 *
	 * @return bool Whether the ordering holds.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public static function holds(string $operator, array $pair): bool {
		[$left, $right] = $pair;
		return match ($operator) {
			'gt' => $left > $right,
			'gte' => $left >= $right,
			'lt' => $left < $right,
			default => $left <= $right,
		};
	}//end holds()
}//end class
