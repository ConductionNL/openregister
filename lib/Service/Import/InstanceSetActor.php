<?php

/**
 * OpenRegister instance set actor
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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

namespace OCA\OpenRegister\Service\Import;

use OCP\IUserManager;
use OCP\IUserSession;

/**
 * What finds the administrator who started an instance set job and signs the job in as them.
 *
 * @spec exclude constructor bundle of InstanceSetRunner, no behaviour of its own
 */
final class InstanceSetActor {
	/**
	 * Bundle the services.
	 *
	 * @param IUserManager $userManager Finds the starting administrator.
	 * @param IUserSession $userSession The session the job acts in.
	 */
	public function __construct(
		public readonly IUserManager $userManager,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
