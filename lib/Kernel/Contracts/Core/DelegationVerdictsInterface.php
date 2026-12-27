<?php

/**
 * OpenRegister DelegationVerdictsInterface
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contracts
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Delegation\DelegationRequest;

/**
 * Answers whether a principal may act as an account, for callers outside Core (the flow runner).
 *
 * Core binds it over its delegation service; the answer never throws a refusal, it says one.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
interface DelegationVerdictsInterface {

	/**
	 * The outcome of one delegation question.
	 *
	 * @param DelegationRequest $request Who asks to act as whom, in which scope, when.
	 *
	 * @return DelegationOutcome
	 *
	 * @throws \Throwable When the delegation store cannot be read.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function outcomeFor(DelegationRequest $request): DelegationOutcome;
}//end interface
