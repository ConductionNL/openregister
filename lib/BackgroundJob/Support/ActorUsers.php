<?php

/**
 * OpenRegister ActorUsers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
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
 * The session a forwarded job impersonates on and restores, and the manager that resolves the captured user id.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final readonly class ActorUsers {
	/**
	 * Bundle the two.
	 *
	 * @param IUserSession $session Session to impersonate on / restore.
	 * @param IUserManager $manager Resolver for the captured user id.
	 */
	public function __construct(
		public IUserSession $session,
		public IUserManager $manager,
	) {
	}//end __construct()
}//end class
