<?php

/**
 * OpenRegister ActingHumanGuard caller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Kernel\Contracts\CallingTokenInterface;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * What ActingHumanGuard reads about the caller: the request, its principal, its token and whether it is a service account.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */
final class ActingHumanCallerServices {
	/**
	 * Bundle the services.
	 *
	 * @param IRequest                 $request  Carries the acting-user header.
	 * @param IUserSession             $session  The principal the request runs as.
	 * @param CallingTokenInterface    $tokens   The token or Consumer the request came with.
	 * @param MachineCredentialService $accounts Says whether the principal is a service account.
	 */
	public function __construct(
		public readonly IRequest $request,
		public readonly IUserSession $session,
		public readonly CallingTokenInterface $tokens,
		public readonly MachineCredentialService $accounts,
	) {
	}//end __construct()
}//end class
