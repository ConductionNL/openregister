<?php

/**
 * OpenRegister DelegationVerdicts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Delegation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Delegation;

use OCA\OpenRegister\Kernel\Contracts\Core\DelegationOutcome;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;

/**
 * The delegation service's verdict, handed outside Core without its grant row.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class DelegationVerdicts implements DelegationVerdictsInterface {

	/**
	 * Constructor.
	 *
	 * @param DelegationService $delegation Resolves the grant and gives the verdict.
	 */
	public function __construct(
		private readonly DelegationService $delegation,
	) {
	}//end __construct()

	/**
	 * The outcome of one delegation question.
	 *
	 * @param DelegationRequest $request Who asks to act as whom, in which scope, when.
	 *
	 * @return DelegationOutcome
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function outcomeFor(DelegationRequest $request): DelegationOutcome {
		$verdict = $this->delegation->verdictFor(request: $request);

		return new DelegationOutcome(permitted: $verdict->permitted, reason: $verdict->reason, detail: $verdict->detail);
	}//end outcomeFor()
}//end class
