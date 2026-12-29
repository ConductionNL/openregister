<?php

/**
 * SecondFactorProviders: whether an account has a real second-factor provider enabled.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Reads the second-factor providers Nextcloud enabled for an account. Backup codes do not
 * count: they are not a second factor on their own.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
 */
class SecondFactorProviders {

	/**
	 * Nextcloud's backup-codes provider, which is not a second factor on its own.
	 *
	 * @var string
	 */
	private const BACKUP_CODES = 'backup_codes';

	/**
	 * Constructor.
	 *
	 * @param IRegistry    $registry The second-factor providers enabled per account.
	 * @param IUserManager $users    Resolves the account.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	public function __construct(
		private readonly IRegistry $registry,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Whether the account has a provider other than backup codes enabled; false for an unknown account.
	 *
	 * @param string $userId The account.
	 *
	 * @return bool True when a real second-factor provider is enabled.
	 *
	 * @throws \Throwable When the account or its providers cannot be read.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	public function enabledFor(string $userId): bool {
		$user = $this->users->get($userId);
		if ($user === null) {
			return false;
		}

		return $this->enablesRealProvider(user: $user);
	}//end enabledFor()

	/**
	 * Whether any provider other than backup codes is enabled for the account.
	 *
	 * @param IUser $user The account.
	 *
	 * @return bool True when one is.
	 */
	private function enablesRealProvider(IUser $user): bool {
		foreach ($this->registry->getProviderStates($user) as $provider => $enabled) {
			if ($enabled === true && $provider !== self::BACKUP_CODES) {
				return true;
			}
		}

		return false;
	}//end enablesRealProvider()
}//end class
