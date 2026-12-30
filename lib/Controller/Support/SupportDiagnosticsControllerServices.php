<?php

/**
 * OpenRegister support diagnostics controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\BugReport\DiagnosticsService;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The collaborators of SupportDiagnosticsController, wired by DI autowiring.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
final class SupportDiagnosticsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession       $userSession  The logged-in user
	 * @param IGroupManager      $groupManager Answers whether that user is an admin
	 * @param DiagnosticsService $diagnostics  Builds the diagnostics payload
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groupManager,
		public readonly DiagnosticsService $diagnostics,
	) {
	}//end __construct()
}//end class
