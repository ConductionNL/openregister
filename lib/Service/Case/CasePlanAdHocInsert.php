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
use OCA\OpenRegister\Db\CaseItem;

/**
 * The ad-hoc row insert.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
final class CasePlanAdHocInsert {

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the audit, the transaction and the failure log.
	 * @param CasePlanMechanics $mechanics The transition path, the cascade, the entry criteria and the definition compiler.
	 * @param CasePlanWrites $writes The transaction wrapper.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanMechanics $mechanics,
		private readonly CasePlanWrites $writes,
	) {
	}//end __construct()

	/**
	 * Insert one validated ad-hoc node under its placement, in one transaction.
	 *
	 * @param CasePlanPlacement $placed The node, its parent id and its position.
	 * @param CasePlanTree $tree The plan it joins.
	 * @param string|null $actor The acting identity.
	 *
	 * @return CaseItem The inserted row.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function insert(CasePlanPlacement $placed, CasePlanTree $tree, ?string $actor): CaseItem {
		$insertion = $this->adHocInsertion(tree: $tree, uid: $actor);

		return $this->writes->transactional(mutation: fn (): CaseItem => $this->insertAdHoc(placed: $placed, insertion: $insertion));
	}//end insert()

	/**
	 * What an ad-hoc row shares with its plan: the anchor of the plan's first
	 * row, the plan's settings, the attaching identity and the `adhoc` origin.
	 *
	 * @param CasePlanTree $tree The plan, its first row the anchor.
	 * @param string|null $uid The attaching identity.
	 *
	 * @return CasePlanInsertion The shared part of the insertion.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function adHocInsertion(CasePlanTree $tree, ?string $uid): CasePlanInsertion {
		$first = array_values($tree->all())[0];
		$anchor = new CaseAnchor(objectUuid: (string)$first->getObjectUuid(), registerId: $first->getRegisterId(), schemaId: $first->getSchemaId());

		$provenance = new CasePlanProvenance(origin: CaseItem::ORIGIN_ADHOC);

		return new CasePlanInsertion(anchor: $anchor, settings: $tree->settings(), actor: $uid, provenance: $provenance);
	}//end adHocInsertion()

	/**
	 * Insert one ad-hoc row under its parent (or the root) and audit its creation by the attaching actor.
	 *
	 * @param CasePlanPlacement $placed The validated ad-hoc node, its parent's row id and its position after its siblings.
	 * @param CasePlanInsertion $insertion The anchor, the plan's settings, the attaching identity and the `adhoc` origin.
	 *
	 * @return CaseItem The inserted row.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function insertAdHoc(CasePlanPlacement $placed, CasePlanInsertion $insertion): CaseItem {
		$row = $this->mechanics->definitions->rowFrom(placed: $placed, insertion: $insertion);
		$persisted = $this->store->items->insert($row);
		$why = new CaseTransitionCause(cause: CaseItemAudit::CAUSE_USER, causeRef: 'attach', actor: $insertion->actor, reason: null);
		$this->mechanics->machine->recordCreationOf(item: $persisted, why: $why);

		return $persisted;
	}//end insertAdHoc()
}//end class
