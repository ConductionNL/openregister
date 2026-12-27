<?php

/**
 * OpenRegister LifecycleConditionCheck
 *
 * Subscribes to ObjectUpdatingEvent and rejects updates that move the
 * lifecycle field to a value that no declared transition allows from the
 * current value. Uses the existing StoppableEventInterface contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWrite;
use OCA\OpenRegister\Service\Lifecycle\TransitionAttempt;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Rules\ConditionJudgement;
use OCA\OpenRegister\Service\Rules\NamedConditionScope;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;

/**
 * Judges a lifecycle transition's JSONLogic condition on the object's own
 * data and records the verdict in the rule run log, whether it fires or
 * refuses.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleConditionCheck {

	/**
	 * Constructor.
	 *
	 * @param LifecycleTransitionChecks $checks   The condition evaluator and tracer.
	 * @param RuleRunRecorderInterface  $ruleRuns Records each condition's verdict for the rule inventory.
	 */
	public function __construct(
		private readonly LifecycleTransitionChecks $checks,
		private readonly RuleRunRecorderInterface $ruleRuns,
	) {
	}//end __construct()

	/**
	 * The refusal of the transition's JSONLogic `condition` on the object's own data, recorded either way.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusal(LifecycleAttempt $attempt): ?array {
		$refusal = $this->checks->conditionEvaluator->refusalOf(spec: $attempt->spec, attempt: $this->transitionAttempt(attempt: $attempt));
		$this->recordCondition(attempt: $attempt, refusal: $refusal);

		return $refusal;
	}//end refusal()

	/**
	 * Record what a transition's condition decided, and on which operand.
	 *
	 * This is the run log's whole purpose: "waarom is de flow niet gelopen" is
	 * answered here rather than out of a log file. A transition with no
	 * condition is not a rule and records nothing, and a condition switched off
	 * records nothing either, because it was not evaluated.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 * @param array<string, mixed>|null $refusal The refusal the evaluator produced, or null.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleDescriptor::idFor is the published
	 *   derivation of a rule id.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function recordCondition(LifecycleAttempt $attempt, ?array $refusal): void {
		$slug = (string)($attempt->edit->declaration->schema->getSlug() ?? '');
		if ($this->conditionRuns(spec: $attempt->spec) === false || $slug === '') {
			return;
		}

		$this->ruleRuns->record(
			subject: new RuleRunSubject(
				ruleId: RuleDescriptor::idFor(kind: RuleVocabulary::KIND_LIFECYCLE_CONDITION, schemaSlug: $slug, key: $attempt->action),
				schemaSlug: $slug,
				objectUuid: ($attempt->edit->object()->getUuid() ?? null),
				registerSlug: ($attempt->edit->object()->getRegister() ?? null)
			),
			trace: $this->conditionTrace(attempt: $attempt, refusal: $refusal)
		);
	}//end recordCondition()

	/**
	 * Whether a transition has a condition that is switched on.
	 *
	 * @param array<string, mixed> $spec The matched transition's spec.
	 *
	 * @return bool
	 */
	private function conditionRuns(array $spec): bool {
		return ($spec['condition'] ?? null) !== null && ($spec['enabled'] ?? true) !== false;
	}//end conditionRuns()

	/**
	 * The trace of a condition's verdict.
	 *
	 * A condition that held against the write did what it declares, which is to
	 * refuse: `refused`, not `no_match`.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 * @param array<string, mixed>|null $refusal The refusal the evaluator produced, or null.
	 *
	 * @return RuleTrace
	 */
	private function conditionTrace(LifecycleAttempt $attempt, ?array $refusal): RuleTrace {
		if (is_array($refusal['unresolved'] ?? null) === true) {
			// A named condition that could not be resolved: the run log names
			// it, rather than tracing an expression that was never evaluated.
			return new RuleTrace(
				verdict: RuleVocabulary::VERDICT_REFUSED,
				operand: '$condition:'.(string)($refusal['unresolved']['condition'] ?? ''),
				message: (string)($refusal['message'] ?? '')
			);
		}

		return $this->checks->conditionTracer->trace(judgement: $this->conditionJudgement(attempt: $attempt, refusal: $refusal));
	}//end conditionTrace()

	/**
	 * The judgement of an evaluated condition: fired when it let the write through, refused when it held.
	 *
	 * @param LifecycleAttempt          $attempt The matched transition.
	 * @param array<string, mixed>|null $refusal The refusal the evaluator produced, or null.
	 *
	 * @return ConditionJudgement
	 */
	private function conditionJudgement(LifecycleAttempt $attempt, ?array $refusal): ConditionJudgement {
		$verdict = RuleVocabulary::VERDICT_FIRED;
		$message = null;
		if ($refusal !== null) {
			$verdict = RuleVocabulary::VERDICT_REFUSED;
			$message = (string)($refusal['message'] ?? '');
		}

		return new ConditionJudgement(
			condition: $attempt->spec['condition'],
			document: $this->conditionDocument(attempt: $attempt),
			verdict: $verdict,
			message: $message
		);
	}//end conditionJudgement()

	/**
	 * The document a transition's condition is evaluated against.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return array<string, mixed>
	 */
	private function conditionDocument(LifecycleAttempt $attempt): array {
		return $this->checks->conditionEvaluator->documentOf(attempt: $this->transitionAttempt(attempt: $attempt));
	}//end conditionDocument()

	/**
	 * The write and the move of the matched transition, as the condition evaluator reads them.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return TransitionAttempt
	 */
	private function transitionAttempt(LifecycleAttempt $attempt): TransitionAttempt {
		$edit   = $attempt->edit;
		$schema = $edit->declaration->schema;

		return new TransitionAttempt(
			write: new LifecycleWrite(
				newData: $edit->getNewData(),
				oldData: $edit->getOldData(),
				schemaSlug: (string)$schema->getSlug(),
				field: $edit->declaration->field()
			),
			move: new TransitionMove(action: $attempt->action, from: $edit->getFromState(), to: $edit->getToState()),
			// The schema's own library: the one its save checked every reference against.
			conditions: NamedConditionScope::libraryFrom(configuration: $schema->getConfiguration())
		);
	}//end transitionAttempt()
}//end class
