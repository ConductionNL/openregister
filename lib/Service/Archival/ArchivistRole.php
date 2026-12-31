<?php

/**
 * Who counts as an archivist: the one place the archivist group is named.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCP\IGroupManager;

/**
 * The archivist-or-administrator rule every archival route and background job asks, so a change to who counts as
 * an archivist reaches all of them at once.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivistRole {

	/**
	 * The Nextcloud group whose members are archivists.
	 */
	public const GROUP = 'archivaris';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager Answers group membership and the administrator role.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Whether a user is an archivist or a Nextcloud administrator.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function isArchivistOrAdmin(string $uid): bool {
		return $this->groupManager->isInGroup($uid, self::GROUP) === true
			|| $this->groupManager->isAdmin($uid) === true;
	}//end isArchivistOrAdmin()
}//end class
