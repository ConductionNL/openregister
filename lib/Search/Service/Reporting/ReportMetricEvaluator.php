<?php

/**
 * The evaluation of a parsed calculated-metric expression: numbers, operators
 * and aggregation nodes, each aggregation answered by the caller's callback.
 *
 * A division by zero, or an aggregation without a value, makes the whole
 * value null rather than an error.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Walks a parsed expression tree of ReportMetricExpression.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricEvaluator {
	/**
	 * The value of a node.
	 *
	 * @param array<string, mixed> $node      The node.
	 * @param callable             $aggregate The aggregation callback.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function value(array $node, callable $aggregate): ?float {
		if (array_key_exists('number', $node) === true) {
			return (float)$node['number'];
		}

		if (array_key_exists('metric', $node) === true) {
			return self::aggregated(node: $node, aggregate: $aggregate);
		}

		return $this->combined(node: $node, aggregate: $aggregate);
	}//end value()

	/**
	 * The value of an aggregation node, as the aggregator answers it.
	 *
	 * @param array<string, mixed> $node      The aggregation node.
	 * @param callable             $aggregate The aggregation callback.
	 *
	 * @return float|null The value, or null when the aggregation has none.
	 */
	private static function aggregated(array $node, callable $aggregate): ?float {
		$result = $aggregate($node['metric'], $node['field'], $node['filter'], ($node['dates'] ?? []), ($node['rank'] ?? null));
		if ($result === null) {
			return null;
		}

		return (float)$result;
	}//end aggregated()

	/**
	 * The value of an operator node over its two operands.
	 *
	 * @param array<string, mixed> $node      The operator node.
	 * @param callable             $aggregate The aggregation callback.
	 *
	 * @return float|null The value, or null when an operand has none or it divides by zero.
	 */
	private function combined(array $node, callable $aggregate): ?float {
		$left = $this->value(node: $node['left'], aggregate: $aggregate);
		$right = $this->value(node: $node['right'], aggregate: $aggregate);
		if ($left === null || $right === null) {
			return null;
		}

		return match ($node['op']) {
			'+' => $left + $right,
			'-' => $left - $right,
			'*' => $left * $right,
			default => self::divide(left: $left, right: $right),
		};
	}//end combined()

	/**
	 * Divide, null for a division by zero.
	 *
	 * @param float $left  The dividend.
	 * @param float $right The divisor.
	 *
	 * @return float|null
	 */
	private static function divide(float $left, float $right): ?float {
		if ($right === 0.0) {
			return null;
		}

		return $left / $right;
	}//end divide()
}//end class
