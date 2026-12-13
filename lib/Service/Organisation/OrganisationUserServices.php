<?php

/**
 * The user and session services the organisation service reads who is signed in from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCP\IGroupManager;
use OCP\ISession;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Who is signed in, their session cache and their groups, for
 * {@see \OCA\OpenRegister\Service\OrganisationService}.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
final class OrganisationUserServices {
	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The user session.
	 * @param ISession      $session      Session storage, used as a cache.
	 * @param IGroupManager $groupManager The group manager.
	 * @param IUserManager  $userManager  The user manager.
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ISession $session,
		public readonly IGroupManager $groupManager,
		public readonly IUserManager $userManager,
	) {
	}//end __construct()
}//end class
