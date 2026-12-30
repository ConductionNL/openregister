<?php

/**
 * OpenRegister ReportConditionParameters
 *
 * The `$<name>` operands of a report condition: template parameters, bound as typed values.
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
 * Parses, lists and binds the `$<name>` operands of a condition.
 *
 * A condition such as `@self.quality.score >= $goodThreshold` compares against a
 * template parameter. The value is put into the parsed tree as a literal operand,
 * never into the condition's text, so a value cannot change what the condition says.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class ReportConditionParameters {
	/**
	 * A `$<name>` operand, unbound until bind() gives it a value.
	 *
	 * @param string $name The parameter's name, without the `$`.
	 *
	 * @return array{parameter: string}
	 *
	 * @throws InvalidArgumentException When the name is empty or holds a dot.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function operand(string $name): array {
		if ($name === '' || str_contains($name, '.') === true) {
			throw new InvalidArgumentException('The condition has `$'.$name.'`, which is not a parameter name');
		}

		return ['parameter' => $name];
	}//end operand()

	/**
	 * The parameter names among a condition's tokens, each once, in order.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The condition's tokens.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function names(array $tokens): array {
		$names = [];
		foreach ($tokens as $token) {
			if ($token[0] === 'name' && str_starts_with($token[1], '$') === true) {
				$names[substr($token[1], 1)] = true;
			}
		}

		return array_keys($names);
	}//end names()

	/**
	 * Refuse a parameter the condition reads but that has no value.
	 *
	 * @param array<int, string>   $names  The parameters the condition reads.
	 * @param array<string, mixed> $values The typed values by name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When one has no value.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function assertGiven(array $names, array $values): void {
		foreach ($names as $name) {
			if (array_key_exists($name, $values) === false) {
				throw new InvalidArgumentException('The condition reads `$'.$name.'`, which the template does not declare or gives no value');
			}
		}
	}//end assertGiven()

	/**
	 * A parsed tree with every parameter operand replaced by its value.
	 *
	 * @param array<string, mixed> $node   The node.
	 * @param array<string, mixed> $values The typed values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function bind(array $node, array $values): array {
		foreach (['left', 'right'] as $side) {
			$operand = ($node[$side] ?? null);
			if (is_array($operand) === false) {
				continue;
			}

			$node[$side] = $this->bound(operand: $operand, values: $values);
		}

		return $node;
	}//end bind()

	/**
	 * One side of a node: a parameter as its value, else the subtree bound.
	 *
	 * @param array<string, mixed> $operand The side.
	 * @param array<string, mixed> $values  The typed values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function bound(array $operand, array $values): array {
		if (array_key_exists('parameter', $operand) === true) {
			return ['value' => $values[$operand['parameter']]];
		}

		return $this->bind(node: $operand, values: $values);
	}//end bound()
}//end class
