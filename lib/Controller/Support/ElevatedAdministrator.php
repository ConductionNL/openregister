<?php

/**
 * OpenRegister ElevatedAdministrator
 *
 * The administrator behind a hardening write: whether their session is freshly elevated, and who they are.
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

use OCA\OpenRegister\Service\Hardening\ElevationRequiredExceptionInterface;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCP\IUserSession;

/**
 * Guards a hardening write with a fresh sign-in and names the administrator making it.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class ElevatedAdministrator {

	/**
	 * Constructor.
	 *
	 * @param ElevationServiceInterface $elevation   Guards the writes with a fresh sign-in.
	 * @param IUserSession              $userSession The administrator.
	 */
	public function __construct(
		private readonly ElevationServiceInterface $elevation,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Refuse unless the session was elevated recently.
	 *
	 * @return void
	 *
	 * @throws ElevationRequiredExceptionInterface When the elevation is missing or stale.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function requireElevated(): void {
		$this->elevation->requireElevated();
	}//end requireElevated()

	/**
	 * The signed-in administrator's id, or an empty string without a session.
	 *
	 * @return string The administrator's id.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function userId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');
	}//end userId()
}//end class
