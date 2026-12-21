<?php

/**
 * The case layer's public surface.
 *
 * Every verb here authorizes FIRST, through {@see CasePlanAuthorizationService},
 * and a denial is audited (`authorized: false`) before it is rethrown. Every
 * write goes through {@see CasePlanStateMachine} (one transition) or the
 * definition compiler (row creation) and is followed by one bounded
 * {@see CasePlanCascade::evaluate()} so the plan settles. No verb is
 * reachable by knowing a uuid alone: reads require the caller to be able to
 * read the anchoring object, and every verb requires the item's effective
 * authorization.
 *
 * Nothing here touches a run's marking, status or log, and nothing here is
 * reachable from `Service\Flow\`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Exception\CasePlanExistsException;
use OCA\OpenRegister\Exception\CaseValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Reads, creates, transitions, enables, attaches, completes and deletes.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) One method per verb the
 * spec names plus the three reads and the three event entry points. Folding
 * verbs into a mode parameter is how per-verb authorization gets lost.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The service owns the
 * transaction across the mapper, the machine, the cascade, the evaluator,
 * the authorization, the anchor reader, the writer and the compiler; that
 * IS its job description.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) Scales with the verb count;
 * each verb is short and single-purpose.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The sum of the verbs'
 * guards: authorize, then precondition, then the conditional write.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
class CasePlanService implements CasePlanServiceInterface {

	/**
	 * What an in-process caller's actor id starts with (`system:<app>`): a label for the audit, not a Nextcloud account.
	 */
	public const SYSTEM_ACTOR_PREFIX = 'system:';

	/**
	 * Convergent bring-over, once built (or injected through the bring-over bundle).
	 *
	 * @var CasePlanEnsurer|null
	 */
	private ?CasePlanEnsurer $ensurer = null;

	/**
	 * The move path: authorize or record, commit, settle.
	 *
	 * @var CasePlanMoves
	 */
	private readonly CasePlanMoves $moves;

	/**
	 * Plan insertion and the transaction wrapper.
	 *
	 * @var CasePlanWrites
	 */
	private readonly CasePlanWrites $writes;

	/**
	 * The ad-hoc attach verb.
	 *
	 * @var CasePlanAdHoc
	 */
	private readonly CasePlanAdHoc $adHoc;

	/**
	 * The verbs' preconditions.
	 *
	 * @var CasePlanChecks
	 */
	private readonly CasePlanChecks $checks;

	/**
	 * The plan reads.
	 *
	 * @var CasePlanReads
	 */
	private readonly CasePlanReads $reads;

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the audit, the transaction and the failure log.
	 * @param CasePlanMechanics $mechanics The transition path, the cascade, the entry criteria and the definition compiler.
	 * @param CasePlanAnchorAccess $anchorAccess The fail-closed decisions, the anchor reader and the result write-through.
	 * @param CasePlanBringOver $bringOver The convergent bring-over and the timers it arms, either possibly absent.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanMechanics $mechanics,
		private readonly CasePlanAnchorAccess $anchorAccess,
		private readonly CasePlanBringOver $bringOver,
	) {
		$this->moves  = new CasePlanMoves(store: $store, mechanics: $mechanics, anchorAccess: $anchorAccess);
		$this->writes = new CasePlanWrites(store: $store, mechanics: $mechanics);
		$this->adHoc  = new CasePlanAdHoc(
			mechanics: $mechanics,
			anchorAccess: $anchorAccess,
			moves: $this->moves,
			inserter: new CasePlanAdHocInsert(store: $store, mechanics: $mechanics, writes: $this->writes)
		);
		$this->checks = new CasePlanChecks(mechanics: $mechanics, anchorAccess: $anchorAccess);
		$this->reads  = new CasePlanReads(store: $store, anchorAccess: $anchorAccess);
	}//end __construct()

	/**
	 * The plan of one object: every item with its state, type and parent,
	 * plus the audit trail. Needs no run uuid.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param string|null $uid The reading identity.
	 *
	 * @return array<string, mixed> objectUuid, items, audit, settings.
	 *
	 * @throws DoesNotExistException When there is no plan, OR the caller may not see the object.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	#[\Override]
	public function getPlan(string $objectUuid, ?string $uid): array {
		return $this->reads->planOf(objectUuid: $objectUuid, rows: $this->reads->visibleRows(objectUuid: $objectUuid, uid: $uid));
	}//end getPlan()

	/**
	 * Create a plan on an object from a definition, then evaluate it.
	 *
	 * Validation is at THIS boundary (unknown event, invalid if-part, unknown
	 * type, duplicate key), before anything is written. The caller must hold
	 * the plan's root authorization: nobody may create a plan they could not
	 * administer.
	 *
	 * @param CasePlanCreation $creation The anchor, the definition, the creating identity and the provenance.
	 *
	 * @return array<string, mixed> The plan as {@see getPlan()} returns it.
	 *
	 * @throws CaseValidationException When the definition is refused, or the object already has a plan.
	 * @throws CaseAccessDeniedException When the caller may not administer it.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-sentries-are-entry-and-exit-criteria-over-existing-engine-primitives
	 */
	#[\Override]
	public function createPlan(CasePlanCreation $creation): array {
		$this->createAdministered(creation: $creation);

		return $this->getPlan(objectUuid: $creation->anchor->objectUuid, uid: $creation->actor);
	}//end createPlan()

	/**
	 * Validate a definition, require the creator to administer the plan it
	 * describes, then insert and evaluate it.
	 *
	 * @param CasePlanCreation $creation The anchor, the definition, the creator and the provenance.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException When the definition is refused, or the object already has a plan.
	 * @throws CaseAccessDeniedException When the caller may not administer it.
	 */
	private function createAdministered(CasePlanCreation $creation): void {
		$normalised = $this->mechanics->definitions->validate(definition: $creation->definition);
		$act = new CasePlanAct(verb: 'create-plan', actor: $creation->actor);
		$this->anchorAccess->authorization->assertMayAdminister(act: $act, settings: $normalised['settings']);
		$this->writes->insertNormalised(creation: $creation, normalised: $normalised);
	}//end createAdministered()

	/**
	 * Create a plan as an app's own in-process code, without a user session
	 * (a listener, a command, a repair step). Same validation and the same
	 * evaluation as {@see createPlan()}; no authorization, because only PHP
	 * running inside the server reaches it, and it can already write every
	 * row. The audit names `system:<app>`. Never routed.
	 *
	 * @param AppPlanWrite $write The anchor, the definition and the acting app id.
	 *
	 * @return array<string, mixed> The plan as {@see getPlan()} returns it.
	 *
	 * @throws CaseValidationException When the app id or the definition is refused, or a plan exists.
	 *
	 * @orphaned-write-capability exclude cross-app entry point; caller is dossiq's CasePlanProjectionService (retire-cmmn-caseplanstate)
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 */
	public function createPlanAsSystem(AppPlanWrite $write): array {
		$creation = new CasePlanCreation(anchor: $write->anchor, definition: $write->definition, actor: $this->systemActor(app: $write->app));
		$this->writes->insertNormalised(creation: $creation, normalised: $this->mechanics->definitions->validate(definition: $write->definition));

		return $this->getPlanAsSystem(objectUuid: $write->anchor->objectUuid, app: $write->app);
	}//end createPlanAsSystem()

	/**
	 * Read a plan as an app's own in-process code: no visibility check.
	 * Never routed.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param string $app The acting app id.
	 *
	 * @return array<string, mixed> objectUuid, items, audit, settings.
	 *
	 * @throws CaseValidationException When the app id is refused.
	 * @throws DoesNotExistException When the object has no plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 */
	public function getPlanAsSystem(string $objectUuid, string $app): array {
		$this->systemActor(app: $app);

		return $this->reads->planOf(objectUuid: $objectUuid, rows: $this->reads->rowsOf(objectUuid: $objectUuid));
	}//end getPlanAsSystem()

	/**
	 * Bring plan items over from another engine, convergently, as an app's
	 * own in-process code: see {@see CasePlanEnsurer}. Never routed.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param int|null $registerId Its register.
	 * @param int|null $schemaId Its schema.
	 * @param array<string, mixed> $definition `settings` + nested `items`, a node MAY carry `state`.
	 * @param array<int, mixed> $history Entries `{item, from?, to, at, actor?, reason?}`.
	 * @param string $app The acting app id.
	 *
	 * @return array{created: array<int, string>, existing: array<int, string>, items: array<int, array<string, mixed>>}
	 *
	 * @throws CaseValidationException On the first refused value, before anything is written.
	 *
	 * @orphan-auth exclude cross-app entry point, not an access check; caller is dossiq's retire-cmmn-caseplanstate drain
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	public function ensureItems(string $objectUuid, ?int $registerId, ?int $schemaId, array $definition, array $history, string $app): array {
		$anchor = new CaseAnchor(objectUuid: $objectUuid, registerId: $registerId, schemaId: $schemaId);
		$request = new CaseItemsEnsureRequest(anchor: $anchor, definition: $definition, history: $history, actor: $this->systemActor(app: $app));

		return $this->ensurer()->ensure(request: $request);
	}//end ensureItems()

	/**
	 * A user-driven transition of one item (terminate a stage, reach a
	 * milestone by hand, complete a work item).
	 *
	 * @param CaseItemTransition $transition The item, the target state, the acting identity and the reason.
	 *
	 * @return CaseItem The item as persisted.
	 *
	 * @throws CaseAccessDeniedException When denied (audited).
	 * @throws \OCA\OpenRegister\Exception\CaseTransitionException When illegal.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-one-lifecycle-table-governs-every-plan-item
	 */
	#[\Override]
	public function transition(CaseItemTransition $transition): CaseItem {
		$item = $this->store->items->findByUuid(uuid: $transition->itemUuid);
		$why = new CaseTransitionCause(cause: CaseItemAudit::CAUSE_USER, causeRef: null, actor: $transition->actor, reason: $transition->reason);
		$this->moveByHand(move: new CaseItemMove(item: $item, to: $transition->to, tree: $this->moves->treeFor(item: $item)), why: $why);

		return $this->store->items->findByUuid(uuid: (string)$item->getUuid());
	}//end transition()

	/**
	 * Authorize a user's move (the denial is audited), refuse a target that is
	 * no plan-item state, then move and settle.
	 *
	 * @param CaseItemMove        $move The item, the target state and the plan.
	 * @param CaseTransitionCause $why  The user's cause, naming the acting identity and the reason.
	 *
	 * @return void
	 *
	 * @throws CaseAccessDeniedException When denied (audited).
	 * @throws CaseValidationException When the target is not a plan-item state.
	 */
	private function moveByHand(CaseItemMove $move, CaseTransitionCause $why): void {
		$this->moves->authorizeOrRecord(act: new CasePlanAct(verb: 'transition', actor: $why->actor), move: $move);

		if (in_array($move->to, CaseItem::STATES, true) === false) {
			throw new CaseValidationException(message: sprintf("'%s' is not a plan-item state.", $move->to));
		}

		$this->moves->moveAndSettle(move: $move, why: $why);
	}//end moveByHand()

	/**
	 * Enable a discretionary item: the explicit act it waits for.
	 *
	 * Refused unless the item is discretionary, `available`, under an active
	 * parent, and its entry criteria are satisfied. Authorized against the
	 * item's effective rules before anything is written; the denial is audited.
	 *
	 * @param string $itemUuid The item.
	 * @param string|null $uid The acting identity.
	 *
	 * @return CaseItem The item after enabling and evaluation (normally `active`).
	 *
	 * @throws CaseAccessDeniedException When denied (audited).
	 * @throws CaseValidationException When not enableable.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	#[\Override]
	public function enableDiscretionary(string $itemUuid, ?string $uid): CaseItem {
		$item = $this->store->items->findByUuid(uuid: $itemUuid);
		$tree = $this->moves->treeFor(item: $item);
		$move = new CaseItemMove(item: $item, to: CaseItem::STATE_ENABLED, tree: $tree);
		$this->moves->authorizeOrRecord(act: new CasePlanAct(verb: 'enable', actor: $uid), move: $move);
		$this->checks->assertEnableable(item: $item, tree: $tree);

		$why = new CaseTransitionCause(cause: CaseItemAudit::CAUSE_USER, causeRef: 'enable', actor: $uid, reason: null);
		$this->moves->moveAndSettle(move: $move, why: $why);

		return $this->store->items->findByUuid(uuid: $itemUuid);
	}//end enableDiscretionary()

	/**
	 * Attach an ad-hoc item to a live case: work that appears in no definition.
	 *
	 * Authorization derives from the parent stage (or the plan root); the item
	 * cannot declare its own. Creating one modifies no flow definition and
	 * creates no definition version: it is a row.
	 *
	 * @param CaseAdHocRequest $request The anchoring object, the item and the acting identity.
	 *
	 * @return CaseItem The item after attachment and evaluation.
	 *
	 * @throws CaseAccessDeniedException When denied (audited on the parent, when any).
	 * @throws CaseValidationException When the item is refused.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	#[\Override]
	public function attachAdHoc(CaseAdHocRequest $request): CaseItem {
		$tree = new CasePlanTree(items: $this->reads->rowsOf(objectUuid: $request->objectUuid, missing: 'Object %s has no case plan to attach to.'));
		$inserted = $this->adHoc->attach(attachment: new CaseAdHocAttachment(tree: $tree, data: $request->data, actor: $request->actor));
		$this->mechanics->cascade->evaluate(objectUuid: $request->objectUuid, actor: $request->actor);

		return $this->store->items->findByUuid(uuid: (string)$inserted->getUuid());
	}//end attachAdHoc()

	/**
	 * Which discretionary items may be enabled right now: discretionary,
	 * `available`, parent active, entry criteria satisfied.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param string|null $uid The reading identity.
	 *
	 * @return array<int, array<string, mixed>> The enableable items.
	 *
	 * @throws DoesNotExistException When there is no plan or the caller may not see it.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	#[\Override]
	public function enableableItems(string $objectUuid, ?string $uid): array {
		$rows = $this->reads->visibleRows(objectUuid: $objectUuid, uid: $uid);
		$tree = new CasePlanTree(items: $rows);
		$enableable = [];
		foreach ($rows as $row) {
			if ($this->checks->isEnableable(item: $row, tree: $tree) === true) {
				$enableable[] = $row->jsonSerialize();
			}
		}

		return $enableable;
	}//end enableableItems()

	/**
	 * "Which cases are stuck where": items by type and state, paged, with the
	 * total computed in the datastore. Administrators only: it spans cases.
	 *
	 * @param ListQuery   $query The page, and the `type` and `state` filters (either null for any).
	 * @param string|null $uid   The reading identity.
	 *
	 * @return array<string, mixed> results, total, limit, offset.
	 *
	 * @throws CaseAccessDeniedException For a non-administrator.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	#[\Override]
	public function findStuck(ListQuery $query, ?string $uid): array {
		$this->checks->assertListsAcrossCases(uid: $uid);

		return $this->reads->stuckPage(query: $query);
	}//end findStuck()

	/**
	 * Re-evaluate a plan: idempotent, derives only from facts already
	 * recorded. Readable-by-the-caller is the check, since the verb chooses
	 * nothing.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param string|null $uid The acting identity.
	 *
	 * @return array{passes: int, transitions: int, skipped: bool} What happened.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	#[\Override]
	public function evaluate(string $objectUuid, ?string $uid): array {
		$this->reads->visibleRows(objectUuid: $objectUuid, uid: $uid);

		return $this->mechanics->cascade->evaluate(objectUuid: $objectUuid, actor: $uid);
	}//end evaluate()

	/**
	 * Finish the case with a result: refused outside the plan's constrained
	 * end-state set (naming the set) and while a required root item is open;
	 * otherwise mirrored onto the object through the ordinary write path.
	 *
	 * @param CaseCompletion $completion The anchoring object, the result and the acting identity.
	 *
	 * @return array<string, mixed> The plan, plus `result`.
	 *
	 * @throws CaseValidationException When the result is outside the set, or the plan is not finished.
	 * @throws CaseAccessDeniedException When the caller may not administer the plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-zaaktype-maps-to-a-case-skeleton-and-reports-what-it-could-not-map
	 */
	#[\Override]
	public function completeCase(CaseCompletion $completion): array {
		return $this->finish(completion: $completion);
	}//end completeCase()

	/**
	 * Require the finisher to administer the plan, refuse a result outside the
	 * allowed set and an unfinished plan, then mirror the result onto the object.
	 *
	 * @param CaseCompletion $completion The object, the result and the acting identity.
	 *
	 * @return array<string, mixed> The plan, plus `result`.
	 *
	 * @throws CaseValidationException When the result is outside the set, or the plan is not finished.
	 * @throws CaseAccessDeniedException When the caller may not administer the plan.
	 */
	private function finish(CaseCompletion $completion): array {
		$rows = $this->reads->rowsOf(objectUuid: $completion->objectUuid);
		$tree = new CasePlanTree(items: $rows);
		$settings = $tree->settings();
		$act = new CasePlanAct(verb: 'complete-case', actor: $completion->actor);
		$this->anchorAccess->authorization->assertMayAdminister(act: $act, settings: $settings);
		$this->checks->assertAllowedResult(result: $completion->result, settings: $settings);
		$this->checks->assertFinished(tree: $tree);

		$this->anchorAccess->writer->mirrorResult(anyRow: $rows[0], result: $completion->result);
		$plan = $this->getPlan(objectUuid: $completion->objectUuid, uid: $completion->actor);
		$plan['result'] = $completion->result;

		return $plan;
	}//end finish()

	/**
	 * Delete a plan's items. The audit stays; the mirrored business state on
	 * the object is not touched.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param string|null $uid The acting identity.
	 *
	 * @return int Rows deleted.
	 *
	 * @throws CaseAccessDeniedException When the caller may not administer the plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-business-state-is-written-through-to-the-register-never-owned-by-the-engine
	 */
	#[\Override]
	public function deletePlan(string $objectUuid, ?string $uid): int {
		$rows = $this->reads->rowsOf(objectUuid: $objectUuid);
		$act = new CasePlanAct(verb: 'delete-plan', actor: $uid);
		$this->anchorAccess->authorization->assertMayAdminister(act: $act, settings: (new CasePlanTree(items: $rows))->settings());

		return $this->store->items->deleteByObject(objectUuid: $objectUuid);
	}//end deletePlan()

	/**
	 * A task reached a terminal state: evaluate the plan of the item it realised.
	 *
	 * @param string $taskUuid The task.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-human-plan-item-is-realised-by-a-task-and-a-stage-may-be-realised-by-a-flow-run
	 */
	#[\Override]
	public function onRealisationTerminal(string $taskUuid): void {
		$objects = [];
		foreach ($this->store->items->findByRealisation(realisationUuid: $taskUuid) as $row) {
			$objects[(string)$row->getObjectUuid()] = true;
		}

		foreach (array_keys($objects) as $objectUuid) {
			$this->evaluateQuietly(trigger: new CasePlanTrigger(objectUuid: (string)$objectUuid));
		}
	}//end onRealisationTerminal()

	/**
	 * An enforcing expiry reached its deadline: terminate the item through
	 * the one transition path, cause `realisation`, the timer as reference,
	 * then evaluate the plan. An item that is already terminal or gone is
	 * left alone; a failure is logged, never rethrown into the sweep.
	 *
	 * @param string $itemUuid The item.
	 * @param string $timerUuid The timer that fired.
	 *
	 * @return boolean True when the item was terminated.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	#[\Override]
	public function onTimerExpired(string $itemUuid, string $timerUuid): bool {
		try {
			$item = $this->store->items->findByUuid(uuid: $itemUuid);
		} catch (DoesNotExistException) {
			return false;
		}

		if ($item->isInTerminalState() === true || $this->moves->terminateExpired(item: $item, timerUuid: $timerUuid) === false) {
			return false;
		}

		$this->evaluateQuietly(trigger: new CasePlanTrigger(objectUuid: (string)$item->getObjectUuid()));

		return true;
	}//end onTimerExpired()

	/**
	 * An object changed: evaluate its plan, if it has a live one, with the
	 * event in hand so object on-parts can fire.
	 *
	 * @param CasePlanTrigger $trigger The object, the catalog event id and the object's data after the change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-business-state-is-written-through-to-the-register-never-owned-by-the-engine
	 */
	#[\Override]
	public function onObjectEvent(CasePlanTrigger $trigger): void {
		$this->evaluateWhileOpen(trigger: $trigger);
	}//end onObjectEvent()

	/**
	 * Re-evaluate a plan that still has open items; a plan without any is left alone.
	 *
	 * @param CasePlanTrigger $trigger The object, the event and its payload.
	 *
	 * @return void
	 */
	private function evaluateWhileOpen(CasePlanTrigger $trigger): void {
		if ($this->store->items->countOpenByObject(objectUuid: $trigger->objectUuid) === 0) {
			return;
		}

		$this->evaluateQuietly(trigger: $trigger);
	}//end evaluateWhileOpen()

	/**
	 * The audit identity of an app's in-process code. A Nextcloud uid cannot
	 * contain `:`, so it never collides with a user.
	 *
	 * @param string $app The app id.
	 *
	 * @return string `system:<app>`.
	 *
	 * @throws CaseValidationException When the app id is not one.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 */
	private function systemActor(string $app): string {
		if (preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $app) !== 1) {
			throw new CaseValidationException(
				message: sprintf("'%s' is not an app id; a system caller names its app in lower case letters, digits and `_`.", $app)
			);
		}

		return self::SYSTEM_ACTOR_PREFIX . $app;
	}//end systemActor()

	/**
	 * Evaluate from a listener: a failure is logged, never rethrown into the
	 * event that caused it.
	 *
	 * @param CasePlanTrigger $trigger The object, and the event with its payload when any.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function evaluateQuietly(CasePlanTrigger $trigger): void {
		try {
			$this->mechanics->cascade->evaluateOn(trigger: $trigger);
		} catch (Throwable $failure) {
			$this->store->logger->error(
				'[CasePlanService] Event-driven evaluation failed: ' . $failure->getMessage(),
				['object' => $trigger->objectUuid, 'event' => $trigger->event, 'exception' => $failure]
			);
		}
	}//end evaluateQuietly()

	/**
	 * The ensurer, built from the plan's own collaborators on first use when it was not injected.
	 *
	 * @return CasePlanEnsurer The ensurer.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private function ensurer(): CasePlanEnsurer {
		if ($this->ensurer === null) {
			$this->ensurer = ($this->bringOver->ensurer ?? new CasePlanEnsurer(
				store: $this->store,
				definitions: $this->mechanics->definitions,
				transitions: new CasePlanTransitions(),
				timers: $this->bringOver->timers
			));
		}

		return $this->ensurer;
	}//end ensurer()
}//end class
