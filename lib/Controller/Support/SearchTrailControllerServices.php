<?php

/**
 * OpenRegister search-trail controller services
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

use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The services of SearchTrailController, bundled so its constructor stays small.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
final class SearchTrailControllerServices {
	/**
	 * Active user session for caller identity
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Group manager for admin / role checks
	 *
	 * @var IGroupManager
	 */
	public readonly IGroupManager $groupManager;

	/**
	 * Bundle the services.
	 *
	 * @param SessionPrincipal $principal The session and group manager, kept as userSession and groupManager.
	 * @param SearchTrailServiceInterface $searchTrailService The search trail service
	 * @param SearchTrailRowsInterface  $searchTrailMapper  Mapper the admin clear-all path deletes through
	 * @param AuditorGroupInterface|null           $auditorGroup       The auditor group that also reads the trail (#2001).
	 */
	public function __construct(
		SessionPrincipal $principal,
		public readonly SearchTrailServiceInterface $searchTrailService,
		public readonly SearchTrailRowsInterface $searchTrailMapper,
		public readonly ?AuditorGroupInterface $auditorGroup = null,
	) {
		$this->userSession  = $principal->userSession;
		$this->groupManager = $principal->groupManager;
	}//end __construct()

	/**
	 * The gate that admits administrators only.
	 *
	 * @return AdministratorOnlyGate The gate.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function adminGate(): AdministratorOnlyGate {
		return new AdministratorOnlyGate(userSession: $this->userSession, groupManager: $this->groupManager);
	}//end adminGate()

	/**
	 * The gate that admits administrators and the auditor group; administrators only without one.
	 *
	 * @return AuditorOrAdminGate The gate.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function auditorGate(): AuditorOrAdminGate {
		return new AuditorOrAdminGate(userSession: $this->userSession, groupManager: $this->groupManager, auditors: $this->auditorGroup);
	}//end auditorGate()
}//end class
