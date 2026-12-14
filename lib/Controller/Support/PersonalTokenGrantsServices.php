<?php

/**
 * OpenRegister PersonalTokenGrantsController services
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;

/**
 * The collaborators of PersonalTokenGrantsController, wired by DI autowiring.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenGrantsServices {
	/**
	 * Bundle the services.
	 *
	 * @param PersonalTokenGrantStore      $store      The personal grants.
	 * @param PersonalTokenGrantCallers    $callers    Tells a token caller from an interactive one; resolves an app password.
	 * @param PersonalTokenGrantIssuing    $issuing    Refuses a grant that cannot be issued.
	 * @param PersonalTokenGrantPreviewing $previewing Reads an object and answers what a grant allows on it.
	 */
	public function __construct(
		public readonly PersonalTokenGrantStore $store,
		public readonly PersonalTokenGrantCallers $callers,
		public readonly PersonalTokenGrantIssuing $issuing,
		public readonly PersonalTokenGrantPreviewing $previewing = new PersonalTokenGrantPreviewing(),
	) {
	}//end __construct()
}//end class
