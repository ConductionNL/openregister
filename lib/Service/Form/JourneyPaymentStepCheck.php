<?php

/**
 * The author-time checks of a journey `payment` step: provider, subject, amount and gate.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\IL10N;

/**
 * Judges a `payment` step (ADR-085 Decision 8) when its journey is saved.
 *
 * It names the app that owns the money in `provider`; its `subject` is the
 * name (`as`, else `write<index>`) of a write a step BEFORE it makes, so
 * nothing is charged before there is something to charge for; it carries no
 * `amount`, `currency`, `fee` or `price`, which are the provider's published
 * fee schedule; its `gate`, when given, is `required` or `optional`. These are
 * the rules nextcloud-vue's renderer applies (`journeyShapeErrors`), so a
 * journey saved here is not refused there for its payment step.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyPaymentStepCheck {

	/**
	 * Finding code: a `payment` step without a provider, without an earlier-written subject, with an amount or an unknown gate.
	 *
	 * @var string
	 */
	public const PAYMENT_STEP = 'payment-step';

	/**
	 * Wire the check.
	 *
	 * @param IL10N $l10n Translates findings.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Every problem with one `payment` step.
	 *
	 * @param array<string, mixed> $step    The payment step.
	 * @param int                  $index   Its position.
	 * @param list<string>         $written The write names of the steps before it.
	 *
	 * @return list<array<string, mixed>> The findings, each with `step`, `code` and `message`.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function findings(array $step, int $index, array $written): array {
		$id = $this->stepId(step: $step, index: $index);

		return array_map(
			static fn (string $message): array => ['step' => $id, 'code' => self::PAYMENT_STEP, 'message' => $message],
			$this->problems(step: $step, stepId: $id, written: $written)
		);
	}//end findings()

	/**
	 * The messages of every rule the step breaks, in rule order.
	 *
	 * @param array<string, mixed> $step    The payment step.
	 * @param string               $stepId  Its id or position.
	 * @param list<string>         $written The write names of the steps before it.
	 *
	 * @return list<string> The messages.
	 */
	private function problems(array $step, string $stepId, array $written): array {
		$messages = [
			$this->providerProblem(step: $step, stepId: $stepId),
			$this->subjectProblem(step: (['id' => $stepId] + $step), written: $written),
			$this->amountProblem(step: $step, stepId: $stepId),
			$this->gateProblem(step: $step, stepId: $stepId),
		];

		return array_values(array_filter($messages, static fn (?string $message): bool => $message !== null));
	}//end problems()

	/**
	 * The step's id, or its one-based position when it has none.
	 *
	 * @param array<string, mixed> $step  The payment step.
	 * @param int                  $index Its position.
	 *
	 * @return string The id, or `#<position>`.
	 */
	private function stepId(array $step, int $index): string {
		if (is_string($step['id'] ?? null) === true && $step['id'] !== '') {
			return $step['id'];
		}

		return '#' . ($index + 1);
	}//end stepId()

	/**
	 * The step names no provider.
	 *
	 * @param array<string, mixed> $step   The payment step.
	 * @param string               $stepId Its id or position.
	 *
	 * @return string|null The message, or null when a provider is named.
	 */
	private function providerProblem(array $step, string $stepId): ?string {
		if (is_string($step['provider'] ?? null) === true && trim($step['provider']) !== '') {
			return null;
		}

		return $this->l10n->t('Payment step %s names the app that owns the money in provider.', [$stepId]);
	}//end providerProblem()

	/**
	 * The step's subject is no write of a step before it.
	 *
	 * @param array<string, mixed> $step    The payment step, its `id` set to its id or position.
	 * @param list<string>         $written The write names of the steps before it.
	 *
	 * @return string|null The message, or null when the subject is written before it.
	 */
	private function subjectProblem(array $step, array $written): ?string {
		$subject = $step['subject'] ?? null;
		if (is_string($subject) === true && in_array($subject, $written, true) === true) {
			return null;
		}

		if (is_string($subject) === false) {
			$subject = '';
		}

		return $this->l10n->t(
			'Payment step %1$s names in subject an object a step before it writes; %2$s is not one (written before it: %3$s).',
			[(string)$step['id'], $subject, implode(', ', $written)]
		);
	}//end subjectProblem()

	/**
	 * The step carries an amount of its own.
	 *
	 * @param array<string, mixed> $step   The payment step.
	 * @param string               $stepId Its id or position.
	 *
	 * @return string|null The message, or null when it carries none.
	 */
	private function amountProblem(array $step, string $stepId): ?string {
		if (array_intersect(array_keys($step), JourneyDefinition::PAYMENT_AMOUNT_KEYS) === []) {
			return null;
		}

		return $this->l10n->t('Payment step %s takes its amount from the provider\'s fee schedule, never from the journey.', [$stepId]);
	}//end amountProblem()

	/**
	 * The step declares a gate that is not `required` or `optional`.
	 *
	 * @param array<string, mixed> $step   The payment step.
	 * @param string               $stepId Its id or position.
	 *
	 * @return string|null The message, or null when the gate is absent or accepted.
	 */
	private function gateProblem(array $step, string $stepId): ?string {
		if (array_key_exists('gate', $step) === false || in_array($step['gate'], JourneyDefinition::PAYMENT_GATES, true) === true) {
			return null;
		}

		$gate = gettype($step['gate']);
		if (is_scalar($step['gate']) === true) {
			$gate = (string)$step['gate'];
		}

		return $this->l10n->t(
			'Payment step %1$s has gate %2$s; the accepted gates are %3$s.',
			[$stepId, $gate, implode(', ', JourneyDefinition::PAYMENT_GATES)]
		);
	}//end gateProblem()
}//end class
