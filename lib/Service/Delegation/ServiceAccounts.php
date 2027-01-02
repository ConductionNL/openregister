<?php

/**
 * Tells whether an account is a service account.
 *
 * A service account has no person behind it, so nobody can answer a consent
 * request over it. That is the one reason an administrator may give a standing
 * grant over it without its answer. Membership of one configurable group decides
 * it, so a human account can never be made consent-free by accident.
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

use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Membership of the service-account group.
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */
class ServiceAccounts {

	/**
	 * The app config key naming the service-account group.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'delegation_service_account_group';

	/**
	 * The group used when the key is not set.
	 *
	 * @var string
	 */
	public const DEFAULT_GROUP = 'service';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig Names the group.
	 * @param IGroupManager $groups    Answers membership.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * Whether the account is a member of the service-account group.
	 *
	 * An empty group name means no account is a service account: fail closed.
	 *
	 * @param string $uid The account.
	 *
	 * @return boolean Whether it is a service account.
	 *
	 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
	 */
	public function contains(string $uid): bool {
		$group = trim($this->appConfig->getValueString('openregister', self::CONFIG_KEY, self::DEFAULT_GROUP));
		if ($group === '' || trim($uid) === '') {
			return false;
		}

		return $this->groups->isInGroup(trim($uid), $group);
	}//end contains()
}//end class
