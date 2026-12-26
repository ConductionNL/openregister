<?php

/**
 * Run constants: values a run computes once and every step reads as an item field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A flow that reads a settings mapping or a lookup table once and then fans
 * hundreds of records out used to copy that value onto every item, so every
 * item list, step row and sub-flow seed held it again. A step declares the
 * fields it produces that belong to the run (`runConstants`, beside `type`);
 * the engine keeps them once in the run's token, lays them under every item a
 * step receives and takes them off every item it returns.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use UnexpectedValueException;

/**
 * Lays a run's constants under the items a step receives and lifts them off what it returns.
 *
 * An item's own field of the same name wins over a constant, so a step that
 * writes a different value under that name keeps it on its item.
 *
 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
 */
final class FlowRunConstants {

	/**
	 * The token key the constants live under, and the step key that declares them.
	 */
	public const KEY = 'runConstants';

	/**
	 * The run's constants, by field name.
	 *
	 * @param array $context The run context.
	 *
	 * @return array<string, mixed> The constants; empty when the run has none.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function of(array $context): array {
		$token = ($context[FlowToken::CONTEXT_KEY] ?? null);
		if ($token instanceof FlowToken === true) {
			return (array)$token->get(key: self::KEY, default: []);
		}

		return (array)(((array)$token)[self::KEY] ?? []);
	}//end of()

	/**
	 * The items as a step sees them: each record with the constants it lacks.
	 *
	 * @param array                $items     The items.
	 * @param array<string, mixed> $constants The run's constants.
	 *
	 * @return array The items.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function view(array $items, array $constants): array {
		if ($constants === []) {
			return $items;
		}

		foreach ($items as $index => $item) {
			$items[$index][FlowItems::JSON] = ((array)($item[FlowItems::JSON] ?? []) + $constants);
		}

		return $items;
	}//end view()

	/**
	 * The items without the fields that hold exactly a constant's value.
	 *
	 * @param array                $items     The items.
	 * @param array<string, mixed> $constants The run's constants.
	 *
	 * @return array The items.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function strip(array $items, array $constants): array {
		if ($constants === []) {
			return $items;
		}

		foreach ($items as $index => $item) {
			$items[$index][FlowItems::JSON] = $this->without(json: (array)($item[FlowItems::JSON] ?? []), constants: $constants);
		}

		return $items;
	}//end strip()

	/**
	 * Keep the fields a step declares as constants in the token, and return the items without the constants.
	 *
	 * A declared field is taken from the first item that carries it. Without
	 * a token to keep it in, the field stays on the items.
	 *
	 * @param array $step    The step, its `runConstants` beside `type`.
	 * @param array $carried The items the step returned (`items`) and the run context (`context`).
	 *
	 * @return array The items.
	 *
	 * @throws UnexpectedValueException When `runConstants` is not a list of field names.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function settle(array $step, array $carried): array {
		$items = (array)$carried['items'];
		$token = ($carried['context'][FlowToken::CONTEXT_KEY] ?? null);
		$declared = $this->declared(step: $step);
		if ($declared !== [] && $token instanceof FlowToken === true) {
			$token->set(key: self::KEY, value: $this->lifted(declared: $declared, items: $items) + $this->of(context: $carried['context']));
		}

		return $this->strip(items: $items, constants: $this->of(context: $carried['context']));
	}//end settle()

	/**
	 * The field names a step declares as run constants.
	 *
	 * @param array $step The step.
	 *
	 * @return array<int, string> The names.
	 *
	 * @throws UnexpectedValueException When `runConstants` is not a list of field names.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function declared(array $step): array {
		$declared = ($step[self::KEY] ?? []);
		if ($this->isNameList(value: $declared) === false) {
			throw new UnexpectedValueException('"runConstants" must be a list of field names.');
		}

		return $declared;
	}//end declared()

	/**
	 * Why a step's `runConstants` cannot be read, or null when it can.
	 *
	 * @param array $step The step.
	 *
	 * @return string|null The problem.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function problemWith(array $step): ?string {
		if (array_key_exists(self::KEY, $step) === false || $this->isNameList(value: $step[self::KEY]) === true) {
			return null;
		}

		return '"runConstants" must be a list of field names';
	}//end problemWith()

	/**
	 * Whether a value is a list of non-empty field names.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a list of non-empty strings.
	 */
	private function isNameList(mixed $value): bool {
		if (is_array($value) === false || array_is_list($value) === false) {
			return false;
		}

		$invalid = array_filter($value, static fn (mixed $name): bool => is_string($name) === false || trim($name) === '');

		return $invalid === [];
	}//end isNameList()

	/**
	 * The declared fields' values, each from the first item that carries it.
	 *
	 * @param array<int, string> $declared The declared field names.
	 * @param array              $items    The items the step returned.
	 *
	 * @return array<string, mixed> The values found.
	 */
	private function lifted(array $declared, array $items): array {
		$found = [];
		foreach ($items as $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$found += array_intersect_key($json, array_flip($declared));
		}

		return $found;
	}//end lifted()

	/**
	 * A record without the fields that hold exactly a constant's value.
	 *
	 * @param array                $json      The record.
	 * @param array<string, mixed> $constants The constants.
	 *
	 * @return array The record.
	 */
	private function without(array $json, array $constants): array {
		foreach ($constants as $name => $value) {
			if (array_key_exists($name, $json) === true && $json[$name] === $value) {
				unset($json[$name]);
			}
		}

		return $json;
	}//end without()
}//end class
