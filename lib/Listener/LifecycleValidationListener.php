<?php

/**
 * OpenRegister LifecycleValidationListener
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

use OCA\OpenRegister\Service\Object\TransitionGate;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionAccess;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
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
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

/**
 * Rejects invalid lifecycle transitions before they are written.
 *
 * Reads `x-openregister-lifecycle` from the schema's configuration block
 * (placed there by SchemaMapper at save time). When the lifecycle field
 * value differs between old and new object:
 * 1. Finds a transition whose `to` matches the new value.
 * 2. Verifies the old value is in that transition's `from` list.
 * 3. Resolves and runs the optional `requires` guard.
 *
 * Any failure stops propagation and sets a structured error on the event,
 * which the controller surfaces as HTTP 422 (invalid transition) or 403
 * (guard denial).
 *
 * Trust contract: lifecycle validation only fires on `ObjectUpdatingEvent`,
 * which is dispatched by `ObjectService::saveObject()`. Any code path that
 * mutates an object outside of `saveObject()` — direct `MagicMapper::update`
 * calls, raw SQL updates, import pipelines that bypass the service layer —
 * will skip this listener and can persist an invalid state value silently.
 * Callers MUST go through `ObjectService::saveObject()` (the public mutation
 * surface) for the lifecycle guarantee to hold. A future hardening step is a
 * DB-level CHECK constraint on the lifecycle column once the enum vocabulary
 * is treated as a closed set rather than a schema-author-defined list.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 *
 * @template-implements IEventListener<ObjectUpdatingEvent>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The listener is the save path's one
 *   lifecycle gate; every dependency is one of its steps.
 */
