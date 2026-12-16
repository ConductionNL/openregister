<?php

/**
 * OpenRegister auditor group
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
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

namespace OCA\OpenRegister\Service\Audit;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * The one Nextcloud group an administrator names to read the instance-wide audit and search trails.
 *
 * A privacy officer reviewing the processing register (AVG Art 30) or a
 * security analyst reading search patterns needs the trails, not server
 * administration. Members of this group read them; writing, exporting and
 * deleting stay with administrators. Unset, nobody but administrators reads
 * them (Ruben's decision on #2001, 8 Dec 2026: one admin-set auditor group).
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
 */
final class AuditorGroup implements AuditorGroupInterface {

	/**
	 * The app config key holding the group id; empty means no auditor group.
	 */
	public const CONFIG_KEY = 'auditor_group';

	/**
	 * Bind the settings store and the group manager.
	 *
	 * @param IAppConfig    $appConfig    Holds the group id.
	 * @param IGroupManager $groupManager Answers membership and whether a group exists.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The configured group id, or an empty string when none is set.
	 *
	 * @return string The group id.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	#[\Override]
	public function name(): string {
		return trim($this->appConfig->getValueString('openregister', self::CONFIG_KEY, ''));
	}//end name()

	/**
	 * Name the auditor group, or clear it with an empty string.
	 *
	 * @param string $group The group id.
	 *
	 * @return string The stored group id.
	 *
	 * @throws InvalidArgumentException When the group does not exist, or is the admin group.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	#[\Override]
	public function set(string $group): string {
		$group = trim($group);
		if ($group === '') {
			$this->appConfig->deleteKey('openregister', self::CONFIG_KEY);
			return '';
		}

		if ($group === 'admin') {
			throw new InvalidArgumentException('The admin group already reads the trails; name a separate auditor group.');
		}

		if ($this->groupManager->groupExists($group) === false) {
			throw new InvalidArgumentException("Group '$group' does not exist.");
		}

		$this->appConfig->setValueString('openregister', self::CONFIG_KEY, $group);

		return $group;
	}//end set()

	/**
	 * Whether a user is a member of the configured auditor group.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool False when no group is set.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	#[\Override]
	public function admits(string $uid): bool {
		$group = $this->name();
		if ($group === '') {
			return false;
		}

		return ($this->groupManager->isInGroup($uid, $group) === true);
	}//end admits()
}//end class
