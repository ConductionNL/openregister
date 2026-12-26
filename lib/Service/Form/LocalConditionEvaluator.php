<?php

/**
 * LocalConditionEvaluator: evaluate a manifest `visibleWhen` condition against local values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * Evaluate the LOCAL mode of the manifest-v2 `$defs.visibleWhen` predicate on the server.
 *
 * Only the local mode is evaluated: `field` dot-paths into the given values.
 * The endpoint, source and workspace modes need a request the server does
 * not make on a run's behalf, so a condition using them does not hold. The
 * evaluation is fail-safe like the client's: anything it cannot read does
 * not hold.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
class LocalConditionEvaluator {

	/**
	 * The operators of `$defs.visibleWhen.op`, in the manifest schema's order.
	 *
	 * @var list<string>
	 */
	public const OPERATORS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'notEmpty', 'in', 'anyOf', 'contains'];

	/**
	 * The modes this evaluator cannot answer locally.
	 *
	 * @var list<string>
	 */
	private const REMOTE_MODES = ['endpoint', 'source', 'workspace', 'appInstalled'];

	/**
	 * Compares the values an operator reads.
	 *
	 * @var ConditionValueChecks
	 */
	private readonly ConditionValueChecks $values;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->values = new ConditionValueChecks();
	}//end __construct()

	/**
	 * Whether the condition holds for the values.
	 *
	 * @param array<string, mixed> $condition The `visibleWhen` condition.
	 * @param array<string, mixed> $values    The values `field` dot-paths into.
	 *
	 * @return bool True when it holds; false when it does not or cannot be read.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function holds(array $condition, array $values): bool {
		if (self::isRemote(condition: $condition) === true) {
			return false;
		}

		if (is_array($condition['all'] ?? null) === true) {
			return $this->allHold(conditions: $condition['all'], values: $values);
		}

		if (is_array($condition['any'] ?? null) === true) {
			return $this->anyHolds(conditions: $condition['any'], values: $values);
		}

		return $this->leafHolds(condition: $condition, values: $values);
	}//end holds()

	/**
	 * Whether a condition names a mode this evaluator cannot answer locally.
	 *
	 * @param array<string, mixed> $condition The `visibleWhen` condition.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	private static function isRemote(array $condition): bool {
		foreach (self::REMOTE_MODES as $mode) {
			if (array_key_exists($mode, $condition) === true) {
				return true;
			}
		}

		return false;
	}//end isRemote()

	/**
	 * Whether a single `field` / `op` / `value` condition holds for the values.
	 *
	 * @param array<string, mixed> $condition The condition.
	 * @param array<string, mixed> $values    The values `field` dot-paths into.
	 *
	 * @return bool True when it holds; false when it does not or cannot be read.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	private function leafHolds(array $condition, array $values): bool {
		$field = $condition['field'] ?? null;
		if (is_string($field) === false || $field === '') {
			return false;
		}

		$operator = (string)($condition['op'] ?? 'eq');
		if (in_array($operator, self::OPERATORS, true) === false) {
			return false;
		}

		return $this->compare(
			operator: $operator,
			actual: $this->read(values: $values, path: $field),
			expected: ($condition['value'] ?? null)
		);
	}//end leafHolds()

	/**
	 * The operators a condition uses that `$defs.visibleWhen.op` does not accept, depth first.
	 *
	 * @param array<string, mixed> $condition The `visibleWhen` condition.
	 *
	 * @return list<string> The unknown operators; empty when every one is accepted.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function unknownOperators(array $condition): array {
		$unknown = self::ownUnknownOperator(condition: $condition);
		foreach (['all', 'any'] as $group) {
			foreach ((array)($condition[$group] ?? []) as $nested) {
				if (is_array($nested) === true) {
					$unknown = array_merge($unknown, $this->unknownOperators(condition: $nested));
				}
			}
		}

		return $unknown;
	}//end unknownOperators()

	/**
	 * The condition's own `op` when it is not accepted, as its text or, when not scalar, its type.
	 *
	 * @param array<string, mixed> $condition The `visibleWhen` condition.
	 *
	 * @return list<string> One unknown operator, or none.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	private static function ownUnknownOperator(array $condition): array {
		if (array_key_exists('op', $condition) === false || in_array($condition['op'], self::OPERATORS, true) === true) {
			return [];
		}

		if (is_scalar($condition['op']) === true) {
			return [(string)$condition['op']];
		}

		return [gettype($condition['op'])];
	}//end ownUnknownOperator()

	/**
	 * Whether every condition holds; an empty list does not.
	 *
	 * @param array<int|string, mixed> $conditions The conditions.
	 * @param array<string, mixed>     $values     The values.
	 *
	 * @return bool True when all hold.
	 */
	private function allHold(array $conditions, array $values): bool {
		if ($conditions === []) {
			return false;
		}

		foreach ($conditions as $nested) {
			if (is_array($nested) === false || $this->holds(condition: $nested, values: $values) === false) {
				return false;
			}
		}

		return true;
	}//end allHold()

	/**
	 * Whether at least one condition holds.
	 *
	 * @param array<int|string, mixed> $conditions The conditions.
	 * @param array<string, mixed>     $values     The values.
	 *
	 * @return bool True when one holds.
	 */
	private function anyHolds(array $conditions, array $values): bool {
		foreach ($conditions as $nested) {
			if (is_array($nested) === true && $this->holds(condition: $nested, values: $values) === true) {
				return true;
			}
		}

		return false;
	}//end anyHolds()

	/**
	 * Read a dot-path from the values.
	 *
	 * @param array<string, mixed> $values The values.
	 * @param string               $path   The dot-path.
	 *
	 * @return mixed The value, or null when a segment is missing.
	 */
	private function read(array $values, string $path): mixed {
		$current = $values;
		foreach (explode('.', $path) as $segment) {
			if (is_array($current) === false || array_key_exists($segment, $current) === false) {
				return null;
			}

			$current = $current[$segment];
		}

		return $current;
	}//end read()

	/**
	 * Apply one operator.
	 *
	 * @param string $operator An accepted operator.
	 * @param mixed  $actual   The value read.
	 * @param mixed  $expected The condition's `value`.
	 *
	 * @return bool Whether it holds.
	 */
	private function compare(string $operator, mixed $actual, mixed $expected): bool {
		return match ($operator) {
			'eq' => $this->values->same(left: $actual, right: $expected),
			'neq' => $this->values->same(left: $actual, right: $expected) === false,
			'gt', 'gte', 'lt', 'lte' => $this->ordered(operator: $operator, actual: $actual, expected: $expected),
			'empty' => $this->values->isEmpty(value: $actual),
			'notEmpty' => $this->values->isEmpty(value: $actual) === false,
			'in' => $this->values->inList(actual: $actual, expected: $expected),
			'anyOf' => $this->values->anyOf(actual: $actual, expected: $expected),
			default => $this->values->contains(actual: $actual, expected: $expected),
		};
	}//end compare()

	/**
	 * An ordering comparison; both sides must be numeric.
	 *
	 * @param string $operator gt, gte, lt or lte.
	 * @param mixed  $actual   The value read.
	 * @param mixed  $expected The bound.
	 *
	 * @return bool Whether it holds; false when either side is not a number.
	 */
	private function ordered(string $operator, mixed $actual, mixed $expected): bool {
		if (is_numeric($actual) === false || is_numeric($expected) === false) {
			return false;
		}

		$left  = (float)$actual;
		$right = (float)$expected;

		return match ($operator) {
			'gt' => $left > $right,
			'gte' => $left >= $right,
			'lt' => $left < $right,
			default => $left <= $right,
		};
	}//end ordered()
}//end class
