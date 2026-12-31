<?php

/**
 * OpenRegister BundleManageCaller
 *
 * The person installing a shared bundle, as BundleManageGuard judges them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The session that names the installing user and the group manager that says
 * which groups they are in and whether they are an administrator.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final readonly class BundleManageCaller {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IUserSession  $userSession  The session of the person installing the bundle.
	 * @param IGroupManager $groupManager Their groups, and the admin check.
	 */
	public function __construct(
		public IUserSession $userSession,
		public IGroupManager $groupManager,
	) {
	}//end __construct()
}//end class
