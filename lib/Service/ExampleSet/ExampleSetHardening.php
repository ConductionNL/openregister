<?php

/**
 * OpenRegister Example Set Hardening
 *
 * Keeps Nextcloud's group admin to the platform's own administrators on a
 * public demo. The members of group admin are recorded once, before the first
 * example-set install on the instance; an install that asks for hardening then
 * removes everyone else from group admin and records whom it removed, and
 * removing that set puts them back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Records the platform administrators and keeps group admin to them.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
 */
class ExampleSetHardening {
	/**
	 * App config key of the administrators recorded before the first install.
	 *
	 * @var string
	 */
	public const ADMINS_KEY = 'example_set_platform_admins';

	/**
	 * App config key of the accounts each set took out of group admin.
	 *
	 * @var string
	 */
	public const REMOVED_KEY = 'example_set_hardening_removed';

	/**
	 * Nextcloud's administrators group.
	 *
	 * @var string
	 */
	private const ADMIN_GROUP = 'admin';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig Keeps the two records.
	 * @param IGroupManager   $groups    Reads and changes group admin.
	 * @param IUserManager    $users     Finds an account to put back.
	 * @param LoggerInterface $logger    Names whom hardening moved.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groups,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the members of group admin, once per instance; a later call changes nothing.
	 *
	 * @return array<int, string> The recorded administrators.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
	 */
	public function recordPlatformAdmins(): array {
		$recorded = $this->platformAdmins();
		if ($recorded !== []) {
			return $recorded;
		}

		$admins = $this->adminMembers();
		if ($admins !== []) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::ADMINS_KEY, json_encode($admins, JSON_THROW_ON_ERROR));
		}

		return $admins;
	}//end recordPlatformAdmins()

	/**
	 * Take every account that is not a recorded administrator out of group admin, for this set.
	 *
	 * Without a record nothing is removed: hardening never empties group admin.
	 *
	 * @param string $set The set that asked for hardening.
	 *
	 * @return array<int, string> The accounts removed now.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
	 */
	public function harden(string $set): array {
		$keep  = $this->platformAdmins();
		$group = $this->groups->get(self::ADMIN_GROUP);
		if ($keep === [] || $group === null) {
			$this->logger->warning('[ExampleSetHardening] No platform administrators are recorded, so group admin was left alone', ['set' => $set]);
			return [];
		}

		$removed = $this->removeOthers(group: $group, keep: $keep);
		if ($removed !== []) {
			$this->remember(set: $set, removed: $removed);
		}

		return $removed;
	}//end harden()

	/**
	 * Put back in group admin the accounts this set took out, and forget them.
	 *
	 * @param string $set The set being removed.
	 *
	 * @return array<int, string> The accounts put back.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
	 */
	public function restore(string $set): array {
		$all   = $this->removedBySet();
		$group = $this->groups->get(self::ADMIN_GROUP);
		if (isset($all[$set]) === false || $group === null) {
			return [];
		}

		$back = $this->addBack(group: $group, uids: $all[$set]);
		unset($all[$set]);
		$this->writeRemoved(removed: $all);
		return $back;
	}//end restore()

	/**
	 * Take every account but the kept ones out of a group.
	 *
	 * @param IGroup             $group The admin group.
	 * @param array<int, string> $keep  The platform administrators.
	 *
	 * @return array<int, string> The accounts taken out.
	 */
	private function removeOthers(IGroup $group, array $keep): array {
		$removed = [];
		foreach ($group->getUsers() as $user) {
			if (in_array($user->getUID(), $keep, true) === false) {
				$group->removeUser($user);
				$removed[] = $user->getUID();
			}
		}

		return $removed;
	}//end removeOthers()

	/**
	 * Record which accounts a set took out of group admin, so its removal can put them back.
	 *
	 * @param string             $set     The set being installed.
	 * @param array<int, string> $removed The accounts taken out.
	 *
	 * @return void
	 */
	private function remember(string $set, array $removed): void {
		$all       = $this->removedBySet();
		$all[$set] = array_values(array_unique(array_merge(($all[$set] ?? []), $removed)));
		$this->writeRemoved(removed: $all);
		$this->logger->info('[ExampleSetHardening] Taken out of group admin', ['set' => $set, 'uids' => $removed]);
	}//end remember()

	/**
	 * Put the accounts that still exist back in a group.
	 *
	 * @param IGroup             $group The admin group.
	 * @param array<int, string> $uids  The accounts a set took out.
	 *
	 * @return array<int, string> The accounts put back.
	 */
	private function addBack(IGroup $group, array $uids): array {
		$back = [];
		foreach ($uids as $uid) {
			$user = $this->users->get($uid);
			if ($user !== null) {
				$group->addUser($user);
				$back[] = $uid;
			}
		}

		return $back;
	}//end addBack()

	/**
	 * The recorded administrators.
	 *
	 * @return array<int, string>
	 */
	private function platformAdmins(): array {
		return $this->stringList(raw: $this->appConfig->getValueString(AppIdentity::APP_ID, self::ADMINS_KEY, '[]'));
	}//end platformAdmins()

	/**
	 * The members of group admin now.
	 *
	 * @return array<int, string>
	 */
	private function adminMembers(): array {
		$group = $this->groups->get(self::ADMIN_GROUP);
		if ($group === null) {
			return [];
		}

		return array_values(array_map(static fn ($user): string => $user->getUID(), $group->getUsers()));
	}//end adminMembers()

	/**
	 * The accounts each set took out of group admin.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function removedBySet(): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::REMOVED_KEY, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_map(fn ($uids): array => $this->stringList(raw: (string) json_encode($uids)), array_filter($decoded, 'is_array'));
	}//end removedBySet()

	/**
	 * Store the accounts each set took out of group admin.
	 *
	 * @param array<string, array<int, string>> $removed By set.
	 *
	 * @return void
	 */
	private function writeRemoved(array $removed): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::REMOVED_KEY, json_encode($removed, JSON_THROW_ON_ERROR));
	}//end writeRemoved()

	/**
	 * A JSON list of strings, anything else dropped.
	 *
	 * @param string $raw The JSON.
	 *
	 * @return array<int, string>
	 */
	private function stringList(string $raw): array {
		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, static fn ($uid): bool => is_string($uid) === true && $uid !== ''));
	}//end stringList()
}//end class
