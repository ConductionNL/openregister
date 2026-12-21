<?php

/**
 * Moves one plan item through the state machine for CasePlanService.
 *
 * Authorizes a move by hand (auditing a refusal), commits it, settles the plan with one cascade,
 * and terminates an item whose statutory term expired.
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
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use Throwable;

/**
 * One plan-item move: authorize or record the refusal, commit, settle.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
final class CasePlanMoves {

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the audit, the transaction and the failure log.
	 * @param CasePlanMechanics $mechanics The transition path, the cascade, the entry criteria and the definition compiler.
	 * @param CasePlanAnchorAccess $anchorAccess The fail-closed decisions, the anchor reader and the result write-through.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanMechanics $mechanics,
		private readonly CasePlanAnchorAccess $anchorAccess,
	) {
	}//end __construct()

	/**
	 * Authorize a verb on an item, and AUDIT a denial before rethrowing it.
	 *
	 * @param CasePlanAct  $act  The verb and the acting identity.
	 * @param CaseItemMove $move The item, the requested state (for the audit row) and the plan.
	 *
	 * @return void
	 *
	 * @throws CaseAccessDeniedException The original denial, always rethrown.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	public function authorizeOrRecord(CasePlanAct $act, CaseItemMove $move): void {
		$uid = $act->actor;
		try {
			$this->anchorAccess->authorization->assertMayAct(act: $act, item: $move->item, tree: $move->tree);
		} catch (CaseAccessDeniedException $denial) {
			$refusal = new CaseTransitionCause(cause: CaseItemAudit::CAUSE_USER, causeRef: null, actor: $uid, reason: $denial->getMessage());
			$this->mechanics->machine->recordRefusal(attempt: new CasePlanMove(item: $move->item, to: $move->to, why: $refusal, tree: null));

			throw $denial;
		}
	}//end authorizeOrRecord()

	/**
	 * Move one item, then evaluate its plan.
	 *
	 * @param CaseItemMove $move The item, its target state and its plan.
	 * @param CaseTransitionCause $why The cause, its reference, the acting identity and the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-one-lifecycle-table-governs-every-plan-item
	 */
	public function moveAndSettle(CaseItemMove $move, CaseTransitionCause $why): void {
		$this->move(move: $move, why: $why);
		$this->mechanics->cascade->evaluate(objectUuid: (string)$move->item->getObjectUuid(), actor: $why->actor);
	}//end moveAndSettle()

	/**
	 * Move one item through the one transition path.
	 *
	 * @param CaseItemMove $move The item, its target state and its plan.
	 * @param CaseTransitionCause $why The cause, its reference, the acting identity and the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-one-lifecycle-table-governs-every-plan-item
	 */
	private function move(CaseItemMove $move, CaseTransitionCause $why): void {
		$this->mechanics->machine->commit(move: new CasePlanMove(item: $move->item, to: $move->to, why: $why, tree: $move->tree));
	}//end move()

	/**
	 * Terminate an item whose enforcing expiry fired; a failure is logged, never rethrown into the sweep.
	 *
	 * @param CaseItem $item The open item, found by the uuid the timer named.
	 * @param string $timerUuid The timer that fired.
	 *
	 * @return bool True when the item was terminated.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function terminateExpired(CaseItem $item, string $timerUuid): bool {
		$why = $this->expiryCause(timerUuid: $timerUuid);
		try {
			$this->move(move: new CaseItemMove(item: $item, to: CaseItem::STATE_TERMINATED, tree: $this->treeFor(item: $item)), why: $why);
		} catch (Throwable $failure) {
			$this->store->logger->error(
				'[CasePlanService] An expired term could not terminate its plan item: ' . $failure->getMessage(),
				['item' => (string)$item->getUuid(), 'timer' => $timerUuid, 'exception' => $failure]
			);

			return false;
		}

		return true;
	}//end terminateExpired()

	/**
	 * The cause an enforcing expiry terminates its item with: the realisation, the timer as reference, no actor.
	 *
	 * @param string $timerUuid The timer that fired.
	 *
	 * @return CaseTransitionCause The cause.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function expiryCause(string $timerUuid): CaseTransitionCause {
		return new CaseTransitionCause(
			cause: CaseItemAudit::CAUSE_REALISATION,
			causeRef: 'flow-timer:' . $timerUuid,
			actor: null,
			reason: 'Its statutory term expired.'
		);
	}//end expiryCause()

	/**
	 * The plan an item belongs to.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return CasePlanTree The tree.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	public function treeFor(CaseItem $item): CasePlanTree {
		return new CasePlanTree(items: $this->store->items->findByObject(objectUuid: (string)$item->getObjectUuid()));
	}//end treeFor()
}//end class