class LifecycleValidationListener implements IEventListener {
	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * Wire collaborators used to validate transitions and run guards.
	 *
	 * @param LifecycleTransitionAccess $access   The edit reader, the current user session and the RBAC handler.
	 * @param LifecycleTransitionChecks $checks   The guard registry and the condition evaluator and tracer.
	 * @param RuleRunRecorderInterface  $ruleRuns Records each condition's verdict for the rule inventory.
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LifecycleTransitionAccess $access,
		private readonly LifecycleTransitionChecks $checks,
		private readonly RuleRunRecorderInterface $ruleRuns,
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;

	}//end __construct()

	/**
	 * Validate the attempted lifecycle transition before persistence.
	 *
	 * An update without a stored object has nothing to validate against: the
	 * initial state is LifecycleInitialStateListener's.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === true) {
			$this->validate(event: $event);
		}
	}//end handle()

	/**
	 * Refuse the update when its change of state may not go ahead.
	 *
	 * A self-transition the engine names (from and to the same state, e.g.
	 * `succeeded -> succeeded`) is judged like any other move (#4074): its
	 * authorization list, condition and guard run. A plain save that leaves
	 * the field unchanged names no transition and is not judged.
	 *
	 * @param ObjectUpdatingEvent $event The update.
	 *
	 * @return void
	 */
	private function validate(ObjectUpdatingEvent $event): void {
		$edit = $this->access->edits->editOf(event: $event, logAs: 'Lifecycle listener');
		if ($edit === null || $this->isAMove(edit: $edit) === false) {
			return;
		}

		$refusal = $this->refusal(edit: $edit);
		if ($refusal !== null) {
			$edit->refuse(error: $refusal);
		}
	}//end validate()

	/**
	 * Whether the edit moves the lifecycle: a changed value, or a self-transition the engine names.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isAMove(LifecycleEdit $edit): bool {
		if ($edit->changesState() === true) {
			return true;
		}

		return $edit->hasTextState() === true && $this->access->edits->namesTransition(edit: $edit) === true;
	}//end isAMove()

	/**
	 * What refuses this change of state, or null when it may go ahead.
	 *
	 * An initial-only lifecycle declares no `transitions`: a schema may use the
	 * block solely to derive the start state (procest's `case` schema) and own
	 * transition validation itself. There is then nothing to enforce here, and
	 * validating would fail-close every status change of such an app.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return array<string, mixed>|null
	 */
	private function refusal(LifecycleEdit $edit): ?array {
		if ($this->writesDeclaredState(edit: $edit) === true) {
			return null;
		}

		if ($edit->hasTextState() === false) {
			return $this->invalidValue(edit: $edit);
		}

		return $this->refusalOfAMove(edit: $edit);
	}//end refusal()

	/**
	 * What refuses a move to a text state, or null when it may go ahead.
	 *
	 * @param LifecycleEdit $edit The edit, writing a text state.
	 *
	 * @return array<string, mixed>|null
	 */
	private function refusalOfAMove(LifecycleEdit $edit): ?array {
		// A move off the transitions an app asked for: the app checked its
		// caller and LifecycleOffEdgeMove checked the target is a known state.
		if ($this->access->edits->movesOffTheEdges(edit: $edit) === true) {
			return null;
		}

		if ($edit->declaration->edgesRefusal !== null) {
			return $this->edgesRefusal(edit: $edit, code: $edit->declaration->edgesRefusal);
		}

		if (empty($edit->declaration->transitions()) === true) {
			return null;
		}

		return $this->transitionRefusal(edit: $edit);
	}//end refusalOfAMove()

	/**
	 * Whether this is a seed or example-set refresh writing the state its declaration names.
	 *
	 * As the system, that is the declared value, not a move a user makes, so no
	 * transition has to allow it.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return bool
	 */
	private function writesDeclaredState(LifecycleEdit $edit): bool {
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		$scope = ($this->systemScope ?? new SystemOperationContext());

		return $scope->isActive() === true && $this->access->edits->writesDeclaredState(edit: $edit) === true;
	}//end writesDeclaredState()

	/**
	 * The refusal of an edges lifecycle whose object has no single definition.
	 *
	 * @param LifecycleEdit $edit The edit.
	 * @param string        $code `lifecycle-edges-no-definition` or `lifecycle-edges-ambiguous-definition`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function edgesRefusal(LifecycleEdit $edit, string $code): array {
		$field = $edit->declaration->field();
		$message = sprintf('No lifecycle definition gives "%s" its moves, so it cannot change.', $field);
		if ($code === LifecycleEdgeResolver::AMBIGUOUS) {
			$message = sprintf('More than one lifecycle definition matches, so "%s" cannot change until one remains.', $field);
		}

		return [
			'code' => $code,
			'field' => $field,
			'from' => $edit->getOldValue(),
			'attempted' => $edit->getNewValue(),
			'message' => $message,
		];
	}//end edgesRefusal()

	/**
	 * The refusal of a lifecycle value that is not a non-empty string.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return array<string, mixed>
	 */
	private function invalidValue(LifecycleEdit $edit): array {
		$field = $edit->declaration->field();

		return [
			'code' => 'lifecycle-invalid-value',
			'field' => $field,
			'attempted' => $edit->getNewValue(),
			'message' => sprintf('Lifecycle field "%s" must be a non-empty string.', $field),
		];
	}//end invalidValue()

	/**
	 * What refuses this move: no transition allows it, or the matched one turns it down.
	 *
	 * The order is authorization, then condition, then guard: an unauthorized caller
	 * is turned away before any condition is evaluated, and a refused condition never
	 * resolves, let alone runs, a guard.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return array<string, mixed>|null
	 */
	private function transitionRefusal(LifecycleEdit $edit): ?array {
		$attempt = $this->access->edits->attemptOf(edit: $edit);
		if ($attempt === null) {
			return $this->noTransition(edit: $edit);
		}

		return ($this->authorizationRefusal(attempt: $attempt)
			?? $this->conditionRefusal(attempt: $attempt)
			?? $this->guardRefusal(attempt: $attempt));
	}//end transitionRefusal()

	/**
	 * The refusal of a move no declared transition allows.
	 *
	 * @param LifecycleEdit $edit The edit.
	 *
	 * @return array<string, mixed>
	 */
	private function noTransition(LifecycleEdit $edit): array {
		$field = $edit->declaration->field();

		return [
			'code' => 'lifecycle-invalid-transition',
			'field' => $field,
			'from' => $edit->getOldValue(),
			'attempted' => $edit->getNewValue(),
			'message' => sprintf('No transition allows moving "%s" from "%s" to "%s".', $field, $edit->getFromState(), $edit->getToState()),
		];
	}//end noTransition()

	/**
	 * The refusal of the transition's `authorization` list, or null when the caller satisfies it.
	 *
	 * The list holds NC group ids and/or `{ "role": "<name>" }` entries. A transition
	 * without one is open to everyone who may write the object.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return array<string, mixed>|null
	 */
	private function authorizationRefusal(LifecycleAttempt $attempt): ?array {
		$authorizationList = ($attempt->spec['authorization'] ?? null);
		if (is_array($authorizationList) === false || $authorizationList === []) {
			return null;
		}

		$authorized = $this->access->permissionHandler->isTransitionAuthorized(
			gate: new TransitionGate(authorizationList: $authorizationList, schema: $attempt->edit->declaration->schema),
			userId: ($this->access->userSession->getUser()?->getUID() ?? null)
		);
		if ($authorized === true) {
			return null;
		}

		return $this->unauthorized(attempt: $attempt);
	}//end authorizationRefusal()

	/**
	 * The refusal of a caller the `authorization` list does not admit.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return array<string, mixed>
	 */
	private function unauthorized(LifecycleAttempt $attempt): array {
		$field = $attempt->edit->declaration->field();

		return [
			'code' => 'lifecycle-transition-unauthorized',
			'field' => $field,
			'action' => $attempt->action,
			'message' => sprintf('You are not authorized to perform transition "%s" on "%s".', $attempt->action, $field),
		];
	}//end unauthorized()

	/**
	 * The refusal of the transition's JSONLogic `condition` on the object's own data, recorded either way.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return array<string, mixed>|null
	 */
	private function conditionRefusal(LifecycleAttempt $attempt): ?array {
		$refusal = $this->checks->conditionEvaluator->refusalOf(spec: $attempt->spec, attempt: $this->transitionAttempt(attempt: $attempt));
		$this->recordCondition(attempt: $attempt, refusal: $refusal);

		return $refusal;
	}//end conditionRefusal()

	/**
	 * The refusal of the transition's `requires` guard, or null when it allows or there is none.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md#requirement-a-transition-guard-can-judge-the-stored-object
	 */
	private function guardRefusal(LifecycleAttempt $attempt): ?array {
		$requires = ($attempt->spec['requires'] ?? null);
		if (is_string($requires) === false || $requires === '') {
			return null;
		}

		$result = $this->runGuard(requires: $requires, context: $this->guardContext(attempt: $attempt));
		if ($result->isAllowed() === true) {
			return null;
		}

		return $this->guardDenied(attempt: $attempt, message: ($result->getMessage() ?? 'Transition denied by guard.'));
	}//end guardRefusal()

	/**
	 * The refusal of a guard that denied the transition.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 * @param string           $message The guard's message.
	 *
	 * @return array<string, mixed>
	 */
	private function guardDenied(LifecycleAttempt $attempt, string $message): array {
		return [
			'code' => 'lifecycle-guard-denied',
			'field' => $attempt->edit->declaration->field(),
			'action' => $attempt->action,
			'message' => $message,
		];
	}//end guardDenied()

	/**
	 * What a guard gets to judge: the incoming data, the stored object, the action and the caller.
	 *
	 * @param LifecycleAttempt $attempt The matched transition.
	 *
	 * @return LifecycleGuardContext
	 *
	 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md#requirement-a-transition-guard-can-judge-the-stored-object
	 */
	private function guardContext(LifecycleAttempt $attempt): LifecycleGuardContext {
		return new LifecycleGuardContext(
			object: $attempt->edit->getNewData(),
			stored: $attempt->edit->stored,
			action: $attempt->action,
			userId: ($this->access->userSession->getUser()?->getUID() ?? '')
		);
	}//end guardContext()

	/**
	 * Run a transition's guard: with the stored object when it asks for it, else on the incoming data.
	 *
	 * @param string                $requires The guard's tag.
	 * @param LifecycleGuardContext $context  The incoming data, the stored object, the action and the caller.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md#requirement-a-transition-guard-can-judge-the-stored-object
	 */
	private function runGuard(string $requires, LifecycleGuardContext $context): GuardResult {
		$guard = $this->checks->guardRegistry->resolve($requires);
		if ($guard instanceof LifecycleTransitionGuardInterface) {
			return $guard->checkTransition(context: $context);
		}

		return $guard->check($context->object, $context->action, $context->userId);
	}//end runGuard()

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
