<?php

/**
 * OpenRegister permissions audit dispatch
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

use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserSession;

/**
 * The dispatcher of the audit row and the user who asked for the export.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionsAuditDispatch {
	/**
	 * Bundle the services.
	 *
	 * @param IEventDispatcher $dispatcher  Carries the administrative audit row.
	 * @param IUserSession     $userSession Who asked.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function __construct(
		public readonly IEventDispatcher $dispatcher,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
