<?php

/**
 * OpenRegister auditor-or-administrator gate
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

use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The in-body check of the instance-wide audit and search trail reads: an
 * administrator, or a member of the auditor group an administrator named.
 * A JSON 401 without a user, a JSON 403 for anyone else. Without an auditor
 * group it admits administrators only, as AdministratorOnlyGate does.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
 */
final class AuditorOrAdminGate {
	/**
	 * Bind the session, the group manager and the auditor group.
	 *
	 * @param IUserSession      $userSession  Resolves the caller.
	 * @param IGroupManager     $groupManager Answers whether they are an administrator.
	 * @param AuditorGroupInterface|null $auditors     The configured auditor group; null admits administrators only.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ?AuditorGroupInterface $auditors,
	) {
	}//end __construct()

	/**
	 * Refuse a caller who is neither an administrator nor an auditor.
	 *
	 * @param string $forbidden The 403 message naming what is restricted.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function refusal(string $forbidden): JSONResponse|null {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
		}

		$uid = $user->getUID();
		if ($this->groupManager->isAdmin($uid) === true) {
			return null;
		}

		if ($this->auditors !== null && $this->auditors->admits(uid: $uid) === true) {
			return null;
		}

		return new JSONResponse(data: ['error' => $forbidden], statusCode: 403);
	}//end refusal()
}//end class
