<?php

/**
 * OpenRegister scopes lookups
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

use OCP\IUserManager;

/**
 * The register and schema lookups of the scopes API and the user a matrix preview is for.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final class ScopesLookups {
	/**
	 * Bundle the services.
	 *
	 * @param ScopesControllerServices $services    Register and schema lookups.
	 * @param IUserManager|null        $userManager Finds the user a matrix preview is for.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function __construct(
		public readonly ScopesControllerServices $services,
		public readonly ?IUserManager $userManager = null,
	) {
	}//end __construct()
}//end class
