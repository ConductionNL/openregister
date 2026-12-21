<?php

/**
 * Attaches an ad-hoc item to a live plan for CasePlanService.
 *
 * Resolves the parent stage, authorizes the attach (auditing a refusal on a stage), validates the
 * node, refuses a duplicate key or a stage that is not active, and inserts the row in one
 * transaction.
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
use OCA\OpenRegister\Exception\CaseValidationException;

/**
 * The ad-hoc attach verb.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
final class CasePlanAdHoc {

	/**
	 * Constructor.
	 *
	 * @param CasePlanMechanics $mechanics The transition path, the cascade, the entry criteria and the definition compiler.
	 * @param CasePlanAnchorAccess $anchorAccess The fail-closed decisions, the anchor reader and the result write-through.
	 * @param CasePlanMoves $moves The move path, for the audited refusal on a stage.
	 * @param CasePlanAdHocInsert $inserter The row insert, in one transaction.
	 */
	public function __construct(
		private readonly CasePlanMechanics $mechanics,
		private readonly CasePlanAnchorAccess $anchorAccess,
		private readonly CasePlanMoves $moves,
		private readonly CasePlanAdHocInsert $inserter,
	) {
	}//end __construct()

	/**
	 * Authorize an ad-hoc attachment against its parent (or the plan root),
	 * refuse a bad item, and insert it under its parent.
	 *
	 * @param CaseAdHocAttachment $attachment The plan, the item and the acting identity.
	 *
	 * @return CaseItem The inserted row.
	 *
	 * @throws CaseAccessDeniedException When denied (audited on the parent, when any).
	 * @throws CaseValidationException When the item is refused.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function attach(CaseAdHocAttachment $attachment): CaseItem {
		$tree = $attachment->tree;
		$parent = $this->parentFor(data: $attachment->data, tree: $tree);
		$this->authorizeAttach(parent: $parent, attachment: $attachment);

		$node = $this->mechanics->definitions->validateAdHoc(node: $attachment->data);
		$this->assertNewKey(key: (string)$node['key'], tree: $tree);
		$this->assertLiveParent(parent: $parent);

		$parentId = $parent?->getId();
		$placed = new CasePlanPlacement(node: $node, parentId: $parentId, position: count($tree->children(parentId: $parentId)));

		return $this->inserter->insert(placed: $placed, tree: $tree, actor: $attachment->actor);
	}//end attach()

	/**
	 * The parent stage an ad-hoc item names, or null for the plan root.
	 *
	 * @param array<string, mixed> $data The submitted item.
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return CaseItem|null The parent stage.
	 *
	 * @throws CaseValidationException When the named parent is not a stage of this plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function parentFor(array $data, CasePlanTree $tree): ?CaseItem {
		$ref = trim((string)($data['parent'] ?? ''));
		if ($ref === '') {
			return null;
		}

		$row = $this->rowNamed(ref: $ref, tree: $tree);
		if ($row === null) {
			throw new CaseValidationException(message: sprintf("No stage '%s' exists in this plan.", $ref));
		}

		if ($row->getPlanItemType() !== CaseItem::TYPE_STAGE) {
			throw new CaseValidationException(message: sprintf("'%s' is not a stage; an ad-hoc item is attached to a stage or to the plan root.", $ref));
		}

		return $row;
	}//end parentFor()

	/**
	 * Authorize attaching under a parent stage, auditing a denial on it; at the
	 * root there is no item to audit the denial on, so it is only rethrown.
	 *
	 * @param CaseItem|null       $parent     The parent stage, or null for the root.
	 * @param CaseAdHocAttachment $attachment The plan and the acting identity.
	 *
	 * @return void
	 *
	 * @throws CaseAccessDeniedException When denied.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function authorizeAttach(?CaseItem $parent, CaseAdHocAttachment $attachment): void {
		$tree = $attachment->tree;
		if ($parent === null) {
			$act = new CasePlanAct(verb: 'attach', actor: $attachment->actor);
			$this->anchorAccess->authorization->assertMayAct(act: $act, item: null, tree: $tree);
			return;
		}

		$move = new CaseItemMove(item: $parent, to: CaseItem::STATE_AVAILABLE, tree: $tree);
		$this->moves->authorizeOrRecord(act: new CasePlanAct(verb: 'attach', actor: $attachment->actor), move: $move);
	}//end authorizeAttach()

	/**
	 * An ad-hoc item's key must be new to the plan.
	 *
	 * @param string $key The key.
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException When a row already carries it.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function assertNewKey(string $key, CasePlanTree $tree): void {
		foreach ($tree->rowsForKey(key: $key) as $existing) {
			if ($existing !== null) {
				throw new CaseValidationException(message: sprintf("Item key '%s' already exists in this plan.", $key));
			}
		}
	}//end assertNewKey()

	/**
	 * An ad-hoc item is attached to a live stage, or to the root.
	 *
	 * @param CaseItem|null $parent The parent stage, or null for the root.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException When the stage is not active.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function assertLiveParent(?CaseItem $parent): void {
		if ($parent !== null && $parent->getState() !== CaseItem::STATE_ACTIVE) {
			throw new CaseValidationException(
				message: sprintf("Stage '%s' is not active; an ad-hoc item is attached to a live stage.", (string)$parent->getItemKey())
			);
		}
	}//end assertLiveParent()

	/**
	 * The first row whose uuid or key is the reference.
	 *
	 * @param string $ref The uuid or key.
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return CaseItem|null The row, or null when none matches.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	private function rowNamed(string $ref, CasePlanTree $tree): ?CaseItem {
		foreach ($tree->all() as $row) {
			if ($row->getUuid() === $ref || $row->getItemKey() === $ref) {
				return $row;
			}
		}

		return null;
	}//end rowNamed()
}//end class
