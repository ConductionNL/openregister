<?php

/**
 * CaseRepetition — the next realisation of a completed repeating case item.
 *
 * When a repeating item completes and its repetition rule is not exhausted, a
 * new row with the same definition and a fresh lifecycle is inserted and its
 * creation recorded. Split out of CasePlanCascade, which drives the passes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemAudit;

/**
 * Creates the next realisation of completed repeating items.
 */
final class CaseRepetition {

	/**
	 * The case plan's row store.
	 *
	 * @var CasePlanStore
	 */
	private readonly CasePlanStore $store;

	/**
	 * Constructor.
	 *
	 * @param CasePlanStateMachine $machine Records the creation of a new realisation; owns the row store.
	 */
	public function __construct(
		private readonly CasePlanStateMachine $machine,
	) {
		$this->store = $machine->store();
	}//end __construct()

	/**
	 * A completed repeating row whose rule is not exhausted grows its next
	 * realisation: a new row of the same key, `realisation_count` + 1, in
	 * `available`. ONE plan item, N realisations, each its own row.
	 *
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return int Rows created.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	public function repeat(CasePlanTree $tree): int {
		$count = 0;
		foreach ($tree->all() as $row) {
			if ($row->getState() !== CaseItem::STATE_COMPLETED || $tree->repetitionExhausted(item: $row) === true) {
				continue;
			}

			if ($this->nextRealisationExists(row: $row, tree: $tree) === false) {
				$this->createNextRealisation(previous: $row);
				$count++;
			}
		}

		return $count;
	}//end repeat()

	/**
	 * Whether the row's next realisation already exists.
	 *
	 * @param CaseItem $row The completed row.
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return bool True when a row of the same key carries the next count.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function nextRealisationExists(CaseItem $row, CasePlanTree $tree): bool {
		$next = (int)$row->getRealisationCount() + 1;
		foreach ($tree->rowsForKey(key: (string)$row->getItemKey()) as $sibling) {
			if ((int)$sibling->getRealisationCount() === $next) {
				return true;
			}
		}

		return false;
	}//end nextRealisationExists()

	/**
	 * Insert the next realisation row and record its creation.
	 *
	 * @param CaseItem $previous The completed row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function createNextRealisation(CaseItem $previous): void {
		$clone = $this->nextRealisation(previous: $previous, count: (int)$previous->getRealisationCount() + 1);
		$inserted = $this->store->items->insert($clone);
		$why = new CaseTransitionCause(cause: CaseItemAudit::CAUSE_REALISATION, causeRef: (string)$previous->getUuid(), actor: null, reason: null);
		$this->machine->recordCreationOf(item: $inserted, why: $why);
	}//end createNextRealisation()

	/**
	 * The next realisation row of a repeating item: same definition, fresh
	 * lifecycle.
	 *
	 * @param CaseItem $previous The completed row.
	 * @param int $count The next realisation number.
	 *
	 * @return CaseItem The unsaved row.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function nextRealisation(CaseItem $previous, int $count): CaseItem {
		$clone = new CaseItem();
		$this->copyPlacement(previous: $previous, clone: $clone);
		$clone->setState(CaseItem::STATE_AVAILABLE);
		$clone->setIsTerminal(false);
		$this->copyRules(previous: $previous, clone: $clone);
		$clone->setRealisationCount($count);
		$this->copyAssignment(previous: $previous, clone: $clone);

		return $clone;
	}//end nextRealisation()

	/**
	 * Copy what the row is and where it sits in the plan.
	 *
	 * @param CaseItem $previous The completed row.
	 * @param CaseItem $clone The new row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function copyPlacement(CaseItem $previous, CaseItem $clone): void {
		$clone->setItemKey($previous->getItemKey());
		$clone->setName($previous->getName());
		$clone->setDescription($previous->getDescription());
		$clone->setObjectUuid($previous->getObjectUuid());
		$clone->setRegisterId($previous->getRegisterId());
		$clone->setSchemaId($previous->getSchemaId());
		$clone->setFlowUuid($previous->getFlowUuid());
		$clone->setFlowVersion($previous->getFlowVersion());
		$clone->setDefinitionItemKey($previous->getDefinitionItemKey());
		$clone->setOrigin($previous->getOrigin());
		$clone->setParentItemId($previous->getParentItemId());
		$clone->setPlanItemType($previous->getPlanItemType());
		$clone->setPosition($previous->getPosition());
	}//end copyPlacement()

	/**
	 * Copy the row's criteria and repetition rule.
	 *
	 * @param CaseItem $previous The completed row.
	 * @param CaseItem $clone The new row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function copyRules(CaseItem $previous, CaseItem $clone): void {
		$clone->setEntryCriteria($previous->getEntryCriteria());
		$clone->setExitCriteria($previous->getExitCriteria());
		$clone->setRequired($previous->getRequired());
		$clone->setDiscretionary($previous->getDiscretionary());
		$clone->setRepetition($previous->getRepetition());
	}//end copyRules()

	/**
	 * Copy who may act on the row, its deadlines, settings and creator.
	 *
	 * @param CaseItem $previous The completed row.
	 * @param CaseItem $clone The new row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	private function copyAssignment(CaseItem $previous, CaseItem $clone): void {
		$clone->setAuthorizationRules($previous->getAuthorizationRules());
		$clone->setCandidateUsers($previous->getCandidateUsers());
		$clone->setCandidateGroups($previous->getCandidateGroups());
		$clone->setCandidateRole($previous->getCandidateRole());
		$clone->setDueAt($previous->getDueAt());
		$clone->setExpiresAt($previous->getExpiresAt());
		$clone->setDoorlooptijd($previous->getDoorlooptijd());
		$clone->setServicenorm($previous->getServicenorm());
		$clone->setPlanSettings($previous->getPlanSettings());
		$clone->setCreatedBy($previous->getCreatedBy());
	}//end copyAssignment()
}//end class
