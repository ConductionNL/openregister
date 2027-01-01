<?php

/**
 * ReportAdministratorGuard: refuses a report reader who is not an administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Lets a report data source that only administrators may read refuse anyone else.
 */
final class ReportAdministratorGuard {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession The signed-in reader.
	 * @param IGroupManager $groups      Says whether the reader is an administrator.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * Refuse a reader who is not an administrator.
	 *
	 * @param string $message The refusal's message.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When nobody is signed in, or the reader is not an administrator.
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function assertAdministrator(string $message): void {
		$user = $this->userSession->getUser();
		if ($user === null || $this->groups->isAdmin($user->getUID()) === false) {
			throw new NotAuthorizedException(message: $message);
		}
	}//end assertAdministrator()
}//end class
