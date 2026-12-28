<?php

/**
 * OpenRegister hardening bar services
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
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * The services of the principal bars API.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HardeningBarServices {

	/**
	 * The bars.
	 *
	 * @var PrincipalBars
	 */
	public readonly PrincipalBars $bars;

	/**
	 * Checks the account exists.
	 *
	 * @var IUserManager
	 */
	public readonly IUserManager $users;

	/**
	 * The administrator.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Guards the writes with a fresh sign-in.
	 *
	 * @var ElevationServiceInterface
	 */
	public readonly ElevationServiceInterface $elevation;

	/**
	 * Bundle the services.
	 *
	 * @param HardeningBarStore      $bars  The bars and the accounts.
	 * @param HardeningAdministrator $admin The administrator and the elevation guard.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(HardeningBarStore $bars, HardeningAdministrator $admin) {
		$this->bars        = $bars->bars;
		$this->users       = $bars->users;
		$this->userSession = $admin->userSession;
		$this->elevation   = $admin->elevation;
	}//end __construct()
}//end class
