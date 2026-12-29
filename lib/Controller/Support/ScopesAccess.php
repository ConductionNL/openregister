<?php

/**
 * OpenRegister scopes access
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

use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;

/**
 * The session of the scopes API and the RBAC evaluator it reports with.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final class ScopesAccess {
	/**
	 * Bundle the services.
	 *
	 * @param ControllerSession          $session           Session, group manager and logger.
	 * @param PermissionHandlerInterface $permissionHandler RBAC evaluator that
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function __construct(
		public readonly ControllerSession $session,
		public readonly PermissionHandlerInterface $permissionHandler,
	) {
	}//end __construct()
}//end class
