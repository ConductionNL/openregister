<?php

/**
 * Inserts a compiled plan for CasePlanService, inside one transaction.
 *
 * Refuses a second plan on one object, inserts the definition tree row by row with a creation
 * audit per row, and settles the new plan with one cascade.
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

use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Exception\CasePlanExistsException;
use Throwable;

/**
 * Plan insertion and the transaction wrapper.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
final class CasePlanWrites {

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the audit, the transaction and the failure log.
	 * @param CasePlanMechanics $mechanics The transition path, the cascade, the entry criteria and the definition compiler.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanMechanics $mechanics,
	) {
	}//end __construct()

	/**
	 * Run a mutation in one transaction.
	 *
	 * @param callable $mutation The mutation.
	 *
	 * @return mixed The mutation's result.
	 *
	 * @throws Throwable Whatever the mutation threw, after rollback.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function transactional(callable $mutation): mixed {
		$this->store->db->beginTransaction();
		try {
			$result = $mutation();
			$this->store->db->commit();

			return $result;
		} catch (Throwable $failure) {
			$this->store->db->rollBack();
			throw $failure;
		}
	}//end transactional()

	/**
	 * Insert a validated plan in one transaction, then evaluate it.
	 *
	 * @param CasePlanInsertion $insertion The anchor, settings, creating identity and provenance.
	 * @param array<int, array<string, mixed>> $items The validated top-level nodes.
	 *
	 * @return void
	 *
	 * @throws CasePlanExistsException When the object already has a plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function insertPlan(CasePlanInsertion $insertion, array $items): void {
		$objectUuid = $insertion->anchor->objectUuid;
		if ($this->store->items->findByObject(objectUuid: $objectUuid) !== []) {
			throw new CasePlanExistsException(message: sprintf('Object %s already has a case plan; delete it before creating another.', $objectUuid));
		}

		$this->transactional(
			mutation: function () use ($items, $insertion): void {
				foreach ($items as $position => $node) {
					$this->insertNode(placed: new CasePlanPlacement(node: $node, parentId: null, position: (int)$position), insertion: $insertion);
				}
			}
		);

		$this->mechanics->cascade->evaluate(objectUuid: $objectUuid, actor: $insertion->actor);
	}//end insertPlan()

	/**
	 * Insert one placed normalised node, audit its creation, and recurse into a stage's children.
	 *
	 * @param CasePlanPlacement $placed    The node, its containing stage's row id and its position.
	 * @param CasePlanInsertion $insertion The anchor, settings, creating identity and provenance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	private function insertNode(CasePlanPlacement $placed, CasePlanInsertion $insertion): void {
		$persisted = $this->store->items->insert($this->mechanics->definitions->rowFrom(placed: $placed, insertion: $insertion));
		$flowUuid = $insertion->provenance->flowUuid;
		$why = new CaseTransitionCause(cause: CaseItemAudit::CAUSE_IMPORT, causeRef: $flowUuid, actor: $insertion->actor, reason: null);
		$this->mechanics->machine->recordCreationOf(item: $persisted, why: $why);

		$parentId = (int)$persisted->getId();
		foreach (($placed->node['children'] ?? []) as $position => $child) {
			$this->insertNode(placed: new CasePlanPlacement(node: $child, parentId: $parentId, position: (int)$position), insertion: $insertion);
		}
	}//end insertNode()

	/**
	 * Insert and evaluate a validated definition.
	 *
	 * @param CasePlanCreation $creation The anchor, the creator and the provenance.
	 * @param array{settings: array<string, mixed>, items: array<int, array<string, mixed>>} $normalised The validated definition.
	 *
	 * @return void
	 *
	 * @throws CasePlanExistsException When the object already has a plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function insertNormalised(CasePlanCreation $creation, array $normalised): void {
		$insertion = new CasePlanInsertion(
			anchor: $creation->anchor,
			settings: $normalised['settings'],
			actor: $creation->actor,
			provenance: $creation->provenance
		);
		$this->insertPlan(insertion: $insertion, items: $normalised['items']);
	}//end insertNormalised()
}//end class
