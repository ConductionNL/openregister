<?php
/**
 * DelegationVerdictsInterface: what a caller outside Core asks of the delegation grants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;

/**
 * Judges whether one principal may act as another.
 *
 * Implemented by Core's Service/Delegation/DelegationService. Flows (Processes)
 * reach it only through this port, so the service itself is not exposed.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
interface DelegationVerdictsInterface {
	/**
	 * The verdict on a delegation request, carrying its reason.
	 *
	 * @param DelegationRequest $request Who would do the work, whose rights it would use, what it needs and when.
	 *
	 * @return DelegationVerdict The verdict.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function verdictFor(DelegationRequest $request): DelegationVerdict;
}//end interface
