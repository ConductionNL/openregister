<?php

/**
 * Reads the condition a step may carry, beside its `onError`.
 *
 * {@see FlowStepCondition} holds one step's split; this reads and checks the
 * step's `condition` and `conditionMode` keys, both for the run (fromStep)
 * and for the save-time preflight (problemWith).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use UnexpectedValueException;

/**
 * Reads and checks a step's condition declaration.
 */
final class FlowStepConditionReader {

	/**
	 * The step's condition, or null when the step declares none.
	 *
	 * A step that is not well-formed is refused at save time by the preflight
	 * ({@see self::problemWith()}); one that reaches a run anyway fails the step
	 * loudly rather than running the node on every item.
	 *
	 * @param array $step The step.
	 *
	 * @return FlowStepCondition|null The condition, or null for an ungated step.
	 *
	 * @throws \UnexpectedValueException When the step's condition is malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
	 */
	public function fromStep(array $step): ?FlowStepCondition {
		if ($this->declares(step: $step) === false) {
			return null;
		}

		$problem = $this->problemWith(step: $step);
		if ($problem !== null) {
			throw new UnexpectedValueException($problem);
		}

		return new FlowStepCondition(logic: $step[FlowStepCondition::CONDITION], mode: (string)$step[FlowStepCondition::MODE]);
	}//end fromStep()

	/**
	 * Whether the step declares a condition or a mode at all.
	 *
	 * @param array $step The step.
	 *
	 * @return boolean True when either key is present and not null.
	 */
	private function declares(array $step): bool {
		return (($step[FlowStepCondition::CONDITION] ?? null) !== null || ($step[FlowStepCondition::MODE] ?? null) !== null);
	}//end declares()

	/**
	 * What is wrong with the step's condition, or null when nothing is.
	 *
	 * @param array $step The step.
	 *
	 * @return string|null The problem in plain words, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
	 */
	public function problemWith(array $step): ?string {
		if ($this->declares(step: $step) === false) {
			return null;
		}

		$logic = ($step[FlowStepCondition::CONDITION] ?? null);
		$mode  = ($step[FlowStepCondition::MODE] ?? null);

		return ($this->declarationProblem(logic: $logic, mode: $mode) ?? $this->expressionProblem(logic: $logic));
	}//end problemWith()

	/**
	 * What is wrong with a declared condition's presence and mode, or null when nothing is.
	 *
	 * @param mixed $logic The step's condition.
	 * @param mixed $mode  The step's conditionMode.
	 *
	 * @return string|null The problem in plain words, or null.
	 */
	private function declarationProblem(mixed $logic, mixed $mode): ?string {
		if ($logic === null || $logic === []) {
			return 'conditionMode is set but the step has no condition.';
		}

		if ($this->isKnownMode(mode: $mode) === false) {
			return 'A step condition needs conditionMode "skip" (the item passes through) or "drop" (the item is removed).';
		}

		return null;
	}//end declarationProblem()

	/**
	 * Whether a conditionMode is one of the modes a condition can have.
	 *
	 * @param mixed $mode The step's conditionMode.
	 *
	 * @return boolean True for "skip" or "drop".
	 */
	private function isKnownMode(mixed $mode): bool {
		return (is_string($mode) === true && in_array($mode, FlowStepCondition::MODES, true) === true);
	}//end isKnownMode()

	/**
	 * What is wrong with a present condition as an expression, or null when nothing is.
	 *
	 * @param mixed $logic The step's condition, not empty.
	 *
	 * @return string|null The problem in plain words, or null.
	 */
	private function expressionProblem(mixed $logic): ?string {
		if (is_array($logic) === false) {
			return 'A step condition must be an expression, not a fixed value: it would answer the same for every item.';
		}

		if ((new FlowExpression())->isValid(logic: $logic) === false) {
			return 'The step condition is not a valid expression.';
		}

		return null;
	}//end expressionProblem()
}//end class
