<?php

/**
 * The preconditions the CasePlanService verbs refuse on.
 *
 * Whether an item is enableable, whether a result is in the allowed set, whether every required
 * root item is terminal, and whether the caller may list items across cases.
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
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Exception\CaseValidationException;

/**
 * Verb preconditions: each throws a validation or access exception, or returns.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
final class CasePlanChecks {

	/**
	 * Constructor.
	 *
	 * @param CasePlanMechanics $mechanics The transition path, the cascade, the entry criteria and the definition compiler.
	 * @param CasePlanAnchorAccess $anchorAccess The fail-closed decisions, the anchor reader and the result write-through.
	 */
	public function __construct(
		private readonly CasePlanMechanics $mechanics,
		private readonly CasePlanAnchorAccess $anchorAccess,
	) {
	}//end __construct()

	/**
	 * Refuse to enable an item that is not enableable now.
	 *
	 * @param CaseItem $item The item.
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException When it is not discretionary, available, under an active parent and admitted.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	public function assertEnableable(CaseItem $item, CasePlanTree $tree): void {
		if ($this->isEnableable(item: $item, tree: $tree) === false) {
			throw new CaseValidationException(
				message: sprintf(
					"Plan item '%s' is not enableable: it must be discretionary, available, under an active parent, with its entry criteria satisfied.",
					(string)$item->getItemKey()
				)
			);
		}
	}//end assertEnableable()

	/**
	 * Whether an item is enableable now.
	 *
	 * @param CaseItem $item The item.
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return boolean True when discretionary, available, parent active, entry satisfied.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 */
	public function isEnableable(CaseItem $item, CasePlanTree $tree): bool {
		if ($item->getDiscretionary() !== true || $item->getState() !== CaseItem::STATE_AVAILABLE) {
			return false;
		}

		if ($tree->isParentActive(item: $item) === false) {
			return false;
		}

		$anchor = new CaseAnchor(objectUuid: (string)$item->getObjectUuid(), registerId: $item->getRegisterId(), schemaId: $item->getSchemaId());
		$object = $this->anchorAccess->anchor->read(anchor: $anchor);

		return $this->mechanics->sentries->entrySentryOn(item: $item, occasion: new CaseSentryOccasion(tree: $tree, object: $object)) !== null;
	}//end isEnableable()

	/**
	 * A case finishes only with a result in its constrained end-state set.
	 *
	 * @param string $result The result.
	 * @param array<string, mixed> $settings The plan settings.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException Naming the set.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-zaaktype-maps-to-a-case-skeleton-and-reports-what-it-could-not-map
	 */
	public function assertAllowedResult(string $result, array $settings): void {
		$allowed = ($settings['results'] ?? []);
		if (is_array($allowed) === false) {
			$allowed = [];
		}

		if (in_array($result, $allowed, true) === false) {
			throw new CaseValidationException(
				message: sprintf("Result '%s' is not in the case's allowed set [%s].", $result, implode(', ', $allowed))
			);
		}
	}//end assertAllowedResult()

	/**
	 * A case finishes only when no required root item is still open.
	 *
	 * @param CasePlanTree $tree The plan.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException Naming the first open required item.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-zaaktype-maps-to-a-case-skeleton-and-reports-what-it-could-not-map
	 */
	public function assertFinished(CasePlanTree $tree): void {
		foreach ($tree->children(parentId: null) as $root) {
			if ($root->getRequired() === true && $tree->isItemTerminal(item: $root) === false) {
				throw new CaseValidationException(
					message: sprintf("The case cannot finish while required item '%s' is '%s'.", (string)$root->getItemKey(), (string)$root->getState())
				);
			}
		}
	}//end assertFinished()

	/**
	 * Refuse a caller who is not an administrator: listing plan items across cases is an administrator's read.
	 *
	 * @param string|null $uid The reading identity.
	 *
	 * @return void
	 *
	 * @throws CaseAccessDeniedException For an anonymous caller or a non-administrator.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function assertListsAcrossCases(?string $uid): void {
		$identity = $this->anchorAccess->authorization->assertIdentified(uid: $uid, verb: 'list-items');
		if ($this->anchorAccess->authorization->isAdministrator(uid: $identity) === false) {
			throw new CaseAccessDeniedException(message: "Verb 'list-items' denied: listing plan items across cases is an administrator's read.");
		}
	}//end assertListsAcrossCases()
}//end class
