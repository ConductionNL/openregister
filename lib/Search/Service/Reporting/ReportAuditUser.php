<?php

/**
 * The signed-in user, refused when that user may not read the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\IUserSession;

/**
 * Refuses an anonymous caller and a caller who is neither administrator nor auditor.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class ReportAuditUser {
	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The signed-in user.
	 * @param AuditTrailReaders $readers Who may read the audit trail.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly AuditTrailReaders $readers,
	) {
	}//end __construct()

	/**
	 * Refuse a caller who may not read the audit trail.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller is anonymous or neither administrator nor auditor.
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function assertMayRead(): void {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid !== null && $this->readers->admits(uid: $uid) === true) {
			return;
		}

		throw new NotAuthorizedException(message: 'You may not read the audit trail this report section verifies.');
	}//end assertMayRead()
}//end class
