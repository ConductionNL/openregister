<?php

/**
 * What a purge records before it deletes a row
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;

/**
 * The destruction refusals, scope and record, and the audit trail that takes the system.purge row.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
final class PurgeRecords {
	/**
	 * Constructor.
	 *
	 * @param ObjectDestructionInterface   $destruction The refusals, the scope and the destruction record.
	 * @param ObjectAuditRecorderInterface $auditTrail  Writes the system.purge row, hash-chained.
	 */
	public function __construct(
		public readonly ObjectDestructionInterface $destruction,
		public readonly ObjectAuditRecorderInterface $auditTrail,
	) {
	}//end __construct()
}//end class
