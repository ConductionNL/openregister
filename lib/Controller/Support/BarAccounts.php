<?php

/**
 * OpenRegister BarAccounts
 *
 * The accounts the bar endpoints name: whether the account exists, and who is barring or lifting.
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
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Answers the two account questions of the bar endpoints.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class BarAccounts {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The administrator.
	 * @param IUserManager $users       Checks the account exists.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Whether the account exists.
	 *
	 * @param string $userId The account.
	 *
	 * @return bool True when the user manager knows it.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function exists(string $userId): bool {
		return $this->users->userExists($userId);
	}//end exists()

	/**
	 * The signed-in administrator's id, or an empty string without a session.
	 *
	 * @return string The caller's id.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function callerId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');
	}//end callerId()
}//end class
