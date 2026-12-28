<?php

/**
 * The `pick` operator of the calculation engine.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * Reads one item out of a list of objects by the value of one of its keys,
 * such as a case's answered property by its name:
 * `{pick: {from: {prop: properties}, where: name, equals: geraamdeWaarde, take: value}}`.
 *
 * Used by CalculationEvaluator, which supplies evaluateNode() and normaliseForCompare().
 */
trait ListPicking {

	/**
	 * The keys a `pick` operand may carry.
	 */
	private const PICK_KEYS = ['from', 'where', 'equals', 'take'];

	/**
	 * Pick({from, where, equals, take?}): the first item of `from` whose `where`
	 * key equals `equals` (the equality of `eq`), or that item's `take` key.
	 *
	 * @param array<string, mixed> $object The object's stored data.
	 * @param mixed                $args   The `pick` operand.
	 *
	 * @return mixed The item or its `take` value; null when `from` is null or nothing matches.
	 *
	 * @throws EvaluationException When the operand is malformed or `from` is not a list.
	 *
	 * @spec openspec/changes/calculation-pick-operator/specs/computed-fields/spec.md#requirement-an-item-is-picked-out-of-a-list-by-one-of-its-keys-req-pick-01
	 */
	private function pick(array $object, mixed $args): mixed {
		$this->requirePickShape(args: $args);

		$list = $this->pickList(object: $object, from: $args['from']);
		if ($list === null) {
			return null;
		}

		$wanted = $this->normaliseForCompare(v: $this->evaluateNode(object: $object, expression: $args['equals']));
		foreach ($list as $item) {
			if ($this->pickMatches(item: $item, wanted: ['where' => $args['where'], 'value' => $wanted]) === true) {
				return $this->pickedValue(item: $item, take: ($args['take'] ?? null));
			}
		}

		return null;
	}//end pick()

	/**
	 * The list `from` resolves to.
	 *
	 * @param array<string, mixed> $object The object's stored data.
	 * @param mixed                $from   The `from` expression.
	 *
	 * @return array<int, mixed>|null The list, or null when `from` resolves to null.
	 *
	 * @throws EvaluationException When `from` resolves to anything but a list or null.
	 */
	private function pickList(array $object, mixed $from): ?array {
		$list = $this->evaluateNode(object: $object, expression: $from);
		if ($list === null) {
			return null;
		}

		if (is_array($list) === false || array_is_list($list) === false) {
			throw new EvaluationException('pick: "from" must resolve to a list.');
		}

		return $list;
	}//end pickList()

	/**
	 * Whether an item of the list carries `where` with the wanted value.
	 *
	 * @param mixed                              $item   The item.
	 * @param array{where: string, value: mixed} $wanted The key to compare and the normalised value of `equals`.
	 *
	 * @return bool True when the item matches.
	 */
	private function pickMatches(mixed $item, array $wanted): bool {
		if (is_array($item) === false || array_key_exists($wanted['where'], $item) === false) {
			return false;
		}

		// Loose on purpose, like the evaluator's own `eq`: 1 and "1" are the same answer.
		return ($this->normaliseForCompare(v: $item[$wanted['where']]) == $wanted['value']);
	}//end pickMatches()

	/**
	 * Refuse a `pick` operand that is not `{from, where, equals, take?}` with
	 * `where` and `take` as non-empty key names.
	 *
	 * @param mixed $args The `pick` operand.
	 *
	 * @return void
	 *
	 * @throws EvaluationException When the shape is wrong.
	 */
	private function requirePickShape(mixed $args): void {
		if (is_array($args) === false || array_is_list($args) === true) {
			throw new EvaluationException('pick requires an object {from, where, equals, take?}.');
		}

		$this->requirePickKeys(args: $args);
		$this->requirePickKeyNames(args: $args);
	}//end requirePickShape()

	/**
	 * Refuse a `pick` operand with an unknown key, or without `from` and `equals`.
	 *
	 * @param array<string, mixed> $args The `pick` operand.
	 *
	 * @return void
	 *
	 * @throws EvaluationException When a key is unknown or missing.
	 */
	private function requirePickKeys(array $args): void {
		$unknown = array_diff(array_keys($args), self::PICK_KEYS);
		if ($unknown !== []) {
			throw new EvaluationException(sprintf('pick: unknown key "%s".', (string)reset($unknown)));
		}

		if (array_key_exists('from', $args) === false || array_key_exists('equals', $args) === false) {
			throw new EvaluationException('pick requires "from" and "equals".');
		}
	}//end requirePickKeys()

	/**
	 * Refuse a `pick` operand whose `where` (required) or `take` (when given) is not a non-empty key name.
	 *
	 * @param array<string, mixed> $args The `pick` operand.
	 *
	 * @return void
	 *
	 * @throws EvaluationException When a key name is wrong.
	 */
	private function requirePickKeyNames(array $args): void {
		$this->requirePickKeyName(key: 'where', value: ($args['where'] ?? null));
		if (array_key_exists('take', $args) === true) {
			$this->requirePickKeyName(key: 'take', value: $args['take']);
		}
	}//end requirePickKeyNames()

	/**
	 * Refuse a key name that is not a non-empty string.
	 *
	 * @param string $key   The operand key, `where` or `take`.
	 * @param mixed  $value Its value.
	 *
	 * @return void
	 *
	 * @throws EvaluationException When the value is not a non-empty string.
	 */
	private function requirePickKeyName(string $key, mixed $value): void {
		if (is_string($value) === false || $value === '') {
			throw new EvaluationException(sprintf('pick: "%s" must be a non-empty key name.', $key));
		}
	}//end requirePickKeyName()

	/**
	 * The picked item, or its `take` key when one is named.
	 *
	 * @param array<mixed, mixed> $item The matching item.
	 * @param string|null         $take The key to read, or null for the whole item.
	 *
	 * @return mixed
	 */
	private function pickedValue(array $item, ?string $take): mixed {
		if ($take === null) {
			return $item;
		}

		return ($item[$take] ?? null);
	}//end pickedValue()
}//end trait
