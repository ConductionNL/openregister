<?php

/**
 * Who may read the audit trail: administrators and the auditor group.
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

use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCP\IGroupManager;

/**
 * Says whether a user may read the audit trail, as the audit-trail endpoints decide it: an administrator, or a member of the auditor group.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class AuditTrailReaders {
	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groups Says whether a user is an administrator.
	 * @param AuditorGroupInterface|null $auditors Says whether a user is an auditor; without it only administrators read the trail.
	 */
	public function __construct(
		private readonly IGroupManager $groups,
		private readonly ?AuditorGroupInterface $auditors = null,
	) {
	}//end __construct()

	/**
	 * Whether the user may read the audit trail.
	 *
	 * @param string $uid The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function admits(string $uid): bool {
		if ($this->groups->isAdmin($uid) === true) {
			return true;
		}

		return $this->auditors?->admits(uid: $uid) === true;
	}//end admits()
}//end class
