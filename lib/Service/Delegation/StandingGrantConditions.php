<?php

/**
 * Whether the facts a standing grant was given on still hold.
 *
 * A standing grant has no expiry and no consent behind it. Both are acceptable
 * only because an administrator gave it and the acted-as account is a service
 * account with no person to answer. Checked once at creation, those facts would
 * outlive a demoted administrator or an account that left the service group, so
 * every use checks them again.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Delegation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Delegation;

use OCA\OpenRegister\Db\DelegationGrant;
use OCP\IGroupManager;

/**
 * Re-checks a standing grant's principal and acted-as account at the moment of use.
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */
class StandingGrantConditions {

	/**
	 * Constructor.
	 *
	 * @param ServiceAccounts $serviceAccounts Whether the acted-as account is still a service account.
	 * @param IGroupManager   $groups          Whether the principal is still an administrator.
	 */
	public function __construct(
		private readonly ServiceAccounts $serviceAccounts,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * Whether the grant's conditions hold now.
	 *
	 * A grant with an expiry is an answered consent request and has no further
	 * conditions. A grant without one holds only while its principal is an
	 * administrator and its acted-as account is in the service-account group.
	 *
	 * @param DelegationGrant $grant The grant.
	 *
	 * @return boolean Whether it may still permit anything.
	 *
	 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
	 */
	public function hold(DelegationGrant $grant): bool {
		if ($grant->getExpiresAt() !== null) {
			return true;
		}

		return $this->groups->isAdmin(trim((string)$grant->getPrincipal())) === true
			&& $this->serviceAccounts->contains((string)$grant->getActingAs()) === true;
	}//end hold()
}//end class
