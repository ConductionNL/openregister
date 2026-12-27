<?php

/**
 * OpenRegister instance set actor
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCP\IUserManager;
use OCP\IUserSession;

/**
 * The user lookup and session an instance set run restores its requesting user through.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class InstanceSetActor {
	/**
	 * Bundle the services.
	 *
	 * @param IUserManager $userManager Resolves the requesting user by uid.
	 * @param IUserSession $userSession Sets the requesting user for the run.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly IUserManager $userManager,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
