<?php

/**
 * AdministratorCheck: whether a user is an instance administrator, by Nextcloud's own check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\IGroupManager;
use OCP\IUser;
use WeakMap;

/**
 * The one place a user is turned into an administrator verdict.
 *
 * It asks `IGroupManager::isAdmin()` rather than looking for `admin` in the
 * user's group ids, because Nextcloud's check also applies
 * `allowed_admin_ranges`: a member of the admin group calling from outside the
 * allowed range is answered as a non-administrator. It lives in the kernel so
 * every area can ask it without depending on another area.
 */
final class AdministratorCheck {

	/**
	 * Seconds a verdict is reused; bounds how long a long-running process keeps one.
	 *
	 * @var integer
	 */
	public const MEMO_SECONDS = 30;

	/**
	 * Verdicts per group manager, per uid, with the time they expire.
	 *
	 * Keyed by the manager object itself, so a verdict never outlives the
	 * manager (and with it the request) that gave it.
	 *
	 * @var WeakMap<IGroupManager, array<string, array{verdict: bool, until: int}>>|null
	 */
	private static ?WeakMap $verdicts = null;

	/**
	 * Whether a given user is an instance administrator here.
	 *
	 * Fails closed on a missing manager or user, and on a manager that answers
	 * anything but true. One request asks this several times for the same user
	 * (RBAC, multitenancy, the controller); the manager's group lookup runs once
	 * per manager and user, and a verdict is reused for MEMO_SECONDS at most.
	 *
	 * @param IGroupManager|null $groupManager Nextcloud's group manager.
	 * @param IUser|string|null  $user         The user, or their uid.
	 *
	 * @return bool True when Nextcloud counts the user as an administrator.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public static function isAdministrator(?IGroupManager $groupManager, IUser|string|null $user): bool {
		if ($groupManager === null || $user === null) {
			return false;
		}

		$uid = $user;
		if ($user instanceof IUser) {
			$uid = $user->getUID();
		}

		$uid = (string)$uid;

		self::$verdicts ??= new WeakMap();
		$now   = time();
		$known = (self::$verdicts[$groupManager][$uid] ?? null);
		if ($known !== null && $known['until'] > $now) {
			return $known['verdict'];
		}

		$verdict = ($groupManager->isAdmin($uid) === true);
		self::remember(groupManager: $groupManager, uid: $uid, verdict: $verdict, until: $now + self::MEMO_SECONDS);

		return $verdict;
	}//end isAdministrator()

	/**
	 * Keep a verdict for a manager and uid until a moment.
	 *
	 * @param IGroupManager $groupManager The manager that answered.
	 * @param string        $uid          The user id.
	 * @param bool          $verdict      Its answer.
	 * @param int           $until        Unix time the verdict expires.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The verdict is data, not a switch.
	 */
	private static function remember(IGroupManager $groupManager, string $uid, bool $verdict, int $until): void {
		self::$verdicts ??= new WeakMap();
		$byUid       = (self::$verdicts[$groupManager] ?? []);
		$byUid[$uid] = ['verdict' => $verdict, 'until' => $until];
		self::$verdicts[$groupManager] = $byUid;
	}//end remember()
}//end class
