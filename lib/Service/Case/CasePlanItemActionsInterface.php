<?php

/**
 * CasePlanItemActionsInterface: acting on the items of a case plan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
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

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Exception\CaseValidationException;

/**
 * Changes to the items of a plan: attach ad hoc, transition, enable discretionary.
 */
interface CasePlanItemActionsInterface {

	/**
	 * Attach an ad-hoc item to a plan.
	 *
	 * @param CaseAdHocRequest $request The anchoring object, the item and the acting identity.
	 *
	 * @return CaseItem The item after attachment and evaluation.
	 *
	 * @throws CaseAccessDeniedException When denied.
	 * @throws CaseValidationException When the item is refused.
	 */
	public function attachAdHoc(CaseAdHocRequest $request): CaseItem;

	/**
	 * Move one plan item to another state.
	 *
	 * @param CaseItemTransition $transition The item, the target state, the acting identity and the reason.
	 *
	 * @return CaseItem The item as persisted.
	 *
	 * @throws CaseAccessDeniedException When denied.
	 * @throws \OCA\OpenRegister\Exception\CaseTransitionException When illegal.
	 */
	public function transition(CaseItemTransition $transition): CaseItem;

	/**
	 * Enable one discretionary item.
	 *
	 * @param string      $itemUuid The item.
	 * @param string|null $uid      The acting identity.
	 *
	 * @return CaseItem The item after enabling and evaluation (normally `active`).
	 *
	 * @throws CaseAccessDeniedException When denied.
	 * @throws CaseValidationException When not enableable.
	 */
	public function enableDiscretionary(string $itemUuid, ?string $uid): CaseItem;
}//end interface
