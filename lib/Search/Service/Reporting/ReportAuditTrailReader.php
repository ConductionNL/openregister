<?php

/**
 * The audit trail as the signed-in user may read it.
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
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCP\IUserSession;

/**
 * Walks the readable audit trail with the rights of whoever is signed in, so a report
 * section over the trail never sees an entry about an object that user may not read.
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */
final class ReportAuditTrailReader {
	/**
	 * Constructor.
	 *
	 * @param ReadableAuditTrailInterface $trail       The audit trail as far as a user may read it.
	 * @param IUserSession                $userSession Whose rights the walk runs with.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function __construct(
		private readonly ReadableAuditTrailInterface $trail,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The entries the signed-in user may read that match the filters, newest first.
	 *
	 * @param array<string, mixed> $filters The column filters and the period.
	 *
	 * @return iterable<array<string, mixed>>
	 *
	 * @throws NotAuthorizedException When nobody is signed in; nothing is read then.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function readable(array $filters): iterable {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new NotAuthorizedException(message: 'You may not render this report template.');
		}

		return $this->trail->readable(userId: $user->getUID(), filters: $filters);
	}//end readable()
}//end class
