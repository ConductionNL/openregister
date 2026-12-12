<?php

/**
 * OpenRegister held grant controller services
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCP\IUserSession;

/**
 * The services of the held grant API.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HardeningHeldGrantControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param GrantHold                 $holds       The held grants.
	 * @param ElevationServiceInterface $elevation   Guards the writes with a fresh sign-in.
	 * @param IUserSession              $userSession The administrator.
	 * @param HardeningHeldGrantTargets $targets     Apply and record a confirmed grant.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(
		public readonly GrantHold $holds,
		public readonly ElevationServiceInterface $elevation,
		public readonly IUserSession $userSession,
		public readonly HardeningHeldGrantTargets $targets,
	) {
	}//end __construct()
}//end class
