<?php

/**
 * Who may see the OpenRegister operations widget.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Dashboard
 * @package  OCA\OpenRegister\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Dashboard;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Decides whether the viewer of the operations widget is an administrator: the figures
 * cover every register, whoever may read them.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
class OperationsViewer {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $session The viewer.
	 * @param IGroupManager $groups  Decides who is an administrator.
	 */
	public function __construct(
		private readonly IUserSession $session,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * Whether the signed-in user is an administrator.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function isAdministrator(): bool {
		$user = $this->session->getUser();
		return $user !== null && $this->isAdmin(userId: $user->getUID()) === true;
	}//end isAdministrator()

	/**
	 * Whether a user is an administrator.
	 *
	 * @param string $userId The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function isAdmin(string $userId): bool {
		return $this->groups->isAdmin($userId);
	}//end isAdmin()
}//end class
