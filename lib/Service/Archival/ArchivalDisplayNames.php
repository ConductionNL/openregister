<?php

/**
 * OpenRegister ArchivalDisplayNames
 *
 * Resolves the display name of the user who drew up a list or placed a hold.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCP\IUserManager;

/**
 * Resolves the display name of the user who drew up a list or placed a hold.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalDisplayNames {
	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves display names.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * A user's display name, falling back to the user id.
	 *
	 * @param mixed $userId The stored user id.
	 *
	 * @return string|null The name, or null when there is no user id.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function displayName(mixed $userId): ?string {
		if (is_string($userId) === false || $userId === '') {
			return null;
		}

		$user = $this->userManager->get($userId);
		if ($user === null) {
			return $userId;
		}

		return $user->getDisplayName();
	}//end displayName()
}//end class
