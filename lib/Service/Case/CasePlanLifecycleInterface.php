<?php

/**
 * CasePlanLifecycleInterface: creating, evaluating, completing and deleting a case plan.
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

use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Exception\CaseValidationException;

/**
 * The life of one plan: create, evaluate, complete, delete.
 */
interface CasePlanLifecycleInterface {

	/**
	 * Create the plan of an object from a definition.
	 *
	 * @param CasePlanCreation $creation The anchor, the definition, the creating identity and the provenance.
	 *
	 * @return array<string, mixed> The plan as getPlan() returns it.
	 *
	 * @throws CaseValidationException When the definition is refused, or the object already has a plan.
	 * @throws CaseAccessDeniedException When the caller may not administer it.
	 */
	public function createPlan(CasePlanCreation $creation): array;

	/**
	 * Run the sentry passes of a plan.
	 *
	 * @param string      $objectUuid The anchoring object.
	 * @param string|null $uid        The acting identity.
	 *
	 * @return array{passes: int, transitions: int, skipped: bool} What happened.
	 */
	public function evaluate(string $objectUuid, ?string $uid): array;

	/**
	 * Close a finished case with a result.
	 *
	 * @param CaseCompletion $completion The anchoring object, the result and the acting identity.
	 *
	 * @return array<string, mixed> The plan, plus `result`.
	 *
	 * @throws CaseValidationException When the result is outside the set, or the plan is not finished.
	 * @throws CaseAccessDeniedException When the caller may not administer the plan.
	 */
	public function completeCase(CaseCompletion $completion): array;

	/**
	 * Delete the plan of an object.
	 *
	 * @param string      $objectUuid The anchoring object.
	 * @param string|null $uid        The acting identity.
	 *
	 * @return integer Rows deleted.
	 *
	 * @throws CaseAccessDeniedException When the caller may not administer the plan.
	 */
	public function deletePlan(string $objectUuid, ?string $uid): int;
}//end interface
