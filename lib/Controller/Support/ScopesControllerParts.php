<?php

/**
 * OpenRegister scopes controller parts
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
use OCP\IUserManager;

/**
 * The parts of the scopes API: its session, its RBAC evaluator and its lookups.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final class ScopesControllerParts {

	/**
	 * Session, group manager and logger.
	 *
	 * @var ControllerSession
	 */
	public readonly ControllerSession $session;

	/**
	 * RBAC evaluator that
	 *
	 * @var PermissionHandlerInterface
	 */
	public readonly PermissionHandlerInterface $permissionHandler;

	/**
	 * Register and schema lookups.
	 *
	 * @var ScopesControllerServices
	 */
	public readonly ScopesControllerServices $services;

	/**
	 * Finds the user a matrix preview is for.
	 *
	 * @var IUserManager|null
	 */
	public readonly ?IUserManager $userManager;

	/**
	 * Bundle the services.
	 *
	 * @param ScopesAccess  $access  The session and the RBAC evaluator.
	 * @param ScopesLookups $lookups The register and schema lookups and the user finder.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function __construct(ScopesAccess $access, ScopesLookups $lookups) {
		$this->session           = $access->session;
		$this->permissionHandler = $access->permissionHandler;
		$this->services          = $lookups->services;
		$this->userManager       = $lookups->userManager;
	}//end __construct()
}//end class
