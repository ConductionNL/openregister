<?php

/**
 * OpenRegister hardening administrator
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

use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCP\IUserSession;

/**
 * The administrator who changes a hardening control and the fresh sign-in that guards it.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HardeningAdministrator {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession              $userSession The administrator.
	 * @param ElevationServiceInterface $elevation   Guards the writes with a fresh sign-in.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ElevationServiceInterface $elevation,
	) {
	}//end __construct()
}//end class
