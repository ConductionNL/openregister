<?php

/**
 * OpenRegister audit trail reading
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

use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;

/**
 * How the audit trail API reads entries: the readable lister and the page of entries.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 */
final class AuditTrailReading {
	/**
	 * Bundle the services.
	 *
	 * @param ReadableAuditTrailListerInterface $readableLister Lists the trail within one caller's read scope.
	 * @param AuditTrailPageServiceInterface    $auditPage      The audit page's keyset list and export.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	public function __construct(
		public readonly ReadableAuditTrailListerInterface $readableLister,
		public readonly AuditTrailPageServiceInterface $auditPage,
	) {
	}//end __construct()
}//end class
