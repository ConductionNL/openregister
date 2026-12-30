<?php

/**
 * OpenRegister permissions audit stamp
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

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;

/**
 * The instance id and the clock an export's audit row is stamped with.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionsAuditStamp {
	/**
	 * Bundle the services.
	 *
	 * @param IConfig      $config The instance id.
	 * @param ITimeFactory $time   When.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function __construct(
		public readonly IConfig $config,
		public readonly ITimeFactory $time,
	) {
	}//end __construct()
}//end class
