<?php

/**
 * OpenRegister FilterPlacement.
 *
 * Places the parts of a SPARQL filter onto the patterns that bind them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * Each `&&` part of a filter over a join moves onto the first BGP operand that binds all its
 * variables. A part with EXISTS, or without variables, stays where it is, and so does a filter
 * over anything but a join, so optional bindings are never assumed.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */
final class FilterPlacement {

	/**
	 * A filter over a join: each `&&` part moves onto the first BGP of the join that binds all its variables.
	 *
	 * @param array<string,mixed> $node The filter node.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
	 */
	public function place(array $node): array {
		if ($node['pattern']['op'] !== 'join') {
			return $node;
		}

		$kept = $this->unplaced(join: $node['pattern'], expression: $node['expr']);
		if ($kept === []) {
			return $node['pattern'];
		}

		$node['expr'] = self::conjunctionOf(parts: $kept);
		return $node;
	}//end place()

	/**
	 * Place each `&&` part of an expression on the join where it can go; the rest is returned.
	 *
	 * @param array<string,mixed> $join       The join, changed in place.
	 * @param array<string,mixed> $expression The filter expression.
	 *
	 * @return list<array<string,mixed>> The parts that stay on the filter.
	 */
	private function unplaced(array &$join, array $expression): array {
		$kept = [];
		foreach (self::conjuncts(expression: $expression) as $part) {
			if ($this->placed(join: $join, part: $part) === false) {
				$kept[] = $part;
			}
		}

		return $kept;
	}//end unplaced()

	/**
	 * Place a filter part on the join when it may move and a BGP binds it.
	 *
	 * @param array<string,mixed> $join The join, changed in place.
	 * @param array<string,mixed> $part The filter part.
	 *
	 * @return bool Whether it was placed.
	 */
	private function placed(array &$join, array $part): bool {
		return (self::placeable(expression: $part) === true && $this->pushInto(join: $join, part: $part) === true);
	}//end placed()

	/**
	 * Filter parts joined back into one `&&` expression.
	 *
	 * @param list<array<string,mixed>> $parts At least one part.
	 *
	 * @return array<string,mixed>
	 */
	private static function conjunctionOf(array $parts): array {
		$expression = $parts[0];
		foreach (array_slice($parts, 1) as $part) {
			$expression = ['op' => '&&', 'args' => [$expression, $part]];
		}

		return $expression;
	}//end conjunctionOf()

	/**
	 * Wrap the first BGP operand of the join that binds every variable of the part in a filter.
	 *
	 * @param array<string,mixed> $join The join, changed in place.
	 * @param array<string,mixed> $part The filter part.
	 *
	 * @return bool Whether it was placed.
	 */
	private function pushInto(array &$join, array $part): bool {
		$needed = self::variables(value: $part);
		foreach ($join['args'] as $index => $operand) {
			$bgp = $operand;
			if ($operand['op'] === 'filter') {
				$bgp = $operand['pattern'];
			}

			if ($bgp['op'] === 'bgp' && array_diff($needed, self::variables(value: $bgp['triples'])) === []) {
				$join['args'][$index] = ['op' => 'filter', 'expr' => $part, 'pattern' => $operand];
				return true;
			}
		}

		return false;
	}//end pushInto()

	/**
	 * The `&&` parts of an expression.
	 *
	 * @param array<string,mixed> $expression The expression.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function conjuncts(array $expression): array {
		if (($expression['op'] ?? '') !== '&&') {
			return [$expression];
		}

		return array_merge(self::conjuncts(expression: $expression['args'][0]), self::conjuncts(expression: $expression['args'][1]));
	}//end conjuncts()

	/**
	 * Whether a filter part may move: it names a variable and holds no EXISTS (whose meaning depends on its place).
	 *
	 * @param array<string,mixed> $expression The filter part.
	 *
	 * @return bool
	 */
	private static function placeable(array $expression): bool {
		$encoded = json_encode($expression);

		if (self::variables(value: $expression) === []) {
			return false;
		}

		return (str_contains((string) $encoded, '"exists"') === false && str_contains((string) $encoded, '"notexists"') === false);
	}//end placeable()

	/**
	 * Every variable name under a value.
	 *
	 * @param mixed $value An expression, a triple list or any nested array.
	 *
	 * @return list<string>
	 */
	private static function variables(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		if (($value['type'] ?? '') === 'var') {
			return [$value['value']];
		}

		$names = [];
		foreach ($value as $child) {
			$names = array_merge($names, self::variables(value: $child));
		}

		return array_values(array_unique($names));
	}//end variables()
}//end class
