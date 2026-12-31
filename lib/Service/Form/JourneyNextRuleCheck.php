<?php

/**
 * The author-time checks of a journey step's `next` rules: each target is a declared step, each operator a known one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\IL10N;

/**
 * Judges the `next` rules of one journey step when its journey is saved.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyNextRuleCheck {

	/**
	 * Finding code: a next rule leads to a step the journey does not declare.
	 *
	 * @var string
	 */
	public const NEXT_TARGET = 'next-target';

	/**
	 * Finding code: a next rule's condition uses an operator the evaluator does not know.
	 *
	 * @var string
	 */
	public const NEXT_OPERATOR = 'next-operator';

	/**
	 * Wire the check.
	 *
	 * @param LocalConditionEvaluator $conditions Names unknown operators.
	 * @param IL10N                   $l10n       Translates findings.
	 */
	public function __construct(
		private readonly LocalConditionEvaluator $conditions,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The findings of every next rule of a step.
	 *
	 * @param array<string, mixed> $step    The step.
	 * @param JourneyStepContext   $context The step's id, and the journey.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	public function findings(array $step, JourneyStepContext $context): array {
		$findings = [];
		foreach ((array)($step['next'] ?? []) as $rule) {
			$findings = array_merge($findings, $this->ruleFindings(rule: $rule, step: $context));
		}

		return $findings;
	}//end findings()

	/**
	 * The findings of one next rule.
	 *
	 * @param mixed              $rule The rule `{ when?, step }`.
	 * @param JourneyStepContext $step The step declaring it, and the journey.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function ruleFindings(mixed $rule, JourneyStepContext $step): array {
		return array_merge(
			$this->nextTargetFindings(rule: $rule, step: $step),
			$this->nextOperatorFindings(rule: $rule, step: $step)
		);
	}//end ruleFindings()

	/**
	 * The finding of a next rule leading to a step the journey does not declare, or none.
	 *
	 * @param mixed              $rule The rule `{ when?, step }`.
	 * @param JourneyStepContext $step The step declaring it, and the journey.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function nextTargetFindings(mixed $rule, JourneyStepContext $step): array {
		$target = $this->targetOf(rule: $rule);
		if ($step->journey->hasStep(stepId: $target) === true) {
			return [];
		}

		return [
			[
				'step' => $step->stepId,
				'code' => self::NEXT_TARGET,
				'message' => $this->l10n->t('A next rule of step %1$s leads to %2$s, which this journey does not declare.', [$step->stepId, $target]),
			],
		];
	}//end nextTargetFindings()

	/**
	 * The finding of a next rule whose condition uses an unknown operator, or none.
	 *
	 * @param mixed              $rule The rule `{ when?, step }`.
	 * @param JourneyStepContext $step The step declaring it.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function nextOperatorFindings(mixed $rule, JourneyStepContext $step): array {
		$unknown = $this->conditions->unknownOperators(condition: $this->whenOf(rule: $rule));
		if ($unknown === []) {
			return [];
		}

		$message = $this->l10n->t(
			'A next rule of step %1$s uses %2$s; the accepted operators are %3$s.',
			[$step->stepId, implode(', ', $unknown), implode(', ', LocalConditionEvaluator::OPERATORS)]
		);

		return [['step' => $step->stepId, 'code' => self::NEXT_OPERATOR, 'message' => $message]];
	}//end nextOperatorFindings()

	/**
	 * The `when` of a next rule, or an empty condition when it has none.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return array<string, mixed> The condition.
	 */
	private function whenOf(mixed $rule): array {
		if (is_array($rule) === true && is_array($rule['when'] ?? null) === true) {
			return $rule['when'];
		}

		return [];
	}//end whenOf()

	/**
	 * The step a rule leads to, or an empty string when the rule names none.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return string The target step id.
	 */
	private function targetOf(mixed $rule): string {
		if (is_array($rule) === true && is_string($rule['step'] ?? null) === true) {
			return $rule['step'];
		}

		return '';
	}//end targetOf()
}//end class
