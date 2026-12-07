<?php

/**
 * OpenRegister login second-factor gate
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Whether a user has, or must have, a second factor.
 *
 * The app's password login creates a session outside Nextcloud's login flow,
 * so it cannot run a factor's challenge. A user who has an enabled factor, or
 * for whom the instance enforces two-factor authentication, is refused there
 * and signs in through Nextcloud instead. Fails closed: when the factors or
 * the enforcement settings cannot be read, the answer is yes.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-004
 */
final class LoginSecondFactorGate {
	/**
	 * Constructor.
	 *
	 * @param IRegistry       $registry     Which second factors each user has enabled.
	 * @param IConfig         $config       The instance's two-factor enforcement settings.
	 * @param IGroupManager   $groupManager Group membership for enforced and excluded groups.
	 * @param LoggerInterface $logger       Logs why a login was refused when the settings are unreadable.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-004
	 */
	public function __construct(
		private readonly IRegistry $registry,
		private readonly IConfig $config,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a password alone must not sign this user in.
	 *
	 * @param IUser $user The user whose password checked out.
	 *
	 * @return bool True when the user has an enabled factor or is required to have one.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-004
	 */
	public function requiresSecondFactor(IUser $user): bool {
		try {
			if (in_array(true, $this->registry->getProviderStates($user), true) === true) {
				return true;
			}

			return $this->isEnforcedFor(user: $user);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[LoginSecondFactorGate] Second-factor state unreadable; refusing the password-only login',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error_message' => $e->getMessage()]
			);
			return true;
		}
	}//end requiresSecondFactor()

	/**
	 * Whether the instance enforces two-factor authentication for this user.
	 *
	 * Mirrors core's mandatory two-factor rules: enforced groups, when listed,
	 * decide alone; otherwise everyone outside an excluded group is enforced.
	 *
	 * @param IUser $user The user.
	 *
	 * @return bool True when two-factor authentication is mandatory for the user.
	 */
	private function isEnforcedFor(IUser $user): bool {
		// Core writes the string 'true', but a hand-edited config.php may hold a
		// boolean; read it the way PlatformSecurityReader::systemFlag() does.
		$enforced = $this->config->getSystemValue('twofactor_enforced', 'false');
		if (in_array($enforced, [true, 'true', 1, '1'], true) === false) {
			return false;
		}

		$uid            = $user->getUID();
		$enforcedGroups = (array)$this->config->getSystemValue('twofactor_enforced_groups', []);
		if ($enforcedGroups !== []) {
			return $this->inAnyGroup(uid: $uid, groups: $enforcedGroups);
		}

		$excludedGroups = (array)$this->config->getSystemValue('twofactor_enforced_excluded_groups', []);
		return $this->inAnyGroup(uid: $uid, groups: $excludedGroups) === false;
	}//end isEnforcedFor()

	/**
	 * Whether the user is a member of any of the groups.
	 *
	 * @param string $uid    The user id.
	 * @param array  $groups The group ids.
	 *
	 * @return bool True on the first group the user is in.
	 */
	private function inAnyGroup(string $uid, array $groups): bool {
		foreach ($groups as $group) {
			if ($this->groupManager->isInGroup($uid, (string)$group) === true) {
				return true;
			}
		}

		return false;
	}//end inAnyGroup()
}//end class
