<?php

/**
 * OpenRegister hardening held grant services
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
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCP\IUserSession;

/**
 * The services of the held grants API.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HardeningHeldGrantServices {

	/**
	 * The held grants.
	 *
	 * @var GrantHold
	 */
	public readonly GrantHold $holds;

	/**
	 * Reads and writes the grant's register or schema.
	 *
	 * @var HeldGrantApplier
	 */
	public readonly HeldGrantApplier $applier;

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
	 * @param HardeningHeldGrants    $grants The held grants and their applier.
	 * @param HardeningAdministrator $admin  The administrator and the elevation guard.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(HardeningHeldGrants $grants, HardeningAdministrator $admin) {
		$this->holds       = $grants->holds;
		$this->applier     = $grants->applier;
		$this->userSession = $admin->userSession;
		$this->elevation   = $admin->elevation;
	}//end __construct()
}//end class
